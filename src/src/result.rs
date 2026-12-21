//! The results of the parser and of the renderer (`bindings/printer/result.js`), the source maps
//! (`bindings/printer/sourcemap.js`) and the property lists (`bindings/parser/declaration/list.js`).
//!
//! The results are read-only objects: their properties are the entries of the result of rust.

use crate::runtime::{call, error, object_into_zval, to_val, to_zval};
use ext_php_rs::boxed::ZBox;
use ext_php_rs::prelude::*;
use ext_php_rs::types::{ZendClassObject, ZendHashTable, Zval};
use ext_php_rs::zend::ce;
use rust_css_parser::bindings::value::Val;


/// the entries of a result
struct Entries(Zval);

impl Entries {
    fn new(entries: Vec<(&str, Zval)>) -> PhpResult<Self> {
        let mut table = ZendHashTable::with_capacity(entries.len() as u32);

        for (key, value) in entries {
            table.insert(key, value)?;
        }

        let mut zval = Zval::new();
        zval.set_hashtable(table);
        Ok(Self(zval))
    }

    fn get(&self, class: &str, name: &str) -> PhpResult<Zval> {
        match self.0.array().and_then(|a| a.get(name)) {
            Some(value) => Ok(value.shallow_clone()),
            None => Err(PhpException::new(format!("Undefined property: TBela\\CSS\\{class}::${name}"), 0, ce::error())),
        }
    }

    fn has(&self, name: &str) -> bool {
        self.0.array().and_then(|a| a.get(name)).is_some_and(|v| !v.is_null())
    }

    fn array(&self) -> Zval {
        self.0.shallow_clone()
    }

    fn table(&self) -> ZBox<ZendHashTable> {
        self.0.array().map_or_else(ZendHashTable::new, ToOwned::to_owned)
    }
}

/// a value of an object result
fn entry(value: &Val, key: &str) -> PhpResult<Zval> {
    to_zval(value.get(key))
}

/// a source map object
fn source_map(value: &Val) -> PhpResult<Zval> {
    let mut zval = Zval::new();

    if value.is_nullish() {
        zval.set_null();
        return Ok(zval);
    }

    object_into_zval(ZendClassObject::new(SourceMap { json: to_zval(value)? }), &mut zval);
    Ok(zval)
}

/// the entries of a render result: `code`, `errors`, `stats`, `map`
fn render_entries(render: &Val, errors: Option<Zval>) -> PhpResult<Vec<(&'static str, Zval)>> {
    let mut code = to_zval(render.get("write"))?;

    if code.is_null() {
        code.set_string("", false)?;
    } else if crate::path::WINDOWS {
        // windows: the paths of the inline source map are read with their drive, see path.rs
        if let Some(css) = code.string() {
            code.set_string(&crate::path::inline_source_map(&css, true, false), false)?;
        }
    }

    Ok(vec![
        ("code", code),
        ("errors", match errors {
            Some(errors) => errors,
            None => entry(render, "errors")?,
        }),
        ("stats", entry(render, "stats")?),
        ("map", source_map(&match render.get("map") {
            Val::Str(json) => Val::str(&crate::path::source_map_json(json, crate::path::WINDOWS, false)),
            map => crate::path::source_map(map.clone(), crate::path::WINDOWS, false),
        })?),
    ])
}

/// the result of `parse()`: `ast`, `arena`, `errors`, `stats` and, with the css modules, `mapping`,
/// `cssModuleVariables`, `importMapping`
#[php_class]
#[php(name = "TBela\\CSS\\ParseResult")]
#[php(implements(ce = crate::runtime::json_serializable, stub = "\\JsonSerializable"))]
pub struct ParseResult {
    entries: Entries,
}

impl ParseResult {
    pub fn zval(value: &Val) -> PhpResult<Zval> {
        let mut entries = Vec::new();

        if let Val::Object(items) = value {
            for (key, item) in items {
                entries.push((&**key, to_zval(item)?));
            }
        }

        let mut zval = Zval::new();
        object_into_zval(ZendClassObject::new(Self { entries: Entries::new(entries)? }), &mut zval);
        Ok(zval)
    }
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl ParseResult {

        #[php(name = "__get")]
        pub fn magic_get(&self, name: String) -> PhpResult<Zval> {
            self.entries.get("ParseResult", &name)
        }

        #[php(name = "__isset")]
        pub fn magic_isset(&self, name: String) -> bool {
            self.entries.has(&name)
        }

        #[php(name = "__set")]
        pub fn magic_set(&self, name: String, _value: &Zval) -> PhpResult<()> {
            Err(PhpException::new(format!("Cannot modify readonly property TBela\\CSS\\ParseResult::${name}"), 0, ce::error()))
        }

        /// the properties as an array
        pub fn to_array(&self) -> Zval {
            self.entries.array()
        }

        pub fn json_serialize(&self) -> Zval {
            self.entries.array()
        }

        #[php(name = "__debugInfo")]
        pub fn debug_info(&self) -> ZBox<ZendHashTable> {
            self.entries.table()
        }
}

/// the result of `render()`: `code`, `errors`, `stats` and `map` (a `SourceMap` when the source map is enabled)
#[php_class]
#[php(name = "TBela\\CSS\\RenderResult")]
#[php(implements(ce = crate::runtime::json_serializable, stub = "\\JsonSerializable"))]
pub struct RenderResult {
    entries: Entries,
}

impl RenderResult {
    pub fn zval(render: &Val) -> PhpResult<Zval> {
        let mut zval = Zval::new();
        object_into_zval(ZendClassObject::new(Self { entries: Entries::new(render_entries(render, None)?)? }), &mut zval);
        Ok(zval)
    }
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl RenderResult {

        #[php(name = "__get")]
        pub fn magic_get(&self, name: String) -> PhpResult<Zval> {
            self.entries.get("RenderResult", &name)
        }

        #[php(name = "__isset")]
        pub fn magic_isset(&self, name: String) -> bool {
            self.entries.has(&name)
        }

        #[php(name = "__set")]
        pub fn magic_set(&self, name: String, _value: &Zval) -> PhpResult<()> {
            Err(PhpException::new(format!("Cannot modify readonly property TBela\\CSS\\RenderResult::${name}"), 0, ce::error()))
        }

        /// the properties as an array
        pub fn to_array(&self) -> Zval {
            self.entries.array()
        }

        pub fn json_serialize(&self) -> Zval {
            self.entries.array()
        }

        #[php(name = "__debugInfo")]
        pub fn debug_info(&self) -> ZBox<ZendHashTable> {
            self.entries.table()
        }
}

/// the result of `transform()`: the render result (`code`, `errors`, `stats`, `map`), the `ast` and its `arena` and,
/// with the css modules, `mapping`, `cssModuleVariables`, `importMapping`, `revMapping`
#[php_class]
#[php(name = "TBela\\CSS\\TransformResult")]
#[php(implements(ce = crate::runtime::json_serializable, stub = "\\JsonSerializable"))]
pub struct TransformResult {
    entries: Entries,
}

impl TransformResult {
    /// `{ parse, render, stats }` of rust
    pub fn zval(result: &Val) -> PhpResult<Zval> {
        let parse = result.get("parse");
        let render = result.get("render");
        // the errors of the parser, then the errors of the renderer
        let mut errors = Vec::new();

        for list in [parse.get("errors"), render.get("errors")] {
            if let Val::Array(items) = list {
                errors.extend(items.iter().cloned());
            }
        }

        let mut entries = render_entries(render, Some(to_zval(&Val::Array(errors))?))?;

        // the statistics of the transformation
        entries[2].1 = entry(result, "stats")?;
        entries.push(("ast", entry(parse, "ast")?));
        entries.push(("arena", entry(parse, "arena")?));

        for key in ["mapping", "cssModuleVariables", "importMapping", "revMapping"] {
            if !matches!(parse.get(key), Val::Undefined) {
                entries.push((key, entry(parse, key)?));
            }
        }

        let mut zval = Zval::new();
        object_into_zval(ZendClassObject::new(Self { entries: Entries::new(entries)? }), &mut zval);
        Ok(zval)
    }
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl TransformResult {

        #[php(name = "__get")]
        pub fn magic_get(&self, name: String) -> PhpResult<Zval> {
            self.entries.get("TransformResult", &name)
        }

        #[php(name = "__isset")]
        pub fn magic_isset(&self, name: String) -> bool {
            self.entries.has(&name)
        }

        #[php(name = "__set")]
        pub fn magic_set(&self, name: String, _value: &Zval) -> PhpResult<()> {
            Err(PhpException::new(format!("Cannot modify readonly property TBela\\CSS\\TransformResult::${name}"), 0, ce::error()))
        }

        /// the properties as an array
        pub fn to_array(&self) -> Zval {
            self.entries.array()
        }

        pub fn json_serialize(&self) -> Zval {
            self.entries.array()
        }

        #[php(name = "__debugInfo")]
        pub fn debug_info(&self) -> ZBox<ZendHashTable> {
            self.entries.table()
        }
}

// ---- source maps ----------------------------------------------------------------------------------------------------

/// a source map (version 3)
#[php_class]
#[php(name = "TBela\\CSS\\SourceMap")]
#[php(implements(ce = crate::runtime::json_serializable, stub = "\\JsonSerializable"))]
pub struct SourceMap {
    /// the source map as an array
    json: Zval,
}

impl SourceMap {
    pub fn json(&self) -> &Zval {
        &self.json
    }

    fn json_string(&self) -> PhpResult<String> {
        Ok(to_val(&self.json)?.to_plain().to_json())
    }
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl SourceMap {
    /// @param string|array|null $sourcemaps a source map: its json or its array
    pub fn __construct(sourcemaps: Option<&Zval>) -> PhpResult<Self> {
        let json = match sourcemaps {
            None => None,
            Some(value) if value.is_null() => None,
            Some(value) => match value.str() {
                Some(text) => Some(to_zval(&parse_json(&text)?)?),
                None => Some(value.shallow_clone()),
            },
        };

        Ok(Self {
            json: match json {
                Some(json) => json,
                None => to_zval(&Val::object(vec![
                    ("version", Val::Num(3.0)),
                    ("sources", Val::Array(Vec::new())),
                    ("names", Val::Array(Vec::new())),
                    ("mappings", Val::str("")),
                ]))?,
            },
        })
    }

    /// kept for compatibility: the positions are computed by `find()`
    pub fn compute_positions(&self) {}

    /// the original position of a position of the generated css
    pub fn find(&self, line: i64, column: i64) -> PhpResult<Zval> {
        call("sourceMapFind", vec![Val::str(&self.json_string()?), Val::Num(line as f64), Val::Num(column as f64)])
    }

    /// the source map as a data url
    pub fn to_url(&self) -> PhpResult<Zval> {
        call("sourceMapUrl", vec![Val::str(&self.json_string()?)])
    }

    /// the source map as an array
    pub fn to_json(&self) -> Zval {
        self.json.shallow_clone()
    }

    pub fn json_serialize(&self) -> Zval {
        self.json.shallow_clone()
    }

    /// the source map as json
    #[php(name = "__toString")]
    pub fn to_string(&self) -> PhpResult<String> {
        self.json_string()
    }
}

/// a json string as a value
fn parse_json(text: &str) -> PhpResult<Val> {
    let value: serde_json::Value = serde_json::from_str(text).map_err(|e| error(format!("invalid source map: {e}")))?;
    Ok(Val::from_plain(&rust_css_parser::plain::Plain::from_json(&value)))
}

// ---- property lists -------------------------------------------------------------------------------------------------

/// the declarations of a rule, the duplicates removed and the shorthands computed: an iterator of declaration nodes
#[php_class]
#[php(name = "TBela\\CSS\\PropertyList")]
#[php(implements(ce = ce::iterator, stub = "\\Iterator"))]
pub struct PropertyList {
    arena: Zval,
    options: Zval,
    declarations: Vec<Zval>,
    /// the declarations being iterated
    items: Vec<Zval>,
    position: usize,
}

#[php_impl]
#[php(change_method_case = "camelCase")]
impl PropertyList {
    /// @param AstArena $arena
    /// @param array $options
    pub fn __construct(arena: &Zval, options: Option<&Zval>) -> PhpResult<Self> {
        if !matches!(to_val(arena)?, Val::Arena(_)) {
            return Err(PhpException::new("an AstArena is expected".into(), 0, ce::type_error()));
        }

        Ok(Self {
            arena: arena.shallow_clone(),
            options: options.map_or_else(Zval::new, Zval::shallow_clone),
            declarations: Vec::new(),
            items: Vec::new(),
            position: 0,
        })
    }

    /// @param int|AstArenaNode $declaration
    pub fn add_declaration<'a>(self_: &'a ZendClassObject<PropertyList>, declaration: &Zval) -> PhpResult<&'a ZendClassObject<PropertyList>> {
        self_.try_borrow_mut()?.declarations.push(declaration.shallow_clone());
        Ok(self_)
    }

    /// the declarations
    pub fn to_array(&self) -> PhpResult<Zval> {
        let mut declarations = Vec::with_capacity(self.declarations.len());

        for declaration in &self.declarations {
            declarations.push(to_val(declaration)?);
        }

        let options = Val::Object(crate::options_val(if self.options.is_null() { None } else { Some(&self.options) })?);
        let arena = match to_val(&self.arena)? {
            Val::Arena(handle) => rust_css_parser::bindings::arena_of(handle).map_err(|e| error(e.0))?,
            _ => return Err(PhpException::new("an AstArena is expected".into(), 0, ce::type_error())),
        };

        // the bindings do not export the property list: the crate is called directly
        let ids = std::panic::catch_unwind(std::panic::AssertUnwindSafe(|| {
            let options = rust_css_parser::options::ParserOptions::from_host(&options.to_def());
            let mut list = rust_css_parser::parser::declaration::list::PropertyList::new(&options, None, None, true);

            for declaration in Val::Array(declarations).ids() {
                list.add_declaration(&arena, declaration);
            }

            list.iterate(&arena)
        }))
        .map_err(|_| error("internal error in PropertyList::toArray()".to_string()))?;

        to_zval(&Val::Array(ids.into_iter().map(|id| Val::Num(id as f64)).collect()))
    }

    pub fn rewind(&mut self) -> PhpResult<()> {
        let items = self.to_array()?;

        self.items = items.array().map(|a| a.values().map(Zval::shallow_clone).collect()).unwrap_or_default();
        self.position = 0;
        Ok(())
    }

    pub fn valid(&self) -> bool {
        self.position < self.items.len()
    }

    pub fn current(&self) -> Zval {
        self.items.get(self.position).map_or_else(Zval::new, Zval::shallow_clone)
    }

    pub fn key(&self) -> i64 {
        self.position as i64
    }

    pub fn next(&mut self) {
        self.position += 1;
    }
}
