//! The calls to rust and the PHP callbacks called by rust: the PHP port of `bindings/runtime.js`.
//!
//! The extension calls the functions of the javascript bindings (`rust_css_parser::bindings::api::dispatch`) with
//! the values of the bindings ([`Val`]): the PHP values are converted to them and back. The PHP callables of the
//! options (visitors, `load`, `generateScopedName`, walk filters, ...) are callbacks: rust calls them through
//! [`host_call`].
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
use std::cell::{Cell, RefCell};
use std::collections::HashMap;
use std::rc::Rc;

thread_local! {
    /// the PHP callables given to rust, by id (1 based)
    static CALLBACKS: RefCell<Vec<Zval>> = const { RefCell::new(Vec::new()) };
    /// the id of a callable, by object handle
    static CALLBACK_IDS: RefCell<HashMap<u32, u32>> = RefCell::new(HashMap::new());
    /// the `AstArena` object of an arena handle: an arena returned twice is the same object
    static ARENA_OBJECTS: RefCell<HashMap<u32, *mut ZendObject>> = RefCell::new(HashMap::new());
    /// the number of `AstArena` objects of an arena handle: the handle is released with the last one
    static ARENA_REFS: RefCell<HashMap<u32, u32>> = RefCell::new(HashMap::new());
    /// the first exception thrown by a callback during a call, thrown again when the call fails
    static EXCEPTION: RefCell<Option<ZBox<ZendObject>>> = const { RefCell::new(None) };
    /// the depth of the calls to rust (a callback can call rust)
    static DEPTH: Cell<u32> = const { Cell::new(0) };
    /// the walkers that are not released: their filter is a callback
    static WALKERS: Cell<u32> = const { Cell::new(0) };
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

/// the error of a call
pub fn error(message: impl Into<String>) -> PhpException {
    PhpException::from_class::<crate::CssException>(message.into())
}

/// a walker is created: the callbacks are kept until it is released
pub fn walker_created() {
    WALKERS.with(|w| w.set(w.get() + 1));
}

pub fn walker_released() {
    WALKERS.with(|w| w.set(w.get().saturating_sub(1)));
}

/// the end of a request: the PHP values are released
pub fn reset() {
    CALLBACKS.with(|c| c.borrow_mut().clear());
    CALLBACK_IDS.with(|c| c.borrow_mut().clear());
    ARENA_OBJECTS.with(|a| a.borrow_mut().clear());
    EXCEPTION.with(|e| e.borrow_mut().take());
    DEPTH.with(|d| d.set(0));
    WALKERS.with(|w| w.set(0));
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
        bindings::free_arena(handle);
    }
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

    let id = CALLBACKS.with(|c| {
        let mut callbacks = c.borrow_mut();
        callbacks.push(zval.shallow_clone());
        callbacks.len() as u32
    });

    CALLBACK_IDS.with(|c| c.borrow_mut().insert(handle, id));
    id
}

/// a callable that is not an object (the default loader): a new id
pub fn callback_value(zval: Zval) -> Val {
    let id = CALLBACKS.with(|c| {
        let mut callbacks = c.borrow_mut();
        callbacks.push(zval);
        callbacks.len() as u32
    });

    Val::Fn(id, Rc::from(""))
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
            if let Some(callable) = CALLBACKS.with(|c| c.borrow().get((*id as usize).wrapping_sub(1)).map(Zval::shallow_clone)) {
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
        release_callbacks();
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
        release_callbacks();
    }

    result
}

/// call a function of the bindings, the result is a PHP value
pub fn call(method: &str, args: Vec<Val>) -> PhpResult<Zval> {
    to_zval(&call_val(method, args)?)
}

/// the callbacks are released after the outermost call, unless a walker can still call them
fn release_callbacks() {
    if WALKERS.with(|w| w.get()) == 0 {
        CALLBACKS.with(|c| c.borrow_mut().clear());
        CALLBACK_IDS.with(|c| c.borrow_mut().clear());
    }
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
    let arena = items.next().unwrap_or_default();
    let callable = CALLBACKS
        .with(|c| c.borrow().get((id as usize).wrapping_sub(1)).map(Zval::shallow_clone))
        .ok_or_else(|| format!("unknown callback {id}"))?;
    let mut args = Vec::new();

    if !matches!(arena, Val::Undefined) {
        args.push(to_zval(&arena).map_err(|e| format!("{e:?}"))?);
    }

    for item in items {
        args.push(to_zval(&item).map_err(|e| format!("{e:?}"))?);
    }

    let params: Vec<&dyn IntoZvalDyn> = args.iter().map(|a| a as &dyn IntoZvalDyn).collect();

    match callable.try_call(params) {
        Ok(result) => to_val(&result).map_err(|e| format!("{e:?}")),
        Err(err) => match ExecutorGlobals::take_exception() {
            Some(exception) => {
                let message = exception.get_property::<String>("message").unwrap_or_else(|_| err.to_string());

                EXCEPTION.with(|e| {
                    let mut stored = e.borrow_mut();

                    if stored.is_none() {
                        *stored = Some(exception);
                    }
                });

                Err(message)
            }
            None => Err(err.to_string()),
        },
    }
}
