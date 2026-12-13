//! The PHP extension of rust-css-parser: the API of the javascript bindings (`bindings/node.js`, `bindings/exports.js`)
//! in the `TBela\CSS` namespace.
//!
//! - `parse()` and `transform()` resolve the `@import` rules and the css modules with `load()` (the callbacks are
//!   synchronous in PHP). `parseSync()` and `transformSync()` are aliases of `parse()` and `transform()`
//! - the enums of the typescript API are classes of constants: `EnumToken::RuleNodeType`, ...
//! - the errors are `TBela\CSS\CssException`s. an exception thrown by a callback (visitor, `load`, ...) is thrown
//!   again by the function that called it

#![cfg_attr(windows, feature(abi_vectorcall))]
#![allow(clippy::needless_pass_by_value)]

mod arena;
mod enums;
mod result;
mod runtime;

use crate::arena::{PhpArena, PhpNode, Walker};
use crate::result::{ParseResult, PropertyList, RenderResult, SourceMap, TransformResult};
use crate::runtime::{call, call_val, error, scope, to_val, to_zval};
use ext_php_rs::builders::ClassBuilder;
use ext_php_rs::flags::{ClassFlags, ConstantFlags};
use ext_php_rs::prelude::*;
use ext_php_rs::types::Zval;
use ext_php_rs::zend::{ce, ModuleEntry};
use ext_php_rs::{info_table_end, info_table_row, info_table_start};
use rust_css_parser::bindings::value::Val;
use rust_css_parser::fs::resolve::resolve as resolve_path;
use std::rc::Rc;

/// the version of the package (src/Cargo.toml, package.json): the version of rust-css-parser, or a patch release of the
/// extension with the same crate
#[php_const]
#[php(name = "TBela\\CSS\\VERSION")]
pub const VERSION: &str = env!("CARGO_PKG_VERSION");

/// the error of a function of the parser
#[php_class]
#[php(name = "TBela\\CSS\\CssException")]
#[php(extends(ce = ce::exception, stub = "\\Exception"))]
#[derive(Default)]
pub struct CssException;

// ---- arguments ------------------------------------------------------------------------------------------------------

/// the options: an object
pub(crate) fn options_val(options: Option<&Zval>) -> PhpResult<Vec<(Rc<str>, Val)>> {
    let mut entries = match options.map(to_val).transpose()? {
        None | Some(Val::Null) | Some(Val::Undefined) => Vec::new(),
        Some(Val::Object(entries)) => entries,
        Some(Val::Array(items)) if items.is_empty() => Vec::new(),
        Some(_) => return Err(PhpException::new("the options must be an array".into(), 0, ce::type_error())),
    };

    preserve_declarations(&mut entries)?;
    Ok(entries)
}

/// `preserveDeclarations` (a property name or a list of property names, the option of @tbela99/css-parser 2.5.0):
/// the properties whose duplicate declarations are kept by `Features::REMOVE_DUPLICATE_DECLARATIONS`. rust-css-parser
/// 2.5.0 reads them from the string or array form of `removeDuplicateDeclarations`: the names are added to it
fn preserve_declarations(entries: &mut Vec<(Rc<str>, Val)>) -> PhpResult<()> {
    let Some(position) = entries.iter().position(|(k, _)| &**k == "preserveDeclarations") else {
        return Ok(());
    };

    let (_, value) = entries.remove(position);
    let invalid = || PhpException::new("the option preserveDeclarations must be a property name or a list of property names".into(), 0, ce::type_error());
    let mut names: Vec<Val> = match value {
        Val::Null | Val::Undefined => return Ok(()),
        Val::Str(name) => vec![Val::Str(name)],
        Val::Array(items) if items.iter().all(|item| matches!(item, Val::Str(_))) => items,
        _ => return Err(invalid()),
    };

    match entries.iter_mut().find(|(k, _)| &**k == "removeDuplicateDeclarations") {
        None => entries.push((Rc::from("removeDuplicateDeclarations"), Val::Array(names))),
        Some((_, current)) => match current {
            Val::Null | Val::Undefined => *current = Val::Array(names),
            Val::Str(name) => {
                names.insert(0, Val::Str(name.clone()));
                *current = Val::Array(names);
            }
            Val::Array(items) => items.append(&mut names),
            // the deprecated boolean: false keeps every duplicate, true removes them but the listed properties
            Val::Bool(false) => {}
            _ => *current = Val::Array(names),
        },
    }

    Ok(())
}

fn get<'a>(entries: &'a [(Rc<str>, Val)], key: &str) -> Option<&'a Val> {
    entries.iter().find(|(k, _)| &**k == key).map(|(_, v)| v).filter(|v| !v.is_nullish())
}

/// set an option when it is not set
fn default(entries: &mut Vec<(Rc<str>, Val)>, key: &str, value: impl FnOnce() -> Val) {
    match entries.iter_mut().find(|(k, _)| &**k == key) {
        Some((_, v)) if v.is_nullish() => *v = value(),
        Some(_) => {}
        None => entries.push((Rc::from(key), value())),
    }
}

/// the working directory of PHP: `getcwd()`. with ZTS, `chdir()` changes the virtual working directory of the thread,
/// not the one of the process (`std::env::current_dir()`)
fn php_cwd() -> String {
    ext_php_rs::types::ZendCallable::try_from_name("getcwd")
        .ok()
        .and_then(|getcwd| getcwd.try_call(vec![]).ok())
        .and_then(|cwd| cwd.string())
        .or_else(|| std::env::current_dir().ok().map(|d| d.to_string_lossy().into_owned()))
        .unwrap_or_default()
}

fn current_directory() -> Val {
    Val::str(&php_cwd())
}

/// the arguments `(input, options)` or `(['input' => ..., 'file' => ..., ...options])`: the input, the options and
/// the file to load
fn split_arguments(input: &Zval, options: Option<&Zval>) -> PhpResult<(Val, Vec<(Rc<str>, Val)>, Option<Val>)> {
    if input.is_array() {
        let mut entries = options_val(Some(input))?;
        let mut css = Val::Undefined;
        let mut file = None;

        entries.retain(|(key, value)| match &**key {
            "input" => {
                css = value.clone();
                false
            }
            "file" => {
                file = Some(value.clone()).filter(|v| !v.is_nullish());
                false
            }
            _ => true,
        });

        name_visitors(&mut entries);
        return Ok((css, entries, file));
    }

    let mut entries = options_val(options)?;

    name_visitors(&mut entries);
    Ok((to_val(input)?, entries, None))
}

/// a callable visitor visits every node: `'visitor' => $callable` and `'visitor' => [$callable, ...]`. the
/// javascript bindings read the name of the function (`visitor` for `{visitor: (arena, node) => {}}`, the node type
/// for `function RuleNodeType(arena, node) {}`): a PHP callable has no name, it is named `All`
fn name_visitors(entries: &mut [(Rc<str>, Val)]) {
    let name = |value: &mut Val| {
        if let Val::Fn(id, name) = value {
            if name.is_empty() {
                *value = Val::Fn(*id, Rc::from("All"));
            }
        }
    };

    if let Some((_, visitor)) = entries.iter_mut().find(|(key, _)| &**key == "visitor") {
        match visitor {
            Val::Array(items) => items.iter_mut().for_each(name),
            value => name(value),
        }
    }
}

/// the default loader
fn default_loader() -> Val {
    let mut name = Zval::new();
    let _ = name.set_string("TBela\\CSS\\load", false);
    runtime::callback_value(name)
}

/// the content of `file` (the `file` argument of `parse()` and `transform()`), its options
fn load_file(file: Val, mut options: Vec<(Rc<str>, Val)>) -> PhpResult<(Val, Vec<(Rc<str>, Val)>)> {
    let content = match get(&options, "load") {
        Some(Val::Fn(..)) => {
            let loader = to_zval(get(&options, "load").unwrap_or(&Val::Undefined))?;
            let file = to_zval(&file)?;
            let empty = String::new();
            to_val(&loader.try_call(vec![&file, &empty, &false])?)?
        }
        _ => load_val(&file, &php_cwd(), 0)?,
    };

    default(&mut options, "src", || file.clone());
    Ok((content, options))
}

/// run an async call of the bindings (`parse`, `transform`) until it completes
fn run(method: &str, input: Val, options: Vec<(Rc<str>, Val)>) -> PhpResult<Val> {
    let task = call_val(method, vec![input, Val::Object(options)])?;

    loop {
        let state = call_val("poll", vec![task.clone()])?;

        if state.get("done").truthy() {
            return Ok(state.get("value").clone());
        }

        // the callbacks of PHP are synchronous: a pending promise is an error
        let pending = state.get("pending").ids();

        if pending.is_empty() {
            return Err(error("the task is pending"));
        }

        for id in pending {
            call_val("settle", vec![Val::Num(id as f64), Val::Bool(false), Val::str("a promise was returned to PHP")])?;
        }
    }
}

// ---- parser ---------------------------------------------------------------------------------------------------------

/// Parse css: the `@import` rules and the css modules are loaded by `load()` (the `load` option)
///
/// @param string|array $css the css, or the options with the css (`input`) or the file to parse (`file`)
/// @param array $options the options of the parser
#[php_function]
#[php(name = "TBela\\CSS\\parse")]
pub fn parse(css: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    scope(|| {
        let (input, mut options, file) = split_arguments(css, options)?;
        let (input, mut options) = match file {
            Some(file) => load_file(file, std::mem::take(&mut options))?,
            None => (input, options),
        };

        default(&mut options, "load", default_loader);
        default(&mut options, "cwd", current_directory);
        ParseResult::zval(&run("parse", input, options)?)
    })
}

/// Transform css: parse, then render. the `@import` rules and the css modules are loaded by `load()`
///
/// @param string|array $css the css, or the options with the css (`input`) or the file to transform (`file`)
/// @param array $options the options of the parser and of the renderer
#[php_function]
#[php(name = "TBela\\CSS\\transform")]
pub fn transform(css: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    scope(|| {
        let (input, mut options, file) = split_arguments(css, options)?;
        let (input, mut options) = match file {
            Some(file) => load_file(file, std::mem::take(&mut options))?,
            None => (input, options),
        };

        default(&mut options, "load", default_loader);
        default(&mut options, "cwd", current_directory);
        TransformResult::zval(&run("transform", input, options)?)
    })
}

/// Alias of `parse()`
///
/// @param string|array $css the css, or the options with the css (`input`) or the file to parse (`file`)
/// @param array $options the options of the parser
#[php_function]
#[php(name = "TBela\\CSS\\parseSync")]
pub fn parse_sync(css: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    parse(css, options)
}

/// Alias of `transform()`
///
/// @param string|array $css the css, or the options with the css (`input`) or the file to transform (`file`)
/// @param array $options the options of the parser and of the renderer
#[php_function]
#[php(name = "TBela\\CSS\\transformSync")]
pub fn transform_sync(css: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    transform(css, options)
}

/// Render a node
///
/// @param AstArena $arena
/// @param int|AstArenaNode $data the node
/// @param array $options the options of the renderer
/// @param ?array $mapping the mapping of the css modules (`['mapping' => [...], 'importMapping' => [...]]`)
#[php_function]
#[php(name = "TBela\\CSS\\render")]
pub fn render(arena: &Zval, data: &Zval, options: Option<&Zval>, mapping: Option<&Zval>) -> PhpResult<Zval> {
    scope(|| {
        let mut options = options_val(options)?;

        default(&mut options, "cwd", current_directory);

        let mapping = mapping.map(to_val).transpose()?.unwrap_or(Val::Null);

        RenderResult::zval(&call_val("render", vec![to_val(arena)?, to_val(data)?, Val::Object(options), mapping, Val::Bool(false)])?)
    })
}

/// Render a token
///
/// @param AstArena $arena
/// @param int|AstArenaNode $token
/// @param array $options the options of the renderer
#[php_function]
#[php(name = "TBela\\CSS\\renderValue")]
pub fn render_value(arena: &Zval, token: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    call("renderValue", vec![to_val(arena)?, to_val(token)?, Val::Object(options_val(options)?)])
}

/// Parse a css value: `['arena' => ..., 'tokens' => [...], 'errors' => [...]]`, the arena, the ids of the tokens and the
/// parse errors. The tokens are allocated in the arena, or in a new arena when it is `null`
///
/// @param ?AstArena $arena
/// @param string $src
/// @param ?array $options `['src' => ..., 'parseColor' => true]`
#[php_function]
#[php(name = "TBela\\CSS\\parseString")]
pub fn parse_string(arena: &Zval, src: &str, options: Option<&Zval>) -> PhpResult<Zval> {
    let options = match options {
        Some(options) if options.is_null() => Val::Null,
        None => Val::object(vec![("parseColor", Val::Bool(true))]),
        options => Val::Object(options_val(options)?),
    };

    call("parseString", vec![to_val(arena)?, Val::str(src), options])
}

/// Parse declarations: `['arena' => AstArena, 'nodes' => [ids]]`. `parseDeclarations($arena, $declaration)` allocates the
/// nodes in the arena, `parseDeclarations($declaration)` in a new arena. The order of the 2.4 versions,
/// `parseDeclarations($declaration, $arena)`, is accepted
///
/// @param AstArena|string $arena the arena of the nodes, or the declarations
/// @param AstArena|string|null $declaration the declarations, or the arena
#[php_function]
#[php(name = "TBela\\CSS\\parseDeclarations")]
pub fn parse_declarations(arena: &Zval, declaration: Option<&Zval>) -> PhpResult<Zval> {
    // the arena first (the order of rust-css-parser 2.5), or the declarations first
    let (arena, declaration) = match (arena.string(), declaration) {
        (Some(css), arena) => (arena.filter(|a| !a.is_null()).map(to_val).transpose()?.unwrap_or(Val::Undefined), css),
        (None, Some(css)) => (to_val(arena)?, css.string().ok_or_else(|| PhpException::new("parseDeclarations(): the declarations must be a string".into(), 0, ce::type_error()))?),
        (None, None) => return Err(PhpException::new("parseDeclarations(): the declarations are missing".into(), 0, ce::type_error())),
    };

    call("parseDeclarations", vec![arena, Val::str(&declaration)])
}

/// Minify a stylesheet: the id of the minified node
///
/// @param AstArena $arena
/// @param int|AstArenaNode $ast
/// @param array $options
/// @param bool $recursive
/// @param ?array $errors
/// @param bool $nestingContent
#[php_function]
#[php(name = "TBela\\CSS\\minify")]
pub fn minify(arena: &Zval, ast: &Zval, options: Option<&Zval>, recursive: Option<bool>, errors: Option<&Zval>, nesting_content: Option<bool>) -> PhpResult<Zval> {
    let errors = errors.map(to_val).transpose()?.unwrap_or(Val::Undefined);

    call(
        "minify",
        vec![
            to_val(arena)?,
            to_val(ast)?,
            Val::Object(options_val(options)?),
            Val::Bool(recursive.unwrap_or(false)),
            errors,
            Val::Bool(nesting_content.unwrap_or(false)),
        ],
    )
}

/// Convert a color: the id of the converted token, null when the color cannot be converted
///
/// @param AstArena $arena
/// @param int|AstArenaNode $token
/// @param int $to a `ColorType`
#[php_function]
#[php(name = "TBela\\CSS\\convertColor")]
pub fn convert_color(arena: &Zval, token: &Zval, to: i64) -> PhpResult<Zval> {
    call("convertColor", vec![to_val(arena)?, to_val(token)?, Val::Num(to as f64)])
}

/// The distance between two colors in the okLab space, null when a token is not a color
#[php_function]
#[php(name = "TBela\\CSS\\okLabDistance")]
pub fn ok_lab_distance(arena: &Zval, color1: &Zval, color2: &Zval) -> PhpResult<Zval> {
    call("okLabDistance", vec![to_val(arena)?, to_val(color1)?, to_val(color2)?])
}

/// Whether two colors are close in the okLab space
#[php_function]
#[php(name = "TBela\\CSS\\isOkLabClose")]
pub fn is_ok_lab_close(arena: &Zval, color1: &Zval, color2: &Zval, threshold: Option<f64>) -> PhpResult<Zval> {
    let threshold = threshold.map_or(Val::Undefined, Val::Num);

    call("isOkLabClose", vec![to_val(arena)?, to_val(color1)?, to_val(color2)?, threshold])
}

/// The deltaE ITP distance between two colors (CSS Color HDR 1), null when a token is not a color
#[php_function]
#[php(name = "TBela\\CSS\\hdr1ColorDistance")]
pub fn hdr1_color_distance(arena: &Zval, color1: &Zval, color2: &Zval) -> PhpResult<Zval> {
    call("hdr1ColorDistance", vec![to_val(arena)?, to_val(color1)?, to_val(color2)?])
}

/// Whether two colors are close with the deltaE ITP distance (CSS Color HDR 1), the threshold is 1 by default
#[php_function]
#[php(name = "TBela\\CSS\\isHDR1ColorClose")]
pub fn is_hdr1_color_close(arena: &Zval, color1: &Zval, color2: &Zval, threshold: Option<f64>) -> PhpResult<Zval> {
    let threshold = threshold.map_or(Val::Undefined, Val::Num);

    call("isHDR1ColorClose", vec![to_val(arena)?, to_val(color1)?, to_val(color2)?, threshold])
}

/// Parse a css value definition syntax (webref)
#[php_function]
#[php(name = "TBela\\CSS\\parseSyntax")]
pub fn parse_syntax(syntax: &str) -> PhpResult<Zval> {
    call("parseSyntax", vec![Val::str(syntax)])
}

/// The directory of a path
#[php_function]
#[php(name = "TBela\\CSS\\dirname")]
pub fn dirname(path: &str) -> PhpResult<Zval> {
    call("dirname", vec![Val::str(path)])
}

/// Resolve a path: `['absolute' => ..., 'relative' => ...]`
///
/// @param string $url the url or the path to resolve
/// @param string $currentDirectory the directory of the url
/// @param ?string $cwd the directory the relative path is relative to
#[php_function]
#[php(name = "TBela\\CSS\\resolve")]
pub fn resolve(url: &str, current_directory: &str, cwd: Option<String>) -> PhpResult<Zval> {
    let cwd = cwd.map_or(Val::Undefined, |c| Val::str(&c));

    call("resolve", vec![Val::str(url), Val::str(current_directory), cwd])
}

// ---- loader ---------------------------------------------------------------------------------------------------------

/// a remote url
fn is_url(path: &str) -> bool {
    path.starts_with("http://") || path.starts_with("https://") || path.starts_with("//")
}

/// the windows drive of a path (`C:` for `C:\\dir` and `C:/dir`)
fn windows_drive(path: &str) -> Option<&str> {
    let bytes = path.as_bytes();

    (bytes.len() >= 2 && bytes[0].is_ascii_alphabetic() && bytes[1] == b':').then(|| &path[..2])
}

/// load a file or a url. `response_type` is a `ResponseType`
fn load_val(url: &Val, current_directory: &str, response_type: i64) -> PhpResult<Val> {
    let absolute = match url {
        Val::Str(url) => resolve_path(url, current_directory, None).absolute,
        Val::Object(_) => url.get("absolute").as_str().unwrap_or("").to_string(),
        _ => return Err(PhpException::new("the url must be a string".into(), 0, ce::type_error())),
    };

    let bytes = if is_url(&absolute) {
        let url = if absolute.starts_with("//") { format!("https:{absolute}") } else { absolute.clone() };
        let get = ext_php_rs::types::ZendCallable::try_from_name("file_get_contents").map_err(|e| error(e.to_string()))?;
        let content = get.try_call(vec![&url])?;

        match content.zend_str() {
            Some(s) => s.as_bytes().to_vec(),
            None => return Err(error(format!("could not load '{url}'"))),
        }
    } else {
        // the resolved path has no windows drive: the path as given is read when it is a file of another drive
        let given = match url {
            Val::Str(url) => std::path::Path::new(&**url).to_path_buf(),
            _ => std::path::PathBuf::from(url.get("absolute").as_str().unwrap_or("")),
        };
        // a relative path is relative to the working directory of PHP (ZTS: not the one of the process)
        let cwd = php_cwd();
        let from_cwd = |path: std::path::PathBuf| if path.is_relative() { std::path::Path::new(&cwd).join(path) } else { path };
        // windows: the drive of the url, of the directory of the url or of the working directory, in this order. a
        // path from the root without a drive (/Users/...) is relative on windows: it is not on the drive of the cwd
        let drive = [given.to_str().unwrap_or(""), current_directory, &cwd].into_iter().find_map(windows_drive);
        let resolved = match drive {
            Some(drive) if absolute.starts_with('/') && !absolute.starts_with("//") => format!("{drive}{absolute}"),
            _ => absolute.clone(),
        };
        let resolved = from_cwd(std::path::PathBuf::from(resolved));
        let path = if resolved.is_file() { resolved } else { from_cwd(given) };

        match std::fs::metadata(&path) {
            Ok(stats) if stats.is_file() => std::fs::read(&path).map_err(|e| error(format!("{e}: '{absolute}'")))?,
            _ => return Err(error(format!("File not found: '{absolute}'"))),
        }
    };

    // ResponseType::JSON
    if response_type == 3 {
        let value: serde_json::Value = serde_json::from_slice(&bytes).map_err(|e| error(format!("{e}: '{absolute}'")))?;
        return Ok(Val::from_plain(&rust_css_parser::plain::Plain::from_json(&value)));
    }

    Ok(match String::from_utf8(bytes) {
        Ok(text) => Val::Str(Rc::from(text.as_str())),
        Err(e) => Val::Bytes(Rc::from(e.into_bytes().as_slice())),
    })
}

/// Load a file or a url: the default loader of `parse()` and `transform()`
///
/// @param string|array $url the url or the path, or `['absolute' => ..., 'relative' => ...]`
/// @param string $currentDirectory the directory of the url
/// @param bool|int $responseType a `ResponseType`: `ResponseType::JSON` decodes the json, the content otherwise
#[php_function]
#[php(name = "TBela\\CSS\\load")]
pub fn load(url: &Zval, current_directory: Option<String>, response_type: Option<&Zval>) -> PhpResult<Zval> {
    let response_type = response_type.and_then(|r| r.long()).unwrap_or(0);

    to_zval(&load_val(&to_val(url)?, current_directory.as_deref().unwrap_or(&php_cwd()), response_type)?)
}

// ---- module ---------------------------------------------------------------------------------------------------------

/// the enum classes
extern "C" fn startup(_type: i32, _module_number: i32) -> i32 {
    for (name, constants) in enums::ENUMS {
        let mut builder = ClassBuilder::new(format!("TBela\\CSS\\{name}")).flags(ClassFlags::Final);

        for (key, value) in constants.iter() {
            builder = match builder.constant(*key, *value, &[], ConstantFlags::Public) {
                Ok(builder) => builder,
                Err(_) => return 1,
            };
        }

        if builder.registration(|_, _| {}).register().is_err() {
            return 1;
        }
    }

    0
}

/// the PHP values are released at the end of the request
extern "C" fn request_shutdown(_type: i32, _module_number: i32) -> i32 {
    runtime::reset();
    0
}

extern "C" fn module_info(_module: *mut ModuleEntry) {
    info_table_start!();
    info_table_row!("css_parser", "enabled");
    info_table_row!("version", VERSION);
    info_table_row!("rust-css-parser", rust_css_parser::VERSION);
    info_table_end!();
}

#[php_module]
pub fn get_module(module: ModuleBuilder) -> ModuleBuilder {
    module
        .name("css_parser")
        .version(VERSION)
        .startup_function(startup)
        .request_shutdown_function(request_shutdown)
        .info_function(module_info)
        .constant(wrap_constant!(VERSION))
        .class::<CssException>()
        .class::<PhpArena>()
        .class::<PhpNode>()
        .class::<Walker>()
        .class::<ParseResult>()
        .class::<RenderResult>()
        .class::<TransformResult>()
        .class::<SourceMap>()
        .class::<PropertyList>()
        .function(wrap_function!(parse))
        .function(wrap_function!(transform))
        .function(wrap_function!(parse_sync))
        .function(wrap_function!(transform_sync))
        .function(wrap_function!(render))
        .function(wrap_function!(render_value))
        .function(wrap_function!(parse_string))
        .function(wrap_function!(parse_declarations))
        .function(wrap_function!(minify))
        .function(wrap_function!(convert_color))
        .function(wrap_function!(ok_lab_distance))
        .function(wrap_function!(is_ok_lab_close))
        .function(wrap_function!(hdr1_color_distance))
        .function(wrap_function!(is_hdr1_color_close))
        .function(wrap_function!(parse_syntax))
        .function(wrap_function!(dirname))
        .function(wrap_function!(resolve))
        .function(wrap_function!(load))
}
