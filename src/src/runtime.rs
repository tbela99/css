//! The calls to rust and the PHP callbacks called by rust: the PHP port of `bindings/runtime.js`.
//!
//! The extension calls the functions of the javascript bindings (`rust_css_parser::bindings::api::dispatch`) with
//! the values of the bindings ([`Val`]): the PHP values are converted to them and back. The PHP callables of the
//! options (visitors, `load`, `generateScopedName`, ...) are callbacks: rust calls them through [`host_call`], or
//! [`host_direct`] when they receive a node.
//!
//! - a PHP list is an array, another PHP array is an object (its keys are strings)
//! - a `Closure`, or an object with `__invoke()`, is a function. a callable string or array is not: it is a value
//! - an integral number is an `int`, the other numbers are `float`s
//! - an `AstArena` is an arena, an `AstArenaNode` is a node: the same `AstArena` object is returned for an arena

use crate::arena::{PhpArena, PhpNode};
use crate::result::SourceMap;
use ext_php_rs::boxed::ZBox;
use ext_php_rs::convert::{IntoZval, IntoZvalDyn};
use ext_php_rs::exception::{PhpException, PhpResult};
use ext_php_rs::types::{ArrayKey, ZendClassObject, ZendHashTable, ZendObject, Zval};
use ext_php_rs::zend::{ClassEntry, ExecutorGlobals};
use rust_css_parser::bindings::{self, api, value::Val};
use rust_css_parser::parser::parse_main::CIRCULAR_IMPORT;
use std::cell::{Cell, RefCell};
use std::collections::HashMap;
use std::rc::Rc;

thread_local! {
    /// the callbacks given to rust, by id (1 based)
    static CALLBACKS: RefCell<Vec<Callback>> = const { RefCell::new(Vec::new()) };
    /// the id of a callable, by object handle
    static CALLBACK_IDS: RefCell<HashMap<u32, u32>> = RefCell::new(HashMap::new());
    /// the `AstArena` object of an arena handle: an arena returned twice is the same object
    static ARENA_OBJECTS: RefCell<HashMap<u32, *mut ZendObject>> = RefCell::new(HashMap::new());
    /// the number of `AstArena` objects of an arena handle: the handle is released with the last one
    static ARENA_REFS: RefCell<HashMap<u32, u32>> = RefCell::new(HashMap::new());
    /// the options of `AstArena::appendText()` and `AstArena::appendFile()`, by arena handle: the options of the last
    /// parse of the arena
    static APPENDERS: RefCell<HashMap<u32, Appender>> = RefCell::new(HashMap::new());
    /// the first exception thrown by a callback during a call, thrown again when the call fails
    static EXCEPTION: RefCell<Option<ZBox<ZendObject>>> = const { RefCell::new(None) };
    /// the depth of the calls to rust (a callback can call rust)
    static DEPTH: Cell<u32> = const { Cell::new(0) };
    /// the `AstArena` objects created for the callbacks of a call: one object for the callbacks of the call (the
    /// visitors of a parse, and the strings of its arena), released when the call ends
    static CALL_ARENAS: RefCell<Vec<Zval>> = const { RefCell::new(Vec::new()) };
}

/// a callback given to rust
enum Callback {
    /// a PHP callable
    Php(Zval),
    /// the loader of the source map file of a css (`loadSourceMap`): the `load` option, or the default loader
    SourceMap(Zval),
    /// windows: a loader (`load`, `loadSourceMap`: `map`) that reads the paths of the crate with their drive, see path.rs.
    /// `cwd` is the working directory of the crate
    Loader { inner: u32, cwd: Option<String>, map: bool },
}

impl Callback {
    fn shallow_clone(&self) -> Self {
        match self {
            Callback::Php(callable) => Callback::Php(callable.shallow_clone()),
            Callback::SourceMap(load) => Callback::SourceMap(load.shallow_clone()),
            Callback::Loader { inner, cwd, map } => Callback::Loader { inner: *inner, cwd: cwd.clone(), map: *map },
        }
    }
}

/// the stylesheet and the options of the last parse of an arena
pub struct Appender {
    /// the stylesheet
    pub ast: u32,
    /// the options of the parse: an array
    pub options: Zval,
}

/// an error thrown by a PHP callable: its message and its exception
pub struct Thrown {
    pub message: String,
    pub exception: Option<ZBox<ZendObject>>,
}

impl Thrown {
    /// the exception thrown again, or an error with its message
    pub fn into_exception(self) -> PhpException {
        match self.exception.map(|exception| exception.into_zval(false)) {
            Some(Ok(object)) => error(self.message).with_object(object),
            _ => error(self.message),
        }
    }
}

/// call a PHP callable: the exception that it throws is returned
pub fn call_php(callable: &Zval, args: &[Zval]) -> Result<Zval, Thrown> {
    let params: Vec<&dyn IntoZvalDyn> = args.iter().map(|a| a as &dyn IntoZvalDyn).collect();

    callable.try_call(params).map_err(|err| {
        let exception = ExecutorGlobals::take_exception();
        // the message is a protected property: read by getMessage()
        let message = exception
            .as_ref()
            .and_then(|exception| exception.try_call_method("getMessage", vec![]).ok())
            .and_then(|message| message.string())
            .unwrap_or_else(|| err.to_string());

        Thrown { message, exception }
    })
}

/// the `JsonSerializable` interface (ext/json, always built in since PHP 8). it is read from the class table of the
/// compiler: the class table of the executor is not set when the extension starts, and the class entry of ext/json is
/// data of the PHP library (a data symbol, that a Windows extension imports differently)
pub fn json_serializable() -> &'static ClassEntry {
    const NAME: &str = "JsonSerializable";

    // SAFETY: the compiler globals and their class table exist when the extensions start; the class entries are
    // never freed while PHP runs
    unsafe {
        let globals = ext_php_rs::ffi::ext_php_rs_compiler_globals();
        let entry = ext_php_rs::ffi::zend_hash_str_find_ptr_lc((*globals).class_table, NAME.as_ptr().cast(), NAME.len());

        (entry as *const ClassEntry).as_ref().expect("JsonSerializable")
    }
}

/// the error of a call: a circular import has its own class
pub fn error(message: impl Into<String>) -> PhpException {
    let message = message.into();

    if message.starts_with(CIRCULAR_IMPORT) {
        return PhpException::from_class::<crate::CircularImportException>(message);
    }

    PhpException::from_class::<crate::CssException>(message)
}

/// the end of a request: the PHP values are released
pub fn reset() {
    clear_callbacks();
    // the options may hold an arena, whose release reads the map: they are released out of the borrow
    drop(APPENDERS.with(|a| std::mem::take(&mut *a.borrow_mut())));
    ARENA_OBJECTS.with(|a| a.borrow_mut().clear());
    drop(EXCEPTION.with(|e| e.borrow_mut().take()));
    DEPTH.with(|d| d.set(0));
}

/// release the callbacks. they may hold an arena or another callable: they are released out of the borrow
fn clear_callbacks() {
    drop(CALLBACKS.with(|c| std::mem::take(&mut *c.borrow_mut())));
    CALLBACK_IDS.with(|c| c.borrow_mut().clear());
    // the arenas of the callbacks that nothing else holds are released, out of the borrow
    drop(CALL_ARENAS.with(|a| std::mem::take(&mut *a.borrow_mut())));
}

// ---- arenas ---------------------------------------------------------------------------------------------------------

/// an `AstArena` object holds its arena handle
pub fn retain_handle(handle: u32) {
    ARENA_REFS.with(|r| *r.borrow_mut().entry(handle).or_insert(0) += 1);
}

/// an `AstArena` object is released: the arena handle is released with the last object
pub fn release_handle(handle: u32) {
    let last = ARENA_REFS.with(|r| {
        let mut refs = r.borrow_mut();
        match refs.get_mut(&handle) {
            Some(count) if *count > 1 => {
                *count -= 1;
                false
            }
            Some(_) => {
                refs.remove(&handle);
                true
            }
            None => false,
        }
    });

    if last {
        ARENA_OBJECTS.with(|a| a.borrow_mut().remove(&handle));
        // released out of the borrow, see reset()
        drop(APPENDERS.with(|a| a.borrow_mut().remove(&handle)));
        bindings::free_arena(handle);
    }
}

/// an arena is the arena of a stylesheet: the options of `appendText()` and `appendFile()`
pub fn set_appender(handle: u32, appender: Appender) {
    drop(APPENDERS.with(|a| a.borrow_mut().insert(handle, appender)));
}

/// the stylesheet and the options of the last parse of an arena, `None` when it was not created by the parser
pub fn appender(handle: u32) -> Option<Appender> {
    APPENDERS.with(|a| a.borrow().get(&handle).map(|a| Appender { ast: a.ast, options: a.options.shallow_clone() }))
}

/// the object of an arena is known
pub fn register_arena_object(handle: u32, object: &ZendObject) {
    ARENA_OBJECTS.with(|a| {
        a.borrow_mut().entry(handle).or_insert(std::ptr::from_ref(object).cast_mut());
    });
}

/// the `AstArena` object of an arena handle
pub fn arena_zval(handle: u32) -> PhpResult<Zval> {
    let mut zval = Zval::new();

    if let Some(object) = ARENA_OBJECTS.with(|a| a.borrow().get(&handle).copied()) {
        // SAFETY: the pointer is removed from the map when the object is released (the last object of the handle)
        zval.set_object(unsafe { &mut *object });
        return Ok(zval);
    }

    let mut object = ZendClassObject::new(PhpArena::from_handle(handle));
    let pointer: *mut ZendObject = object.get_mut_zend_obj();

    ARENA_OBJECTS.with(|a| a.borrow_mut().insert(handle, pointer));
    zval.set_object(unsafe { &mut *pointer });
    // the zval holds the reference
    drop(object);

    // the next callbacks of the call get the same object
    if DEPTH.with(Cell::get) > 0 {
        CALL_ARENAS.with(|a| a.borrow_mut().push(zval.shallow_clone()));
    }

    Ok(zval)
}

/// an `AstArenaNode` object
pub fn node_zval(handle: u32, id: u32) -> PhpResult<Zval> {
    let arena = arena_zval(handle)?;
    let object = ZendClassObject::new(PhpNode::new(arena, handle, id));
    let mut zval = Zval::new();

    object_into_zval(object, &mut zval);
    Ok(zval)
}

/// move a new object into a zval
pub fn object_into_zval<T: ext_php_rs::class::RegisteredClass>(mut object: ZBox<ZendClassObject<T>>, zval: &mut Zval) {
    zval.set_object(object.get_mut_zend_obj());
    // the zval holds the reference
    drop(object);
}

// ---- PHP -> rust ----------------------------------------------------------------------------------------------------

/// the id of a callable
fn callback_id(zval: &Zval, object: &ZendObject) -> u32 {
    let handle = object.get_id();

    if let Some(id) = CALLBACK_IDS.with(|c| c.borrow().get(&handle).copied()) {
        return id;
    }

    let id = add_callback(Callback::Php(zval.shallow_clone()));

    CALLBACK_IDS.with(|c| c.borrow_mut().insert(handle, id));
    id
}

fn add_callback(callback: Callback) -> u32 {
    CALLBACKS.with(|c| {
        let mut callbacks = c.borrow_mut();
        callbacks.push(callback);
        callbacks.len() as u32
    })
}

/// a callable that is not an object (the default loader): a new id
pub fn callback_value(zval: Zval) -> Val {
    Val::Fn(add_callback(Callback::Php(zval)), Rc::from(""))
}

/// the loader of the source map file of a css, with the `load` option or the default loader
pub fn source_map_loader(load: Zval) -> Val {
    Val::Fn(add_callback(Callback::SourceMap(load)), Rc::from(""))
}

/// windows: a loader that reads the paths of the crate with their drive, see path.rs
pub fn path_loader(inner: u32, cwd: Option<String>, map: bool) -> Val {
    Val::Fn(add_callback(Callback::Loader { inner, cwd, map }), Rc::from(""))
}

fn class_entry(name: &str) -> Option<&'static ClassEntry> {
    ClassEntry::try_find(name)
}

/// a PHP value
pub fn to_val(zval: &Zval) -> PhpResult<Val> {
    if zval.is_null() {
        return Ok(Val::Null);
    }

    if let Some(b) = zval.bool() {
        if zval.is_true() || zval.is_false() {
            return Ok(Val::Bool(b));
        }
    }

    if let Some(n) = zval.long() {
        if zval.is_long() {
            return Ok(Val::Num(n as f64));
        }
    }

    if zval.is_double() {
        return Ok(Val::Num(zval.double().unwrap_or(f64::NAN)));
    }

    if let Some(s) = zval.zend_str() {
        let bytes = s.as_bytes();

        return Ok(match std::str::from_utf8(bytes) {
            Ok(text) => Val::Str(Rc::from(text)),
            Err(_) => Val::Bytes(Rc::from(bytes)),
        });
    }

    if zval.is_reference() {
        return to_val(zval.dereference());
    }

    if let Some(array) = zval.array() {
        return array_val(array);
    }

    if let Some(object) = zval.object() {
        return object_val(zval, object);
    }

    Ok(Val::Undefined)
}

/// an array key as a string
fn key_str(key: &ArrayKey<'_>) -> Rc<str> {
    match key {
        ArrayKey::Long(n) => Rc::from(n.to_string().as_str()),
        ArrayKey::String(s) => Rc::from(s.as_str()),
        ArrayKey::Str(s) => Rc::from(*s),
        ArrayKey::ZendString(s) => Rc::from(String::from_utf8_lossy(s.as_bytes()).as_ref()),
    }
}

fn array_val(array: &ZendHashTable) -> PhpResult<Val> {
    if array.has_sequential_keys() {
        return Ok(Val::Array(array.values().map(to_val).collect::<PhpResult<_>>()?));
    }

    let mut entries = Vec::with_capacity(array.len());

    for (key, value) in array.iter() {
        let key = key_str(&key);
        entries.push((key, to_val(value)?));
    }

    Ok(Val::Object(entries))
}

fn object_val(zval: &Zval, object: &ZendObject) -> PhpResult<Val> {
    if let Some(arena) = ZendClassObject::<PhpArena>::from_zend_obj(object) {
        let handle = arena.try_borrow()?.handle();
        register_arena_object(handle, object);
        return Ok(Val::Arena(handle));
    }

    if let Some(node) = ZendClassObject::<PhpNode>::from_zend_obj(object) {
        let node = node.try_borrow()?;
        return Ok(Val::Node(node.handle(), node.id()));
    }

    if let Some(map) = ZendClassObject::<SourceMap>::from_zend_obj(object) {
        return to_val(map.try_borrow()?.json());
    }

    if zval.is_callable() {
        return Ok(Val::Fn(callback_id(zval, object), Rc::from("")));
    }

    if object.instance_of(json_serializable()) {
        return to_val(&object.try_call_method("jsonSerialize", vec![])?);
    }

    if object.is_traversable() {
        // a generator, an ArrayObject, ...: its values
        let to_array = ext_php_rs::types::ZendCallable::try_from_name("iterator_to_array").map_err(|e| error(format!("{e:?}")))?;
        let preserve_keys = !class_entry("Generator").is_some_and(|generator| object.instance_of(generator));

        return to_val(&to_array.try_call(vec![zval, &preserve_keys])?);
    }

    // the public properties
    let mut entries = Vec::new();

    for (key, value) in object.get_properties()?.iter() {
        let key = key_str(&key);

        // the protected and private properties are mangled (a NUL byte first)
        if !key.starts_with('\0') {
            entries.push((key, to_val(value)?));
        }
    }

    Ok(Val::Object(entries))
}

// ---- rust -> PHP ----------------------------------------------------------------------------------------------------

/// a number: an `int` when it is integral
fn number(n: f64) -> Zval {
    let mut zval = Zval::new();

    if n.fract() == 0.0 && n.abs() < 9_007_199_254_740_992.0 && !(n == 0.0 && n.is_sign_negative()) {
        zval.set_long(n as i64);
    } else {
        zval.set_double(n);
    }

    zval
}

/// a rust value
pub fn to_zval(value: &Val) -> PhpResult<Zval> {
    let mut zval = Zval::new();

    match value {
        Val::Undefined | Val::Null | Val::Promise(_) => zval.set_null(),
        Val::Bool(b) => zval.set_bool(*b),
        Val::Num(n) => return Ok(number(*n)),
        Val::Str(s) => zval.set_string(s, false)?,
        Val::Bytes(b) => zval.set_binary(b.to_vec()),
        Val::Error(message) => zval.set_string(message, false)?,
        Val::Array(items) => {
            let mut array = ZendHashTable::with_capacity(items.len() as u32);

            for item in items {
                array.push(to_zval(item)?)?;
            }

            zval.set_hashtable(array);
        }
        Val::Object(entries) => {
            let mut array = ZendHashTable::with_capacity(entries.len() as u32);

            for (key, item) in entries {
                array.insert(&**key, to_zval(item)?)?;
            }

            zval.set_hashtable(array);
        }
        Val::Fn(id, _) => {
            if let Some(Callback::Php(callable)) = callback(*id) {
                return Ok(callable);
            }

            zval.set_null();
        }
        Val::Arena(handle) => return arena_zval(*handle),
        Val::Node(handle, id) => return node_zval(*handle, *id),
        Val::Output(id, length) => {
            let mut bytes = bindings::take_output(*id).unwrap_or_default();

            bytes.truncate(*length as usize);
            zval.set_binary(bytes);
        }
    }

    Ok(zval)
}

// ---- calls ----------------------------------------------------------------------------------------------------------

/// call a function of the bindings. an exception thrown by a callback is thrown again
pub fn call_val(method: &str, args: Vec<Val>) -> PhpResult<Val> {
    bindings::set_host_call(host_call);
    bindings::direct::set_host_direct(host_direct);
    DEPTH.with(|d| d.set(d.get() + 1));

    let result = std::panic::catch_unwind(std::panic::AssertUnwindSafe(|| api::dispatch(method, args)));

    let depth = DEPTH.with(|d| {
        d.set(d.get() - 1);
        d.get()
    });

    let result = match result {
        Ok(Ok(Val::Error(message))) => Err(message.to_string()),
        Ok(Ok(value)) => Ok(value),
        Ok(Err(error)) => Err(error.0),
        Err(panic) => {
            let message = panic.downcast_ref::<String>().cloned().or_else(|| panic.downcast_ref::<&str>().map(|s| s.to_string())).unwrap_or_default();
            Err(format!("internal error in {method}: {message}"))
        }
    };

    let exception = EXCEPTION.with(|e| if result.is_err() || depth == 0 { e.borrow_mut().take() } else { None });

    if depth == 0 {
        clear_callbacks();
    }

    match result {
        Ok(value) => Ok(value),
        Err(message) => {
            if let Some(exception) = exception {
                // the exception of the callback is thrown again
                let object = exception.into_zval(false).map_err(|e| error(e.to_string()))?;
                return Err(error(message).with_object(object));
            }

            Err(error(message))
        }
    }
}

/// run several calls as one: the callbacks are kept until the last one (`parse` then `poll`)
pub fn scope<T>(f: impl FnOnce() -> PhpResult<T>) -> PhpResult<T> {
    DEPTH.with(|d| d.set(d.get() + 1));

    let result = f();
    let depth = DEPTH.with(|d| {
        d.set(d.get() - 1);
        d.get()
    });

    if depth == 0 {
        EXCEPTION.with(|e| e.borrow_mut().take());
        clear_callbacks();
    }

    result
}

/// call a function of the bindings, the result is a PHP value
pub fn call(method: &str, args: Vec<Val>) -> PhpResult<Zval> {
    to_zval(&call_val(method, args)?)
}

/// a callback by id
fn callback(id: u32) -> Option<Callback> {
    CALLBACKS.with(|c| c.borrow().get((id as usize).wrapping_sub(1)).map(Callback::shallow_clone))
}

/// run a callback for rust: the request is `[callback, arena, ...args]`
fn host_call(request: &[u8]) -> Vec<u8> {
    let result = match Val::decode(request, &mut 0) {
        Val::Array(items) => run_callback(items),
        _ => Err("invalid callback request".to_string()),
    };
    let mut out = Vec::with_capacity(64);

    match result {
        Ok(value) => value.encode(&mut out),
        Err(message) => Val::Error(Rc::from(message.as_str())).encode(&mut out),
    }

    out
}

fn run_callback(items: Vec<Val>) -> Result<Val, String> {
    let mut items = items.into_iter();
    let id = items.next().map_or(0, |v| v.u32());
    let mut args = Vec::new();

    // the arena is undefined when the callback does not receive it
    for item in items.skip_while(|v| matches!(v, Val::Undefined)) {
        args.push(to_zval(&item).map_err(|e| format!("{e:?}"))?);
    }

    call_callback(id, &args)
}

/// run a callback that receives a node (a visitor, the predicate of `find()`): `callback(arena, a)`, or
/// `callback(arena, a, b)` when `b` is not 0. the small results are returned as a number, see
/// `rust_css_parser::bindings::direct`
fn host_direct(id: u32, arena: u32, a: u32, b: u32) -> f64 {
    /// the integers returned as a number
    const MAX_INTEGER: f64 = 4_503_599_627_370_496.0;

    let value = match callback(id) {
        // a visitor: the arguments are on the stack, the callable is called without the checks and the copies of
        // `Zval::try_call()`. the callables are objects (closures, invokable objects)
        Some(Callback::Php(callable)) => {
            let mut args = [Zval::new(), Zval::new(), Zval::new()];
            let mut count = 0;
            let mut failed = None;

            if arena != 0 {
                match arena_zval(arena) {
                    Ok(zval) => {
                        args[0] = zval;
                        count = 1;
                    }
                    Err(e) => failed = Some(format!("{e:?}")),
                }
            }

            args[count].set_long(i64::from(a));
            count += 1;

            if b != 0 {
                args[count].set_long(i64::from(b));
                count += 1;
            }

            match failed {
                Some(message) => Val::Error(Rc::from(message.as_str())),
                None => match call_args(&callable, &mut args[..count]) {
                    Ok(result) => {
                        // the small results: no conversion
                        if result.is_null() {
                            return 1.0;
                        }

                        if result.is_false() {
                            return 2.0;
                        }

                        if result.is_true() {
                            return 3.0;
                        }

                        if let Some(n) = result.long() {
                            if n >= 0 && (n as f64) < MAX_INTEGER {
                                return n as f64 + 4.0;
                            }
                        }

                        match to_val(&result) {
                            Ok(Val::Undefined) => return 0.0,
                            Ok(Val::Num(n)) if n >= 0.0 && n < MAX_INTEGER && n.fract() == 0.0 && !n.is_sign_negative() => return n + 4.0,
                            Ok(value) => value,
                            Err(e) => Val::Error(Rc::from(format!("{e:?}").as_str())),
                        }
                    }
                    Err(message) => Val::Error(Rc::from(message.as_str())),
                },
            }
        }
        Some(Callback::SourceMap(_) | Callback::Loader { .. }) | None => {
            let run = || {
                let mut args = Vec::with_capacity(3);

                if arena != 0 {
                    args.push(arena_zval(arena).map_err(|e| format!("{e:?}"))?);
                }

                args.push(number(a as f64));

                if b != 0 {
                    args.push(number(b as f64));
                }

                call_callback(id, &args)
            };

            match run() {
                Ok(Val::Undefined) => return 0.0,
                Ok(Val::Null) => return 1.0,
                Ok(Val::Bool(b)) => return 2.0 + f64::from(u8::from(b)),
                Ok(Val::Num(n)) if n >= 0.0 && n < MAX_INTEGER && n.fract() == 0.0 && !n.is_sign_negative() => return n + 4.0,
                Ok(value) => value,
                Err(message) => Val::Error(Rc::from(message.as_str())),
            }
        }
    };
    let mut out = Vec::with_capacity(64);

    value.encode(&mut out);
    bindings::write_exchange(&out);
    -(out.len() as f64)
}

/// call a PHP callable with arguments on the stack. the first exception is kept: it is thrown again when the call of
/// rust fails
fn call_args(callable: &Zval, args: &mut [Zval]) -> Result<Zval, String> {
    let mut retval = Zval::new();
    // SAFETY: the callable and the arguments are valid zvals, the arguments are not released by the call
    let status = unsafe {
        ext_php_rs::ffi::_call_user_function_impl(
            std::ptr::null_mut(),
            std::ptr::from_ref(callable).cast_mut(),
            &raw mut retval,
            args.len() as u32,
            args.as_mut_ptr(),
            std::ptr::null_mut(),
        )
    };

    match ExecutorGlobals::take_exception() {
        None if status >= 0 => Ok(retval),
        exception => {
            let message = exception
                .as_ref()
                .and_then(|exception| exception.try_call_method("getMessage", vec![]).ok())
                .and_then(|message| message.string())
                .unwrap_or_else(|| "the callback could not be called".to_string());

            if let Some(exception) = exception {
                EXCEPTION.with(|e| {
                    e.borrow_mut().get_or_insert(exception);
                });
            }

            Err(message)
        }
    }
}

/// call a callback. the first exception is kept: it is thrown again when the call of rust fails
fn call_callback(id: u32, args: &[Zval]) -> Result<Val, String> {
    match callback(id).ok_or_else(|| format!("unknown callback {id}"))? {
        Callback::Php(callable) => match call_php(&callable, args) {
            Ok(result) => to_val(&result).map_err(|e| format!("{e:?}")),
            Err(thrown) => {
                if let Some(exception) = thrown.exception {
                    EXCEPTION.with(|e| {
                        e.borrow_mut().get_or_insert(exception);
                    });
                }

                Err(thrown.message)
            }
        },
        Callback::SourceMap(load) => {
            let url = args.first().map(to_val).transpose().map_err(|e| format!("{e:?}"))?.unwrap_or_default();

            Ok(crate::load_source_map(&load, &url))
        }
        Callback::Loader { inner, cwd, map } => {
            let conversion = |e: PhpException| format!("{e:?}");
            let mut converted = Vec::with_capacity(args.len());

            for (i, arg) in args.iter().enumerate() {
                converted.push(match i {
                    0 => to_zval(&crate::path::loader_url(to_val(arg).map_err(conversion)?, cwd.as_deref(), true)).map_err(conversion)?,
                    1 if arg.is_string() => to_zval(&crate::path::loader_directory(to_val(arg).map_err(conversion)?, cwd.as_deref(), true)).map_err(conversion)?,
                    _ => arg.shallow_clone(),
                });
            }

            let result = call_callback(inner, &converted)?;

            // the map of a source map loader is given to the crate
            Ok(if map { crate::path::source_map_to_module(result, true) } else { result })
        }
    }
}
