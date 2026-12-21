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
mod path;
mod result;
mod runtime;

use crate::arena::{PhpArena, PhpNode, Walker};
use crate::result::{ParseResult, PropertyList, RenderResult, SourceMap, TransformResult};
use crate::runtime::{call, call_val, error, scope, to_val, to_zval};
use ext_php_rs::builders::ClassBuilder;
use ext_php_rs::flags::{ClassFlags, ConstantFlags};
use ext_php_rs::prelude::*;
use ext_php_rs::types::{ZendClassObject, Zval};
use ext_php_rs::zend::{ce, ModuleEntry};
use ext_php_rs::{info_table_end, info_table_row, info_table_start};
use rust_css_parser::bindings::value::Val;
use rust_css_parser::fs::resolve::resolve as resolve_path;
use rust_css_parser::parser::parse_main::CIRCULAR_IMPORT;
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

/// a file imports a file that is being imported: `a.css` imports `b.css` that imports `a.css`
#[php_class]
#[php(name = "TBela\\CSS\\CircularImportException")]
#[php(extends(CssException))]
#[derive(Default)]
pub struct CircularImportException;

#[php_impl]
#[php(change_method_case = "camelCase")]
impl CircularImportException {
    /// the files being imported, from the stylesheet to the file imported again
    pub fn get_files(self_: &ZendClassObject<CircularImportException>) -> PhpResult<Vec<String>> {
        let message = self_.std.try_call_method("getMessage", vec![])?.string().unwrap_or_default();

        Ok(message.strip_prefix(CIRCULAR_IMPORT).unwrap_or_default().split(" -> ").filter(|file| !file.is_empty()).map(String::from).collect())
    }
}

// ---- arguments ------------------------------------------------------------------------------------------------------

/// the options: the entries of an object
type Options = Vec<(Rc<str>, Val)>;

/// the options: an object
pub(crate) fn options_val(options: Option<&Zval>) -> PhpResult<Options> {
    match options.map(to_val).transpose()? {
        None | Some(Val::Null) | Some(Val::Undefined) => Ok(Vec::new()),
        Some(Val::Object(entries)) => Ok(entries),
        Some(Val::Array(items)) if items.is_empty() => Ok(Vec::new()),
        Some(_) => Err(PhpException::new("the options must be an array".into(), 0, ce::type_error())),
    }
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

/// set an option
fn set(entries: &mut Options, key: &str, value: Val) {
    match entries.iter_mut().find(|(k, _)| &**k == key) {
        Some((_, v)) => *v = value,
        None => entries.push((Rc::from(key), value)),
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

/// the arguments of `parse()` and `transform()`
#[derive(Default)]
struct Arguments {
    /// the css, or the list of the css merged into one stylesheet
    input: Val,
    /// the file to load, or the list of the files merged into one stylesheet
    file: Option<Val>,
    options: Options,
}

/// the arguments `(input, options)` or `(['input' => ..., 'file' => ..., ...options])`
fn split_arguments(input: &Zval, options: Option<&Zval>) -> PhpResult<Arguments> {
    if !input.is_array() {
        return Ok(Arguments { input: to_val(input)?, file: None, options: options_val(options)? });
    }

    let mut arguments = Arguments { options: options_val(Some(input))?, ..Default::default() };

    if let Some(position) = arguments.options.iter().position(|(key, _)| &**key == "input") {
        arguments.input = arguments.options.remove(position).1;
    }

    if let Some(position) = arguments.options.iter().position(|(key, _)| &**key == "file") {
        arguments.file = Some(arguments.options.remove(position).1).filter(|v| !v.is_nullish());
    }

    Ok(arguments)
}

/// the css and the options of rust: the files are loaded, the inputs of a list are merged into the stylesheet of the
/// first one
fn prepare(arguments: Arguments) -> PhpResult<(Val, Options)> {
    let Arguments { input, file, mut options } = arguments;

    // set by the extension
    options.retain(|(key, _)| !matches!(&**key, "inputs" | "appendTo" | "loadSourceMap"));
    default(&mut options, "cwd", current_directory);

    // the css and their files
    let mut inputs = match file {
        Some(file) => {
            let files = if let Val::Array(files) = file { files } else { vec![file] };
            let inputs = files.into_iter().map(|file| Ok((load_file(&file, &options)?, file))).collect::<PhpResult<Vec<_>>>()?;

            if let Some((_, file)) = inputs.first() {
                default(&mut options, "src", || file.clone());
            }

            inputs
        }
        None => {
            let src = get(&options, "src").cloned().unwrap_or_else(|| Val::str(""));

            match input {
                Val::Array(items) => items.into_iter().map(|css| (css, src.clone())).collect(),
                css => vec![(css, src)],
            }
        }
    }
    .into_iter();

    let css = inputs.next().map_or_else(|| Val::str(""), |(css, _)| css);

    if inputs.len() > 0 {
        let merged = inputs.map(|(css, src)| Val::object(vec![("stream", css), ("src", src)])).collect();

        options.push((Rc::from("inputs"), Val::Array(merged)));
    }

    name_visitors(&mut options);
    Ok((css, options))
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
    runtime::callback_value(default_loader_name())
}

fn default_loader_name() -> Zval {
    let mut name = Zval::new();
    let _ = name.set_string("TBela\\CSS\\load", false);
    name
}

/// the content of a file, with the `load` option or the default loader
fn load_file(file: &Val, options: &Options) -> PhpResult<Val> {
    match get(options, "load") {
        Some(load @ Val::Fn(..)) => {
            let load = to_zval(load)?;

            to_val(&load.try_call(vec![&to_zval(file)?, &String::new(), &false])?)
        }
        _ => load_val(file, &php_cwd(), 0),
    }
}

/// the json of a source map file, null when it cannot be loaded: the error is logged, the css is rendered without it.
/// `load` is the loader
pub(crate) fn load_source_map(load: &Zval, url: &Val) -> Val {
    // ResponseType::JSON
    const JSON: i64 = 3;

    let conversion = |e: PhpException| format!("{e:?}");
    let map = [url, &Val::str("."), &Val::Num(JSON as f64)]
        .into_iter()
        .map(to_zval)
        .collect::<PhpResult<Vec<_>>>()
        .map_err(conversion)
        .and_then(|args| runtime::call_php(load, &args).map_err(|thrown| thrown.message))
        .and_then(|map| to_val(&map).map_err(conversion));

    match map {
        // a custom loader may return the text of the file
        Ok(Val::Str(map)) => Val::Str(map),
        Ok(map) if map.is_nullish() => Val::Null,
        Ok(map) => Val::str(&map.to_plain().to_json()),
        Err(message) => {
            let message = format!("css_parser: the input source map is ignored: {message}");

            if let Ok(log) = ext_php_rs::types::ZendCallable::try_from_name("error_log") {
                let _ = log.try_call(vec![&message]);
            }

            Val::Null
        }
    }
}

/// the input source map of `transform()`:
///
/// - `'inputSourceMap' => 'style.css.map'`: the file is loaded, its path is relative to the working directory
/// - `sourceMappingURL=style.css.map` in the css: the file is loaded by a callback (`loadSourceMap`)
fn with_source_map(options: &mut Options) {
    if !get(options, "sourcemap").is_some_and(Val::truthy) {
        return;
    }

    let file = match get(options, "inputSourceMap") {
        None => None,
        Some(Val::Str(map)) if map.ends_with(".map") && !map.starts_with("data:") => Some(map.clone()),
        Some(_) => return,
    };
    let load = match get(options, "load") {
        Some(load @ Val::Fn(..)) => to_zval(load).unwrap_or_else(|_| default_loader_name()),
        _ => default_loader_name(),
    };

    match file {
        Some(file) => {
            let cwd = get(options, "cwd").and_then(Val::as_str).unwrap_or("").to_string();
            let map = load_source_map(&load, &Val::str(&path::resolve(&file, &cwd, path::WINDOWS)));

            set(options, "inputSourceMap", map);
        }
        None => set(options, "loadSourceMap", runtime::source_map_loader(load)),
    }
}

/// the arena of a stylesheet appends css to it (`AstArena::appendText()`): it keeps the options of its parse.
/// `options` are the options of PHP, `parse` is the result of the parse
fn register_appender(options: Zval, parse: &Val) {
    if let Val::Arena(handle) = parse.get("arena") {
        runtime::set_appender(*handle, runtime::Appender { ast: parse.get("ast").u32(), options });
    }
}

/// the options kept by an arena, see [`register_appender`]
fn stored_options(options: &Options) -> PhpResult<Zval> {
    let mut options = options.clone();

    options.retain(|(key, _)| !matches!(&**key, "inputs" | "inputSourceMap" | "arena"));
    to_zval(&Val::Object(options))
}

/// parse css, or a file, with the options of the stylesheet of an arena, and append its nodes to the stylesheet
pub(crate) fn append(handle: u32, method: &str, input: &Zval, file: bool) -> PhpResult<Zval> {
    let Some(appender) = runtime::appender(handle) else {
        return Err(error(format!("{method}(): the arena was not created by the parser")));
    };

    scope(|| {
        let mut options = options_val(Some(&appender.options))?;
        // the deprecated options are resolved: their warnings are not reported again
        let features = call_val("resolveFeatures", vec![Val::Object(options.clone())])?;

        if let Val::Array(removed) = features.get("removed") {
            options.retain(|(key, _)| !removed.iter().any(|name| name.as_str() == Some(&**key)));
        }

        set(&mut options, "features", features.get("features").clone());

        let input = to_val(input)?;

        if file {
            set(&mut options, "src", input.clone());
        }

        let arguments = if file { Arguments { file: Some(input), options, ..Default::default() } } else { Arguments { input, options, file: None } };
        let (css, mut options) = prepare(arguments)?;

        default(&mut options, "load", default_loader);
        set(&mut options, "arena", Val::Arena(handle));
        set(&mut options, "appendTo", Val::Num(appender.ast as f64));
        ParseResult::zval(&run("parse", css, options)?)
    })
}

/// run an async call of the bindings (`parse`, `transform`) until it completes
fn run(method: &str, input: Val, mut options: Vec<(Rc<str>, Val)>) -> PhpResult<Val> {
    // windows: the paths of the crate have no drive, see path.rs
    let input = path::input_css(input, path::WINDOWS);

    path::options(&mut options, path::WINDOWS, runtime::path_loader);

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
/// @param string|array $css the css, or the options with the css (`input`) or the file to parse (`file`). the css or the
/// files of a list are merged into one stylesheet
/// @param array $options the options of the parser
#[php_function]
#[php(name = "TBela\\CSS\\parse")]
pub fn parse(css: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    scope(|| {
        let (input, mut options) = prepare(split_arguments(css, options)?)?;
        let stored = stored_options(&options)?;

        default(&mut options, "load", default_loader);

        let result = run("parse", input, options)?;
        let zval = ParseResult::zval(&result)?;

        register_appender(stored, &result);
        Ok(zval)
    })
}

/// Transform css: parse, then render. the `@import` rules and the css modules are loaded by `load()`
///
/// @param string|array $css the css, or the options with the css (`input`) or the file to transform (`file`). the css or
/// the files of a list are merged into one stylesheet
/// @param array $options the options of the parser and of the renderer
#[php_function]
#[php(name = "TBela\\CSS\\transform")]
pub fn transform(css: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    scope(|| transform_arguments(split_arguments(css, options)?))
}

fn transform_arguments(arguments: Arguments) -> PhpResult<Zval> {
    let (input, mut options) = prepare(arguments)?;

    // the fast mode sets the default value of minify
    if !get(&options, "fastMode").is_some_and(Val::truthy) {
        default(&mut options, "minify", || Val::Bool(true));
    }

    let stored = stored_options(&options)?;

    with_source_map(&mut options);
    default(&mut options, "load", default_loader);

    let result = run("transform", input, options)?;
    let zval = TransformResult::zval(&result)?;

    register_appender(stored, result.get("parse"));
    Ok(zval)
}

/// Bundle css files: the files are merged into one stylesheet and the `@import` rules are resolved (`resolveImport` is
/// true by default), then the stylesheet is transformed, see `transform()`
///
/// @param string|array $input a file, a list of files, or the options of `transform()` with the files (`file`) or the css
/// (`input`). a string is a file, never css
/// @param array $options the options of the parser and of the renderer
#[php_function]
#[php(name = "TBela\\CSS\\bundle")]
pub fn bundle(input: &Zval, options: Option<&Zval>) -> PhpResult<Zval> {
    scope(|| {
        let options = options_val(options)?;
        let mut arguments = match to_val(input)? {
            file @ Val::Str(_) => Arguments { file: Some(file), ..Default::default() },
            Val::Array(files) => Arguments { file: Some(Val::Array(files)), ..Default::default() },
            _ => split_arguments(input, None)?,
        };

        for (key, value) in options {
            match &*key {
                "input" => arguments.input = value,
                "file" => arguments.file = Some(value).filter(|v| !v.is_nullish()),
                key => set(&mut arguments.options, key, value),
            }
        }

        default(&mut arguments.options, "resolveImport", || Val::Bool(true));
        transform_arguments(arguments)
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
        path::options(&mut options, path::WINDOWS, runtime::path_loader);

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

/// Minify a node in place: `['ast' => id, 'errors' => [...]]`, the id of the minified node and the errors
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
        .class::<CircularImportException>()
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
        .function(wrap_function!(bundle))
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
