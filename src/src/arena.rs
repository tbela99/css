//! `AstArena`, `AstArenaNode` and the walkers: the PHP port of `bindings/ast/arena.js` and
//! `bindings/ast/arena-node.js`.
//!
//! The columns (`dataTypes`, `parents`, ...) are read and written by the column methods (`getType()`, `setType()`,
//! ...), the column properties are copies. The other methods are the rust methods of the arena, called by name
//! (`__call()`), like the javascript bindings.

use crate::runtime::{self, call, call_php, call_val, error, register_arena_object, to_val, to_zval, Thrown};
use ext_php_rs::prelude::*;
use ext_php_rs::boxed::ZBox;
use ext_php_rs::convert::FromZvalMut;
use ext_php_rs::flags::DataType;
use ext_php_rs::types::{ZendClassObject, ZendHashTable, Zval};
use ext_php_rs::zend::ce;
use rust_css_parser::ast::arena::AstArena as RustArena;
use rust_css_parser::ast::arena_node::{AstArenaNode as RustNode, NodeValue};
use rust_css_parser::ast::types::WalkerOptionEnum;
use rust_css_parser::ast::walk::{NodeWalker, ValueWalker, WalkerOptions, WalkerValueOptions, WalkerValueResult, WalkerValueType};
use rust_css_parser::bindings::{self, value::Val};
use std::cell::{Cell, RefCell};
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
    "stringEqualsIgnoreCase", "stringStartsWith", "lowerStringId", "normalizeNameId", "atRuleNameId", "stringFlag", "stringText", "releaseSourceCodes", "getName",
    "getValue", "getUnit", "getStringCount", "setFirstChild", "setLastChild", "setNextSibling", "setPreviousSibling",
    "setFirstToken", "getChildAt", "getTokenAt", "setChildAt", "fieldList", "hasField", "field", "fieldTokens", "setField",
    "appendField", "setLeft", "getLeft", "setRight", "getRight", "setOp", "getOp", "setOp2", "getOp2", "setSpan", "copySpan",
    "getSourceId", "getSpanStart", "getSpanEnd", "setSpandStart", "setSpanEnd", "resolveString", "detach", "getValueParent",
    "getValueOwner", "find", "findAll", "findLast", "findByValue", "findValue", "subTokens", "findChild", "findToken",
    "siblings", "children", "tokens", "tokenCount", "setChildren", "setChildList", "setTokens", "setTokenList",
    "moveChildren", "appendChildren", "appendChildList", "appendTokens", "appendTokenList", "appendChild", "appendToken",
    "prependTokens", "equalsIgnoreCase", "startsWith", "resize", "compactStrings", "mark", "isMarked", "release",
    "getErrors", "setErrors", "childCount", "walkIds", "internRange", "setSourceText", "getCapacity", "getLastId",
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
    /// the rust arena of the handle: the handle is held by the object, it is the same arena while the object lives.
    /// the columns are read and written directly
    arena: Option<Rc<RustArena>>,
    /// the object is the object of its handle, see `runtime::register_arena_object()`: once
    registered: Cell<bool>,
    /// the PHP strings of the arena, by string id
    strings: RefCell<StringCache>,
}

/// the PHP strings of an arena by string id: an interned string is copied to PHP once, then shared (its reference count).
/// the ids change when the strings of the arena are renumbered: its string epoch
#[derive(Default)]
struct StringCache {
    epoch: u64,
    strings: Vec<Option<Zval>>,
}

impl StringCache {
    fn get(&mut self, arena: &RustArena, id: u32) -> Zval {
        let epoch = arena.string_epoch();

        if epoch != self.epoch {
            self.strings.clear();
            self.epoch = epoch;
        }

        let index = id as usize;

        if let Some(Some(string)) = self.strings.get(index) {
            return string.shallow_clone();
        }

        let mut string = Zval::new();
        // a string that cannot be created is empty
        let _ = string.set_string(arena.resolve_string(id).as_str(), false);
        let result = string.shallow_clone();

        if self.strings.len() <= index {
            self.strings.resize_with(index + 1, || None);
        }

        self.strings[index] = Some(string);
        result
    }
}

impl PhpArena {
    /// the object of an arena handle (the handle is held by the object)
    pub fn from_handle(handle: u32) -> Self {
        runtime::retain_handle(handle);
        Self { handle, arena: bindings::arena_of(handle).ok(), registered: Cell::new(false), strings: RefCell::new(StringCache::default()) }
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
    let this = self_.try_borrow()?;

    if !this.registered.get() {
        register_arena_object(this.handle, &self_.std);
        this.registered.set(true);
    }

    Ok(this.handle)
}

/// a string of the arena: its string id is read from a column, the PHP string is the one of the cache
fn arena_string(self_: &ZendClassObject<PhpArena>, string_id: impl FnOnce(&RustArena) -> u32) -> PhpResult<Zval> {
    let this = self_.try_borrow()?;

    if !this.registered.get() {
        register_arena_object(this.handle, &self_.std);
        this.registered.set(true);
    }

    let owned;
    let arena: &RustArena = match &this.arena {
        Some(arena) => arena,
        None => {
            owned = rust_arena(this.handle)?;
            &owned
        }
    };
    let id = string_id(arena);
    let string = this.strings.borrow_mut().get(arena, id);

    Ok(string)
}

/// read or write the columns of the rust arena of the object: no lookup of the handle, no copy of the arena
fn with_columns<R>(self_: &ZendClassObject<PhpArena>, f: impl FnOnce(&RustArena) -> R) -> PhpResult<R> {
    let this = self_.try_borrow()?;

    if !this.registered.get() {
        register_arena_object(this.handle, &self_.std);
        this.registered.set(true);
    }

    match &this.arena {
        Some(arena) => Ok(f(arena)),
        None => Ok(f(&*rust_arena(this.handle)?)),
    }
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

    /// parse css with the options of the stylesheet of the arena, and append its nodes to the stylesheet: the result is
    /// the stylesheet, with the errors and the stats of the css
    pub fn append_text(self_: &ZendClassObject<PhpArena>, input: &Zval) -> PhpResult<Zval> {
        crate::append(handle_of(self_)?, "appendText", input, false)
    }

    /// load a file, parse it with the options of the stylesheet of the arena, and append its nodes to the stylesheet: the
    /// result is the stylesheet, with the errors and the stats of the file
    pub fn append_file(self_: &ZendClassObject<PhpArena>, file: &Zval) -> PhpResult<Zval> {
        crate::append(handle_of(self_)?, "appendFile", file, true)
    }

    /// renumber the nodes: the new id by old id. the nodes of `$errors` (the errors of a result) are updated
    pub fn compact(self_: &ZendClassObject<PhpArena>, errors: OptionalRef) -> PhpResult<Zval> {
        remap_errors(call("a.compact", vec![Val::Arena(handle_of(self_)?)])?, errors)
    }

    /// renumber the nodes and release the unused memory: the new id by old id. the nodes of `$errors` are updated
    pub fn trim(self_: &ZendClassObject<PhpArena>, errors: OptionalRef) -> PhpResult<Zval> {
        remap_errors(call("a.trim", vec![Val::Arena(handle_of(self_)?)])?, errors)
    }

    /// the nodes of a tree: an iterator of node ids
    ///
    /// @param int|AstArenaNode $node the root of the walk
    /// @param callable|array|null $filter `fn (AstArena $arena, int $node): ?int`, or the options `filter`, `reverse`,
    /// `children`, `attributes`
    /// @param bool $reverse
    pub fn walk(self_: &ZendClassObject<PhpArena>, node: &Zval, filter: Option<&Zval>, reverse: Option<bool>) -> PhpResult<Walker> {
        let walk = Walk::new(handle_of(self_)?)?;
        let options = filter.and_then(filter_options);
        let option = |name: &str| options.and_then(|o| o.get(name)).filter(|v| !v.is_null());
        let callable = if options.is_some() { option("filter") } else { filter };

        let walker = NodeWalker::with_options(
            id_of(node),
            WalkerOptions {
                // the reverse argument is not used with the options
                reverse: if options.is_some() { option("reverse").is_some_and(truthy) } else { reverse.unwrap_or(false) },
                children: option("children").map(truthy),
                attributes: option("attributes").is_some_and(truthy),
                filter: walk.callback(callable).map(|filter| -> rust_css_parser::ast::walk::WalkerFilter<'static> {
                    Box::new(move |_, node| match filter(&[node]) {
                        Some(Val::Num(n)) => Some(n as u32),
                        Some(_) => None,
                        None => Some(WalkerOptionEnum::Stop),
                    })
                }),
            },
        );

        Ok(Walker::new(walk, Iter::Node(walker)))
    }

    /// the tokens of a value: an iterator of token ids
    ///
    /// @param int|AstArenaNode|array $tokens
    /// @param callable|array|null $filter `fn (AstArena $arena, int $token, int $event): int|array|null`, or the options
    /// `fn`, `type`, `event`
    /// @param bool $reverse
    pub fn walk_values(self_: &ZendClassObject<PhpArena>, tokens: &Zval, filter: Option<&Zval>, reverse: Option<bool>) -> PhpResult<Walker> {
        let walk = Walk::new(handle_of(self_)?)?;
        let options = filter.and_then(filter_options);
        let option = |name: &str| options.and_then(|o| o.get(name)).filter(|v| !v.is_null());
        let callable = if options.is_some() { option("fn") } else { filter };
        let type_ = match option("type") {
            None => None,
            Some(type_) => match walk.callback(Some(type_)) {
                Some(filter) => Some(WalkerValueType::Fn(Box::new(move |_, token| filter(&[token]).is_some_and(|v| v.truthy())))),
                None => match to_val(type_)? {
                    Val::Num(n) => Some(WalkerValueType::Type(n as u8)),
                    types => Some(WalkerValueType::Types(types.ids().into_iter().map(|id| id as u8).collect())),
                },
            },
        };
        let options = WalkerValueOptions {
            event: option("event").and_then(Zval::long).map(|event| event as u32),
            fn_: walk.callback(callable).map(|filter| -> rust_css_parser::ast::walk::WalkerValueFilter<'static> {
                Box::new(move |_, token, event| match filter(&[token, event]) {
                    Some(Val::Num(n)) => WalkerValueResult::Option(n as u32),
                    Some(items @ Val::Array(_)) => WalkerValueResult::Tokens(items.ids()),
                    Some(_) => WalkerValueResult::None,
                    None => WalkerValueResult::Option(WalkerOptionEnum::Stop),
                })
            }),
            type_,
        };
        let reverse = reverse.unwrap_or(false);
        let walker = if tokens.is_array() {
            ValueWalker::of_tokens(&to_val(tokens)?.ids(), options, reverse)
        } else {
            ValueWalker::of_node(&walk.arena, id_of(tokens), options, reverse)
        };

        Ok(Walker::new(walk, Iter::Value(walker)))
    }

    // -- columns

    pub fn get_type(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.data_types.get(id as u32) as i64)
    }

    pub fn type_of(self_: &ZendClassObject<PhpArena>, id: Option<i64>) -> PhpResult<Option<i64>> {
        Ok(match id {
            Some(id) => Some(with_columns(self_, |arena| arena.data_types.get(id as u32) as i64)?),
            None => None,
        })
    }

    pub fn set_type(self_: &ZendClassObject<PhpArena>, id: i64, typ: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.data_types.set(id as u32, typ as u8))
    }

    pub fn set_name(self_: &ZendClassObject<PhpArena>, id: i64, name_id: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.name.set(id as u32, name_id as u32))
    }

    pub fn set_value(self_: &ZendClassObject<PhpArena>, id: i64, value_id: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.string_value.set(id as u32, value_id as u32))
    }

    pub fn set_numeric_value(self_: &ZendClassObject<PhpArena>, id: i64, value: f64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.numeric_value.set(id as u32, value))
    }

    pub fn get_numeric_value(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<Zval> {
        to_zval(&Val::Num(with_columns(self_, |arena| arena.numeric_value.get(id as u32))?))
    }

    pub fn set_unit(self_: &ZendClassObject<PhpArena>, id: i64, unit: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.unit.set(id as u32, unit as u32))
    }

    pub fn set_parent(self_: &ZendClassObject<PhpArena>, id: i64, parent_id: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.parents.set(id as u32, parent_id as u32))
    }

    pub fn get_parent(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.parents.get(id as u32) as i64)
    }

    pub fn get_first_child(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.first_child.get(id as u32) as i64)
    }

    pub fn get_last_child(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.last_child.get(id as u32) as i64)
    }

    pub fn get_next_sibling(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.next_sibling.get(id as u32) as i64)
    }

    pub fn get_previous_sibling(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.previous_sibling.get(id as u32) as i64)
    }

    pub fn get_first_token(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.first_token.get(id as u32) as i64)
    }

    pub fn get_last_token(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.last_token.get(id as u32) as i64)
    }

    pub fn set_color_type(self_: &ZendClassObject<PhpArena>, id: i64, color_type: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.color_type.set(id as u32, color_type as u8))
    }

    pub fn get_color_type(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.color_type.get(id as u32) as i64)
    }

    pub fn set_flags(self_: &ZendClassObject<PhpArena>, id: i64, flags: i64) -> PhpResult<()> {
        with_columns(self_, |arena| arena.flags.set(id as u32, flags as u32))
    }

    pub fn get_flags(self_: &ZendClassObject<PhpArena>, id: i64) -> PhpResult<i64> {
        with_columns(self_, |arena| arena.flags.get(id as u32) as i64)
    }

    // -- strings: the string id is read from the column, the string is the one of the cache

    /// the name of a node or a token
    pub fn get_name(self_: &ZendClassObject<PhpArena>, id: &Zval) -> PhpResult<Zval> {
        let id = id_of(id);

        arena_string(self_, |arena| arena.name.get(id))
    }

    /// the selector of a rule: its name
    pub fn get_selector(self_: &ZendClassObject<PhpArena>, id: &Zval) -> PhpResult<Zval> {
        let id = id_of(id);

        arena_string(self_, |arena| arena.name.get(id))
    }

    /// the string value of a token
    pub fn get_value(self_: &ZendClassObject<PhpArena>, id: &Zval) -> PhpResult<Zval> {
        let id = id_of(id);

        arena_string(self_, |arena| arena.string_value.get(id))
    }

    /// the unit of a dimension
    pub fn get_unit(self_: &ZendClassObject<PhpArena>, id: &Zval) -> PhpResult<Zval> {
        let id = id_of(id);

        arena_string(self_, |arena| arena.unit.get(id))
    }

    /// the string value of a token
    pub fn str(self_: &ZendClassObject<PhpArena>, id: &Zval) -> PhpResult<Zval> {
        let id = id_of(id);

        arena_string(self_, |arena| arena.string_value.get(id))
    }

    pub fn has_flags(self_: &ZendClassObject<PhpArena>, id: i64, flag: i64) -> PhpResult<bool> {
        let flag = flag as u32;
        with_columns(self_, |arena| arena.flags.get(id as u32) & flag == flag)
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

        // the strings, the numbers and null are read from the arena, the nodes and the other values by the bindings
        let arena = rust_arena(self.handle)?;

        match RustNode::new(&arena, self.id).get(&name) {
            NodeValue::Str(string) => {
                let mut zval = Zval::new();
                zval.set_string(&string, false)?;
                Ok(zval)
            }
            NodeValue::Num(n) => to_zval(&Val::Num(n)),
            NodeValue::Undefined | NodeValue::Null => Ok(Zval::null()),
            _ => call("a.nodeGet", vec![Val::Arena(self.handle), Val::Num(self.id as f64), Val::str(&name)]),
        }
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

/// an optional argument passed by reference
pub struct OptionalRef<'a>(Option<&'a mut Zval>);

impl<'a> FromZvalMut<'a> for OptionalRef<'a> {
    const TYPE: DataType = DataType::Mixed;
    const NULLABLE: bool = true;
    const BY_REF: bool = true;

    fn from_zval_mut(zval: &'a mut Zval) -> Option<Self> {
        Some(Self(Some(zval)))
    }

    fn from_missing() -> Option<Self> {
        Some(Self(None))
    }
}

/// the options of a walk: an array that is not a callable
fn filter_options(filter: &Zval) -> Option<&ZendHashTable> {
    filter.array().filter(|_| !filter.is_callable())
}

fn truthy(value: &Zval) -> bool {
    value.coerce_to_bool()
}

/// replace the node ids of the errors after the nodes are renumbered: `mapping` is the new id by old id. the mapping is
/// returned
fn remap_errors(mapping: Zval, errors: OptionalRef) -> PhpResult<Zval> {
    let Some(errors) = errors.0 else {
        return Ok(mapping);
    };
    let Some(list) = errors.array() else {
        return Ok(mapping);
    };
    let mut updated = list.to_owned();

    for (index, item) in list.values().enumerate() {
        let Some((entries, node)) = item.array().and_then(|entries| Some((entries, entries.get("node")?.long()?))) else {
            continue;
        };
        let id = mapping.array().and_then(|m| m.get_index(node)).and_then(Zval::long).filter(|id| *id != 0);
        let mut entries = entries.to_owned();

        entries.insert("node", id)?;
        updated.insert_at_index(index as i64, entries)?;
    }

    errors.set_hashtable(updated);
    Ok(mapping)
}

/// the arena of a walk, and the exception thrown by its filter
struct Walk {
    arena: Rc<RustArena>,
    /// the `AstArena` object: it is given to the filters, and kept until the end of the walk
    object: Zval,
    thrown: Rc<RefCell<Option<Thrown>>>,
}

impl Walk {
    fn new(handle: u32) -> PhpResult<Self> {
        Ok(Self { arena: rust_arena(handle)?, object: runtime::arena_zval(handle)?, thrown: Rc::default() })
    }

    /// a callback of the walk: it returns None when it threw an exception, then it is not called again. None when the
    /// value is not a callable
    fn callback(&self, callable: Option<&Zval>) -> Option<impl Fn(&[u32]) -> Option<Val> + 'static> {
        let callable = callable.filter(|c| c.is_callable())?.shallow_clone();
        let (object, thrown) = (self.object.shallow_clone(), self.thrown.clone());

        Some(move |ids: &[u32]| {
            if thrown.borrow().is_some() {
                return None;
            }

            let mut args = vec![object.shallow_clone()];

            for id in ids {
                let mut zval = Zval::new();
                zval.set_long(*id as i64);
                args.push(zval);
            }

            match call_php(&callable, &args) {
                Ok(result) => Some(to_val(&result).unwrap_or_default()),
                Err(error) => {
                    *thrown.borrow_mut() = Some(error);
                    None
                }
            }
        })
    }
}

enum Iter {
    Node(NodeWalker<'static>),
    Value(ValueWalker<'static>),
}

/// the iterator of a walk
#[php_class]
#[php(name = "TBela\\CSS\\Walker")]
#[php(implements(ce = ce::iterator, stub = "\\Iterator"))]
pub struct Walker {
    /// None when the walk is finished
    walk: Option<(Walk, Iter)>,
    current: Option<u32>,
    key: i64,
    started: bool,
}

impl Walker {
    fn new(walk: Walk, iter: Iter) -> Self {
        Self { walk: Some((walk, iter)), current: None, key: -1, started: false }
    }

    /// the next node: the exception thrown by the filter ends the walk and is thrown again
    fn advance(&mut self) -> PhpResult<()> {
        self.started = true;
        self.current = None;

        // the walk is taken while it runs: the filter may read the walker
        let Some((walk, mut iter)) = self.walk.take() else {
            return Ok(());
        };
        let next = match &mut iter {
            Iter::Node(walker) => walker.next(&walk.arena),
            Iter::Value(walker) => walker.next(&walk.arena),
        };

        if let Some(thrown) = walk.thrown.borrow_mut().take() {
            return Err(thrown.into_exception());
        }

        if next.is_some() {
            self.current = next;
            self.key += 1;
            self.walk = Some((walk, iter));
        }

        Ok(())
    }
}

#[php_impl]
impl Walker {
    pub fn current(&mut self) -> PhpResult<Option<i64>> {
        if !self.started {
            self.advance()?;
        }

        Ok(self.current.map(i64::from))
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

        Ok(self.current.is_some())
    }
}
