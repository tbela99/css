//! windows: rust-css-parser resolves the paths as posix paths, a drive (`C:`) is lost: `C:\dir\a.css` is `/dir/a.css`,
//! a file of another drive than the one of the working directory is not found. The paths given to the crate are written
//! `/c/dir/a.css`, and the paths that the crate gives to the loaders and writes in the source maps are read `C:/dir/a.css`
//! (see `src/Wasm/Path.php` of tbela/css-wasm). `resolve()` and `dirname()` keep the paths of the crate: the drive is
//! removed. On the other systems, every path is kept
//!
//! every function has a `windows` argument (`WINDOWS`, the system of the build), for the tests

use base64::Engine;
use rust_css_parser::bindings::value::Val;
use rust_css_parser::fs::resolve::resolve as resolve_path;
use std::rc::Rc;

/// the paths are converted: the build is a windows build
pub const WINDOWS: bool = cfg!(windows);

/// `C:\path`, `C:/path`: `/c/path`. The other paths, and every path on another system, are kept
pub fn to_module(path: &str, windows: bool) -> String {
    let bytes = path.as_bytes();

    if !windows || bytes.len() < 2 || !bytes[0].is_ascii_alphabetic() || bytes[1] != b':' || (bytes.len() > 2 && bytes[2] != b'/' && bytes[2] != b'\\') {
        return path.to_string();
    }

    format!("/{}/{}", char::from(bytes[0].to_ascii_lowercase()), path.get(3..).unwrap_or("").replace('\\', "/"))
}

/// `/c/path`: `C:/path`. The other paths, and every path on another system, are kept
pub fn from_module(path: &str, windows: bool) -> String {
    match drive(path) {
        Some(letter) if windows => format!("{}:/{}", letter.to_ascii_uppercase(), path.get(3..).unwrap_or("")),
        _ => path.to_string(),
    }
}

/// the drive of a path of the crate (`c` for `/c/path`), none otherwise
fn drive(path: &str) -> Option<char> {
    let bytes = path.as_bytes();

    (bytes.len() >= 2 && bytes[0] == b'/' && bytes[1].is_ascii_alphabetic() && (bytes.len() == 2 || bytes[2] == b'/')).then(|| char::from(bytes[1].to_ascii_lowercase()))
}

/// a converted path when it is a file or a directory, the path of the crate otherwise: `/x/a.css` can be a directory of
/// the root, not the drive `X:`
fn existing(path: &str, converted: String) -> String {
    if converted == path || std::path::Path::new(&converted).exists() {
        converted
    } else {
        path.to_string()
    }
}

/// a path of the crate for a loader. The crate writes the paths relative to the working directory: a file of another
/// drive is `../../c/path`, it is read `C:/path`. A path of the drive of the working directory is kept
fn from_module_cwd(path: &str, cwd: Option<&str>, windows: bool) -> String {
    let scheme = path.find(':').is_some_and(|end| end > 1 && path.as_bytes()[0].is_ascii_alphabetic() && path[1..end].bytes().all(|b| b.is_ascii_alphanumeric() || b"+.-".contains(&b)));

    let converted = match cwd {
        // an absolute path, a url (https:, data:, ...)
        Some(cwd) if windows && !path.is_empty() && !path.starts_with('/') && !scheme => {
            // the path of the crate, normalized by the crate
            let resolved = resolve_path(path, cwd, None).absolute;

            if drive(&resolved) == drive(cwd) {
                path.to_string()
            } else {
                from_module(&resolved, windows)
            }
        }
        _ => from_module(path, windows),
    };

    existing(path, converted)
}

/// the url given to a loader: a path, or `['absolute' => ..., 'relative' => ...]`
pub fn loader_url(url: Val, cwd: Option<&str>, windows: bool) -> Val {
    match url {
        Val::Str(path) => Val::str(&from_module_cwd(&path, cwd, windows)),
        Val::Object(mut entries) => {
            for (key, value) in entries.iter_mut() {
                if &**key == "absolute" {
                    if let Val::Str(path) = value {
                        *value = Val::str(&from_module_cwd(path, cwd, windows));
                    }
                }
            }

            Val::Object(entries)
        }
        url => url,
    }
}

/// the directory given to a loader
pub fn loader_directory(directory: Val, cwd: Option<&str>, windows: bool) -> Val {
    match directory {
        Val::Str(path) => Val::str(&from_module_cwd(&path, cwd, windows)),
        directory => directory,
    }
}

/// the absolute path of a url in a directory (`resolve()` of the crate): windows, the drive is kept, `C:/path` when it
/// is a file or a directory
pub fn resolve(url: &str, directory: &str, windows: bool) -> String {
    let absolute = resolve_path(&to_module(url, windows), &to_module(directory, windows), None).absolute;

    existing(&absolute, from_module(&absolute, windows))
}

/// the options of a call of the crate: the paths (`cwd`, `src`, `output`, the `src` of the inputs) are given to the crate.
/// The loaders (`load`, `loadSourceMap`) are wrapped by `wrap(callback, cwd, map)`: they read the paths of the crate.
/// The css of the inputs and the input source map are given to the crate, see `inline_source_map()`
pub fn options(options: &mut [(Rc<str>, Val)], windows: bool, wrap: impl Fn(u32, Option<String>, bool) -> Val) {
    if !windows {
        return;
    }

    let to_module = |value: &mut Val| {
        if let Val::Str(path) = value {
            *value = Val::str(&self::to_module(path, windows));
        }
    };

    for (key, value) in options.iter_mut() {
        match &**key {
            "cwd" | "src" | "output" => to_module(value),
            "inputs" => {
                if let Val::Array(inputs) = value {
                    for input in inputs {
                        if let Val::Object(entries) = input {
                            for (key, value) in entries.iter_mut() {
                                match &**key {
                                    "src" => to_module(value),
                                    "stream" => *value = input_css(std::mem::take(value), windows),
                                    _ => {}
                                }
                            }
                        }
                    }
                }
            }
            "inputSourceMap" => *value = source_map_to_module(std::mem::take(value), windows),
            _ => {}
        }
    }

    let cwd = options.iter().find(|(key, _)| &**key == "cwd").and_then(|(_, cwd)| cwd.as_str()).map(str::to_string);

    for (key, value) in options.iter_mut() {
        if let (key @ ("load" | "loadSourceMap"), Val::Fn(id, _)) = (&**key, &*value) {
            *value = wrap(*id, cwd.clone(), key == "loadSourceMap");
        }
    }
}

/// the css given to the crate: its inline source maps, see `inline_source_map()`
pub fn input_css(css: Val, windows: bool) -> Val {
    match css {
        Val::Str(code) if windows => Val::str(&inline_source_map(&code, windows, true)),
        Val::Array(items) if windows => Val::Array(items.into_iter().map(|css| input_css(css, windows)).collect()),
        css => css,
    }
}

/// a source map given to the crate (an input source map): its json, or its array. Its sources are written `/c/path`
pub fn source_map_to_module(map: Val, windows: bool) -> Val {
    match map {
        Val::Str(json) if windows && !json.ends_with(".map") && !json.starts_with("data:") => Val::str(&source_map_json(&json, windows, true)),
        map @ Val::Object(_) if windows => source_map(map, windows, true),
        map => map,
    }
}

/// the sources of a source map: of the crate, they are read `C:/path` when they are files. Given to the crate
/// (`to_module`: an input source map), they are written `/c/path`
pub fn source_map(map: Val, windows: bool, to_module: bool) -> Val {
    let Val::Object(mut entries) = map else {
        return map;
    };

    if windows {
        for (key, value) in entries.iter_mut() {
            if let ("sources", Val::Array(sources)) = (&**key, value) {
                for source in sources.iter_mut() {
                    if let Val::Str(path) = source {
                        *source = Val::str(&convert(path, windows, to_module));
                    }
                }
            }
        }
    }

    Val::Object(entries)
}

/// a source of a source map, see `source_map()`
fn convert(path: &str, windows: bool, to_module: bool) -> String {
    if to_module {
        self::to_module(path, windows)
    } else {
        existing(path, from_module(path, windows))
    }
}

/// the json of a source map, see `source_map()`: the json is kept, only the paths of the sources are replaced
pub fn source_map_json(json: &str, windows: bool, to_module: bool) -> String {
    let sources = match serde_json::from_str::<serde_json::Value>(json) {
        Ok(serde_json::Value::Object(map)) if windows => match map.get("sources") {
            Some(serde_json::Value::Array(sources)) => sources.iter().filter_map(|source| source.as_str().map(str::to_string)).collect::<Vec<_>>(),
            _ => return json.to_string(),
        },
        _ => return json.to_string(),
    };
    let mut json = json.to_string();

    for source in sources {
        let converted = convert(&source, windows, to_module);

        if converted != source {
            let encoded = serde_json::Value::String(converted).to_string();
            let original = serde_json::Value::String(source).to_string();

            // the source as the json writes it: with or without escaped slashes
            json = json.replace(&original, &encoded).replace(&original.replace('/', "\\/"), &encoded);
        }
    }

    json
}

/// the inline source maps of css (`sourceMappingURL=data:application/json;...;base64,...`), see `source_map()`: of the
/// rendered css, or of the css given to the crate (`to_module`)
pub fn inline_source_map(code: &str, windows: bool, to_module: bool) -> String {
    const PREFIX: &str = "sourceMappingURL=data:application/json";

    if !windows || !code.contains(PREFIX) {
        return code.to_string();
    }

    let engine = base64::engine::general_purpose::STANDARD;
    let mut result = String::with_capacity(code.len());
    let mut rest = code;

    while let Some(start) = rest.find(PREFIX) {
        let after = start + PREFIX.len();
        // the parameters of the url, then the data: `;charset=utf-8;base64,`
        let comma = rest[after..].find(',').map(|i| after + i);
        let header = comma.filter(|&comma| rest[..comma].ends_with(";base64"));

        let Some(comma) = header else {
            result.push_str(&rest[..after]);
            rest = &rest[after..];
            continue;
        };

        let data = comma + 1;
        let end = rest[data..].find(|c: char| !(c.is_ascii_alphanumeric() || c == '+' || c == '/' || c == '=')).map_or(rest.len(), |i| data + i);

        result.push_str(&rest[..data]);

        match engine.decode(&rest[data..end]).ok().and_then(|bytes| String::from_utf8(bytes).ok()) {
            Some(json) => result.push_str(&engine.encode(source_map_json(&json, windows, to_module))),
            None => result.push_str(&rest[data..end]),
        }

        rest = &rest[end..];
    }

    result.push_str(rest);
    result
}

#[cfg(test)]
mod tests {
    use super::*;

    #[test]
    fn the_drives_are_written_for_the_crate() {
        assert_eq!(to_module("C:\\dir\\a.css", true), "/c/dir/a.css");
        assert_eq!(to_module("D:/a/css", true), "/d/a/css");
        assert_eq!(to_module("C:", true), "/c/");
        assert_eq!(to_module("C:\\dir", false), "C:\\dir");
        assert_eq!(to_module("dir/a.css", true), "dir/a.css");
        assert_eq!(to_module("https://example.com/a.css", true), "https://example.com/a.css");
        assert_eq!(to_module("C:a.css", true), "C:a.css");
    }

    #[test]
    fn the_paths_of_the_crate_are_read_with_their_drive() {
        assert_eq!(from_module("/c/dir/a.css", true), "C:/dir/a.css");
        assert_eq!(from_module("/c", true), "C:/");
        assert_eq!(from_module("/c/dir/a.css", false), "/c/dir/a.css");
        assert_eq!(from_module("/dir/a.css", true), "/dir/a.css");
        assert_eq!(from_module("//cdn/a.css", true), "//cdn/a.css");
    }

    #[test]
    fn the_paths_that_are_not_files_are_kept() {
        // no such drive on the system of the tests: the path of the crate is kept
        assert_eq!(convert("/q/no/such/file.css", true, false), "/q/no/such/file.css");

        let directory = std::env::temp_dir();
        let converted = existing("/x/a.css", directory.to_string_lossy().into_owned());

        assert_eq!(converted, directory.to_string_lossy());
    }

    #[test]
    fn the_loaders_read_the_paths_of_another_drive() {
        // a file of the drive of the working directory is relative to it, the one of another drive is absolute
        assert_eq!(from_module_cwd("sub/a.css", Some("/d/a/css"), true), "sub/a.css");
        assert_eq!(from_module_cwd("https://example.com/a.css", Some("/d/a/css"), true), "https://example.com/a.css");
        assert_eq!(from_module_cwd("data:text/css,a", Some("/d/a/css"), true), "data:text/css,a");
        assert_eq!(from_module_cwd("sub/a.css", None, true), "sub/a.css");
    }

    #[test]
    fn the_options_are_written_for_the_crate() {
        let mut options = vec![
            (Rc::from("cwd"), Val::str("C:\\work")),
            (Rc::from("src"), Val::str("D:\\a\\b.css")),
            (Rc::from("inputs"), Val::Array(vec![Val::object(vec![("stream", Val::str(".a{}")), ("src", Val::str("E:/c.css"))])])),
            (Rc::from("load"), Val::Fn(7, Rc::from(""))),
            (Rc::from("visitor"), Val::Fn(8, Rc::from(""))),
        ];

        self::options(&mut options, true, |id, cwd, map| Val::str(&format!("{id} {} {map}", cwd.unwrap_or_default())));

        assert_eq!(options[0].1.as_str(), Some("/c/work"));
        assert_eq!(options[1].1.as_str(), Some("/d/a/b.css"));
        assert!(matches!(&options[2].1, Val::Array(inputs) if inputs[0].get("src").as_str() == Some("/e/c.css")));
        assert_eq!(options[3].1.as_str(), Some("7 /c/work false"));
        assert!(matches!(options[4].1, Val::Fn(8, _)));
    }

    #[test]
    fn the_sources_of_the_source_maps_are_converted() {
        let json = r#"{"version":3,"sources":["C:\\dir\\a.css","b.css"],"mappings":"AAAA"}"#;

        assert_eq!(source_map_json(json, true, true), r#"{"version":3,"sources":["/c/dir/a.css","b.css"],"mappings":"AAAA"}"#);
        assert_eq!(source_map_json(json, false, true), json);

        let engine = base64::engine::general_purpose::STANDARD;
        let code = format!(".a{{}}\n/*# sourceMappingURL=data:application/json;charset=utf-8;base64,{} */", engine.encode(json));
        let converted = inline_source_map(&code, true, true);
        let data = converted.split("base64,").nth(1).unwrap().trim_end_matches(" */");

        assert_eq!(String::from_utf8(engine.decode(data).unwrap()).unwrap(), source_map_json(json, true, true));
        assert_eq!(inline_source_map(".a{}", true, true), ".a{}");
    }
}
