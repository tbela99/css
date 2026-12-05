//! `AstArena`, `AstArenaNode` and the walkers: the PHP port of `bindings/ast/arena.js` and
//! `bindings/ast/arena-node.js`.
//!
//! The columns (`dataTypes`, `parents`, ...) are read and written by the column methods (`getType()`, `setType()`,
//! ...), the column properties are copies. The other methods are the rust methods of the arena, called by name
//! (`__call()`), like the javascript bindings.

use crate::runtime::{self, call, call_val, error, register_arena_object, to_val, to_zval};
use ext_php_rs::prelude::*;
use ext_php_rs::boxed::ZBox;
use ext_php_rs::types::{ZendClassObject, ZendHashTable, Zval};
use ext_php_rs::zend::ce;
use rust_css_parser::ast::arena::AstArena as RustArena;
use rust_css_parser::bindings::{self, value::Val};
use std::rc::Rc;

/// the columns of an arena, by index (see `AstArena::column_raw()` in rust)
pub const COLUMNS: [&str; 15] = [
    "dataTypes",
    "parents",
    "nextSibling",
    "previousSibling",
    "firstToken",
    "lastToken",
    "firstChild",
    "lastChild",
    "name",
    "stringValue",
    "numericValue",
    "unit",
    "flags",
    "colorType",
    "spans",
];

/// the methods of the arena implemented by rust (`Arena` and `AstArena` of `bindings/ast/arena.js`)
const METHODS: &[&str] = &[
    // Arena
    "allocate", "recycle", "internString", "stringId", "stringLength", "stringCodeAt", "stringIndexOf", "stringEquals",
    "stringEqualsIgnoreCase", "stringStartsWith", "lowerStringId", "stringFlag", "stringText", "releaseSourceCodes", "getName",
    "getValue", "getUnit", "getStringCount", "setFirstChild", "setLastChild", "setNextSibling", "setPreviousSibling",
    "setFirstToken", "getChildAt", "getTokenAt", "setChildAt", "fieldList", "hasField", "field", "fieldTokens", "setField",
    "appendField", "setLeft", "getLeft", "setRight", "getRight", "setOp", "getOp", "setOp2", "getOp2", "setSpan", "copySpan",
    "getSourceId", "getSpanStart", "getSpanEnd", "setSpandStart", "setSpanEnd", "resolveString", "detach", "getValueParent",
    "getValueOwner", "find", "findAll", "findLast", "findByValue", "findValue", "subTokens", "findChild", "findToken",
    "siblings", "children", "tokens", "tokenCount", "setChildren", "setChildList", "setTokens", "setTokenList",
    "moveChildren", "appendChildren", "appendChildList", "appendTokens", "appendTokenList", "appendChild", "appendToken",
    "prependTokens", "equalsIgnoreCase", "startsWith", "resize", "compactStrings", "mark", "isMarked", "release",
    "getErrors", "childCount", "compact", "trim", "walkIds", "internRange", "setSourceText", "getCapacity", "getLastId",
    // AstArena
    "getState", "setState", "isInvalid", "sourceIndex", "setLocation", "setTokenLocation", "copyLocation", "spanLocation",
    "hasLocation", "getLocation", "getSource", "createStyleSheet", "createRule", "createAtRule", "createDeclaration",
    "createComment", "createToken", "createColor", "createFunction", "createList", "createBinaryExpression",
    "createFraction", "hasFraction", "getFraction", "setFraction", "numerator", "denominator", "str", "setStr",
    "setUnitString", "isNumeric", "replaceToken", "take", "copyToken", "resetToken", "fromObject", "toPlainObject",
    "tokenToObject", "cloneNode", "clone", "indexOf", "insertBefore", "insertAfter", "prependChildren", "replaceChild",
    "hasChildren", "getSelector", "setSelector", "setNameString", "setValueString", "expand", "replaceCompound", "import",
];

/// the rust arena of a handle
fn rust_arena(handle: u32) -> PhpResult<Rc<RustArena>> {
    bindings::arena_of(handle).map_err(|e| error(e.0))
}

fn id_of(value: &Zval) -> u32 {
    if let Some(node) = value.object().and_then(ZendClassObject::<PhpNode>::from_zend_obj) {
        if let Ok(node) = node.try_borrow() {
            return node.id;
        }
    }

    value.long().map_or_else(|| value.double().map_or(0, |d| d as u32), |n| n as u32)
}

/// the arguments of a call: the arena first
fn arguments(handle: u32, args: &ZendHashTable) -> PhpResult<Vec<Val>> {
    let mut values = Vec::with_capacity(args.len() + 1);

    values.push(Val::Arena(handle));

    for value in args.values() {
        values.push(to_val(value)?);
    }

    Ok(values)
}

/// a column as a PHP list
fn column_zval(arena: &RustArena, index: usize) -> PhpResult<Zval> {
    let mut list = ZendHashTable::new();
    let length = arena.column_raw(index as u32).1 as u32;

    for id in 0..length {
        match index {
            0 => list.push(arena.data_types.get(id) as i64)?,
            1 => list.push(arena.parents.get(id) as i64)?,
            2 => list.push(arena.next_sibling.get(id) as i64)?,
            3 => list.push(arena.previous_sibling.get(id) as i64)?,
            4 => list.push(arena.first_token.get(id) as i64)?,
            5 => list.push(arena.last_token.get(id) as i64)?,
            6 => list.push(arena.first_child.get(id) as i64)?,
            7 => list.push(arena.last_child.get(id) as i64)?,
            8 => list.push(arena.name.get(id) as i64)?,
            9 => list.push(arena.string_value.get(id) as i64)?,
            10 => list.push(arena.numeric_value.get(id))?,
            11 => list.push(arena.unit.get(id) as i64)?,
            12 => list.push(arena.flags.get(id) as i64)?,
            13 => list.push(arena.color_type.get(id) as i64)?,
            _ => list.push(arena.spans.get(id) as i64)?,
        }
    }

    let mut zval = Zval::new();
    zval.set_hashtable(list);
    Ok(zval)
}

/// an arena of nodes: the AST of the parser
#[php_class]
#[php(name = "TBela\\CSS\\AstArena")]
pub struct PhpArena {
    handle: u32,
}

impl PhpArena {
    /// the object of an arena handle (the handle is held by the object)
    pub fn from_handle(handle: u32) -> Self {
        runtime::retain_handle(handle);
        Self { handle }
    }

    pub fn handle(&self) -> u32 {
        self.handle
    }
}

impl Drop for PhpArena {
    fn drop(&mut self) {
        runtime::release_handle(self.handle);
    }
}

/// the handle of the arena, its object is the object of the handle
fn handle_of(self_: &ZendClassObject<PhpArena>) -> PhpResult<u32> {
    let handle = self_.try_borrow()?.handle;

    register_arena_object(handle, &self_.std);
    Ok(handle)
}

fn arena_of(self_: &ZendClassObject<PhpArena>) -> PhpResult<Rc<RustArena>> {
    rust_arena(handle_of(self_)?)
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl PhpArena {

    /// the names of the columns, by index (`arenaColumns`)
    pub fn columns() -> Vec<String> {
        COLUMNS.iter().map(|c| (*c).to_string()).collect()
    }

    /// @param int $size the initial capacity (nodes)
    pub fn __construct(size: Option<i64>) -> PhpResult<Self> {
        match call_val("newArena", vec![Val::Num(size.unwrap_or(4096) as f64)])? {
            Val::Arena(handle) => Ok(Self::from_handle(handle)),
            _ => Err(error("the arena could not be created")),
        }
    }

    /// the methods implemented by rust
    #[php(name = "__call")]
    pub fn magic_call(self_: &ZendClassObject<PhpArena>, name: String, args: &ZendHashTable) -> PhpResult<Zval> {
        if !METHODS.contains(&name.as_str()) {
            return Err(PhpException::new(format!("Call to undefined method TBela\\CSS\\AstArena::{name}()"), 0, ce::error()));
        }

        let handle = handle_of(self_)?;

        call(&format!("a.{name}"), arguments(handle, args)?)
    }

    /// the properties of the arena: `root`, `current`, `transferred`, `stringTable`, `stringEpoch`, `errors`,
    /// `inputLengths` and the columns (copies)
    #[php(name = "__get")]
    pub fn magic_get(self_: &ZendClassObject<PhpArena>, name: String) -> PhpResult<Zval> {
        let handle = handle_of(self_)?;
        let arena = || vec![Val::Arena(handle)];

        match name.as_str() {
            "root" => to_zval(&Val::Num(1.0)),
            "current" | "transferred" | "inputLengths" | "stringEpoch" => call(&format!("a.{name}"), arena()),
            "stringTable" => {
                let cache = call_val("a.stringCache", arena())?;
                let count = call_val("a.getStringCount", arena())?;

                to_zval(&Val::object(vec![("cache", cache), ("count", count)]))
            }
            "errors" => {
                // the errors by node id
                let mut errors = ZendHashTable::new();

                if let Val::Array(entries) = call_val("a.errors", arena())? {
                    for entry in entries {
                        if let Val::Array(pair) = entry {
                            if let [id, list] = pair.as_slice() {
                                errors.insert(id.u32() as i64, to_zval(list)?)?;
                            }
                        }
                    }
                }

                let mut zval = Zval::new();
                zval.set_hashtable(errors);
                Ok(zval)
            }
            _ => match COLUMNS.iter().position(|c| *c == name) {
                Some(index) => column_zval(&*rust_arena(handle)?, index),
                None => Err(PhpException::new(format!("Undefined property: TBela\\CSS\\AstArena::${name}"), 0, ce::error())),
            },
        }
    }

    #[php(name = "__isset")]
    pub fn magic_isset(&self, name: String) -> bool {
        matches!(name.as_str(), "root" | "current" | "transferred" | "inputLengths" | "stringEpoch" | "stringTable" | "errors") || COLUMNS.contains(&name.as_str())
    }

    /// an object view of a node
    pub fn to_object(self_: &ZendClassObject<PhpArena>, id: &Zval) -> PhpResult<Zval> {
        runtime::node_zval(handle_of(self_)?, id_of(id))
    }

    /// the nodes of a tree: an iterator of `['node' => ..., 'parent' => ..., 'root' => ...]`
    ///
    /// @param int|AstArenaNode $node the root of the walk
    /// @param ?callable $filter
    /// @param bool $reverse
    pub fn walk(self_: &ZendClassObject<PhpArena>, node: &Zval, filter: Option<&Zval>, reverse: Option<bool>) -> PhpResult<Walker> {
        let handle = handle_of(self_)?;
        let filter = filter.map(to_val).transpose()?.unwrap_or(Val::Null);

        // the filter is kept with the walker
        runtime::scope(|| Walker::start(call_val("a.walk", vec![Val::Arena(handle), Val::Num(id_of(node) as f64), filter, Val::Bool(reverse.unwrap_or(false))])?))
    }

    /// the values of tokens: an iterator of `['value' => ..., 'parent' => ..., ...]`
    ///
    /// @param int|AstArenaNode|array $tokens
    /// @param ?callable $filter
    /// @param bool $reverse
    pub fn walk_values(self_: &ZendClassObject<PhpArena>, tokens: &Zval, filter: Option<&Zval>, reverse: Option<bool>) -> PhpResult<Walker> {
        let handle = handle_of(self_)?;
        let filter = filter.map(to_val).transpose()?.unwrap_or(Val::Null);

        // the filter is kept with the walker
        runtime::scope(|| Walker::start(call_val("a.walkValues", vec![Val::Arena(handle), to_val(tokens)?, filter, Val::Bool(reverse.unwrap_or(false))])?))
    }

    // -- columns

    pub fn get_type(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.data_types.get(id as u32) as i64)
    }

    pub fn type_of(self_: &ZendClassObject<PhpArena>, id: Option<i64>) -> PhpResult<Option<i64>> {
        Ok(match id {
            Some(id) => Some(arena_of(self_)?.data_types.get(id as u32) as i64),
            None => None,
        })
    }

    pub fn set_type(self_: &ZendClassObject<PhpArena>, id: i64, typ: i64) -> PhpResult<()> {
        arena_of(self_)?.data_types.set(id as u32, typ as u8);
        Ok(())
    }

    pub fn set_name(self_: &ZendClassObject<PhpArena>, id: i64, name_id: i64) -> PhpResult<()> {
        arena_of(self_)?.name.set(id as u32, name_id as u32);
        Ok(())
    }

    pub fn set_value(self_: &ZendClassObject<PhpArena>, id: i64, value_id: i64) -> PhpResult<()> {
        arena_of(self_)?.string_value.set(id as u32, value_id as u32);
        Ok(())
    }

    pub fn set_numeric_value(self_: &ZendClassObject<PhpArena>, id: i64, value: f64) -> PhpResult<()> {
        arena_of(self_)?.numeric_value.set(id as u32, value);
        Ok(())
    }

    pub fn get_numeric_value(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<Zval> {
        to_zval(&Val::Num(arena_of(self_)?.numeric_value.get(id as u32)))
    }

    pub fn set_unit(self_: &ZendClassObject<PhpArena>, id: i64, unit: i64) -> PhpResult<()> {
        arena_of(self_)?.unit.set(id as u32, unit as u32);
        Ok(())
    }

    pub fn set_parent(self_: &ZendClassObject<PhpArena>, id: i64, parent_id: i64) -> PhpResult<()> {
        arena_of(self_)?.parents.set(id as u32, parent_id as u32);
        Ok(())
    }

    pub fn get_parent(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.parents.get(id as u32) as i64)
    }

    pub fn get_first_child(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.first_child.get(id as u32) as i64)
    }

    pub fn get_last_child(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.last_child.get(id as u32) as i64)
    }

    pub fn get_next_sibling(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.next_sibling.get(id as u32) as i64)
    }

    pub fn get_previous_sibling(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.previous_sibling.get(id as u32) as i64)
    }

    pub fn get_first_token(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.first_token.get(id as u32) as i64)
    }

    pub fn get_last_token(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.last_token.get(id as u32) as i64)
    }

    pub fn set_color_type(self_: &ZendClassObject<PhpArena>, id: i64, color_type: i64) -> PhpResult<()> {
        arena_of(self_)?.color_type.set(id as u32, color_type as u8);
        Ok(())
    }

    pub fn get_color_type(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.color_type.get(id as u32) as i64)
    }

    pub fn set_flags(self_: &ZendClassObject<PhpArena>, id: i64, flags: i64) -> PhpResult<()> {
        arena_of(self_)?.flags.set(id as u32, flags as u32);
        Ok(())
    }

    pub fn get_flags(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        Ok(arena_of(self_)?.flags.get(id as u32) as i64)
    }

    pub fn has_flags(self_: &ZendClassObject<PhpArena>, id: i64, flag: i64) -> PhpResult<bool> {
        let flag = flag as u32;
        Ok(arena_of(self_)?.flags.get(id as u32) & flag == flag)
    }
}

// ---- nodes ----------------------------------------------------------------------------------------------------------

/// the properties of a node view (`bindings/ast/arena-node.js`)
const NODE_PROPERTIES: &[&str] = &[
    "typ", "nam", "sel", "val", "chi", "tokens", "unit", "cal", "attr", "kin", "sign", "op", "op1", "op2", "l", "r", "loc",
    "state", "errors", "parent",
];

/// an object view of a node: its properties are read from and written to the arena
#[php_class]
#[php(name = "TBela\\CSS\\AstArenaNode")]
#[php(implements(ce = crate::runtime::json_serializable, stub = "\\JsonSerializable"))]
pub struct PhpNode {
    /// the `AstArena` object
    arena: Zval,
    handle: u32,
    id: u32,
}


impl PhpNode {
    pub fn new(arena: Zval, handle: u32, id: u32) -> Self {
        Self { arena, handle, id }
    }

    pub fn handle(&self) -> u32 {
        self.handle
    }

    pub fn id(&self) -> u32 {
        self.id
    }
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl PhpNode {
    /// @param AstArena $arena
    /// @param int $id
    pub fn __construct(arena: &Zval, id: i64) -> PhpResult<Self> {
        match to_val(arena)? {
            Val::Arena(handle) => Ok(Self::new(arena.shallow_clone(), handle, id as u32)),
            _ => Err(PhpException::new("an AstArena is expected".into(), 0, ce::type_error())),
        }
    }

    /// the arena of the node
    pub fn get_arena(&self) -> Zval {
        self.arena.shallow_clone()
    }

    /// the id of the node in its arena
    pub fn get_id(&self) -> i64 {
        self.id as i64
    }

    #[php(name = "__get")]
    pub fn magic_get(&self, name: String) -> PhpResult<Zval> {
        if name == "typ" {
            return to_zval(&Val::Num(rust_arena(self.handle)?.data_types.get(self.id) as f64));
        }

        if !NODE_PROPERTIES.contains(&name.as_str()) {
            return Err(PhpException::new(format!("Undefined property: TBela\\CSS\\AstArenaNode::${name}"), 0, ce::error()));
        }

        call("a.nodeGet", vec![Val::Arena(self.handle), Val::Num(self.id as f64), Val::str(&name)])
    }

    #[php(name = "__set")]
    pub fn magic_set(&self, name: String, value: &Zval) -> PhpResult<()> {
        if name == "typ" {
            let typ = value.long().unwrap_or(0);
            rust_arena(self.handle)?.data_types.set(self.id, typ as u8);
            return Ok(());
        }

        if !NODE_PROPERTIES.contains(&name.as_str()) {
            return Err(PhpException::new(format!("Cannot create property TBela\\CSS\\AstArenaNode::${name}"), 0, ce::error()));
        }

        call_val("a.nodeSet", vec![Val::Arena(self.handle), Val::Num(self.id as f64), Val::str(&name), to_val(value)?])?;
        Ok(())
    }

    #[php(name = "__isset")]
    pub fn magic_isset(&self, name: String) -> PhpResult<bool> {
        if name == "typ" {
            return Ok(true);
        }

        if !NODE_PROPERTIES.contains(&name.as_str()) {
            return Ok(false);
        }

        Ok(!call_val("a.nodeGet", vec![Val::Arena(self.handle), Val::Num(self.id as f64), Val::str(&name)])?.is_nullish())
    }

    /// the plain object of the node
    pub fn to_json(&self) -> PhpResult<Zval> {
        call("a.nodeJSON", vec![Val::Arena(self.handle), Val::Num(self.id as f64)])
    }

    pub fn json_serialize(&self) -> PhpResult<Zval> {
        self.to_json()
    }

    #[php(name = "__debugInfo")]
    pub fn debug_info(&self) -> PhpResult<ZBox<ZendHashTable>> {
        match self.to_json()?.array() {
            Some(json) => Ok(json.to_owned()),
            None => Ok(ZendHashTable::new()),
        }
    }
}

// ---- walkers --------------------------------------------------------------------------------------------------------

/// the iterator of a walk
#[php_class]
#[php(name = "TBela\\CSS\\Walker")]
#[php(implements(ce = ce::iterator, stub = "\\Iterator"))]
pub struct Walker {
    handle: u32,
    current: Zval,
    key: i64,
    started: bool,
}

impl Walker {
    fn start(handle: Val) -> PhpResult<Self> {
        let handle = handle.u32();

        if handle != 0 {
            runtime::walker_created();
        }

        Ok(Self { handle, current: Zval::new(), key: -1, started: false })
    }

    fn advance(&mut self) -> PhpResult<()> {
        self.started = true;

        if self.handle == 0 {
            self.current = Zval::new();
            return Ok(());
        }

        let value = call_val("walkerNext", vec![Val::Num(self.handle as f64)])?;

        if value.is_nullish() {
            self.release();
            self.current = Zval::new();
        } else {
            self.current = to_zval(&value)?;
            self.key += 1;
        }

        Ok(())
    }

    fn release(&mut self) {
        if self.handle != 0 {
            let _ = call_val("walkerFree", vec![Val::Num(self.handle as f64)]);
            self.handle = 0;
            runtime::walker_released();
        }
    }
}

impl Drop for Walker {
    fn drop(&mut self) {
        self.release();
    }
}

#[php_impl]
impl Walker {
    pub fn current(&mut self) -> PhpResult<Zval> {
        if !self.started {
            self.advance()?;
        }

        Ok(self.current.shallow_clone())
    }

    pub fn key(&mut self) -> PhpResult<i64> {
        if !self.started {
            self.advance()?;
        }

        Ok(self.key)
    }

    pub fn next(&mut self) -> PhpResult<()> {
        if !self.started {
            self.advance()?;
        }

        self.advance()
    }

    /// a walk is not restarted: rewind() is allowed before the first value only
    pub fn rewind(&mut self) -> PhpResult<()> {
        if self.started && self.key > 0 {
            return Err(PhpException::new("a walk cannot be rewound".into(), 0, ce::exception()));
        }

        if !self.started {
            self.advance()?;
        }

        Ok(())
    }

    pub fn valid(&mut self) -> PhpResult<bool> {
        if !self.started {
            self.advance()?;
        }

        Ok(!self.current.is_null())
    }
}
