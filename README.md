# tbela99/css

[![Playground](https://img.shields.io/badge/playground-try%20it%20now-%230a7398)](https://tbela99.github.io/css-parser/playground/) [![CI](https://github.com/tbela99/css/actions/workflows/ci.yml/badge.svg)](https://github.com/tbela99/css/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/tbela99/css)](https://packagist.org/packages/tbela99/css)
[![Documentation](https://img.shields.io/badge/documentation-guide-blue)](https://tbela99.github.io/css/docs)

A native CSS parser, validator, minifier and renderer for PHP, built in Rust and sharing a core with
[@tbela99/css-parser](https://github.com/tbela99/css-parser).

This project turns CSS source into a typed AST, validates it against W3C syntax definitions, transforms it with
visitors, minifies it, lowers modern syntax for older browsers, generates source maps, and supports CSS Modules. It
covers a large, standards-heavy surface in one implementation: modern colors, nested rules, `if()`, math expressions,
vendor prefixes, mixins, custom functions, and more.

The PHP extension produces the smallest output in the [benchmark](#benchmark) of the tested PHP libraries. It is
faster than the PHP parsers in the benchmark, though regex-based minifiers can be faster because they rewrite CSS
without building a complete typed AST.

The same parser, built from the same Rust crate, is also available as:

| Package | Platform |
|---------|----------|
| [@tbela99/rust-css-parser-wasm](https://www.npmjs.com/package/@tbela99/rust-css-parser-wasm) | WebAssembly: Node.js, Deno, Bun, the browsers and [PHP](https://tbela99.github.io/css/wasm.html#in-php) |
| [@tbela99/rust-css-parser-napi](https://www.npmjs.com/package/@tbela99/rust-css-parser-napi) | Node.js, native addon (N-API) |
| [rust-css-parser](https://crates.io/crates/rust-css-parser) | Rust |

<!-- Where the extension cannot be installed, the package [tbela/css-wasm](https://github.com/tbela99/css-wasm) runs the WebAssembly module in PHP, in
[wasmtime](https://wasmtime.dev) loaded through [FFI](https://www.php.net/manual/en/book.ffi.php): it declares the same
functions, classes and enums as the extension, so the same code runs with both. The extension is
about 1.35 times faster. See [the WebAssembly page](https://tbela99.github.io/css/wasm.html). -->

The [playground](https://tbela99.github.io/css-parser/playground/) runs the WebAssembly build in the browser: same
options, same output as the extension.

Version 2 replaces the PHP library of the 0.x versions: the API is new, see [Migrating from 0.x](#migrating-from-0x).

## Features

* **High performance** — native Rust parsing and large-file processing, with reproducible measurements in the [benchmark](#benchmark).
* **Native extension** — the parser runs as compiled Rust code.
* **All-in-one CSS parsing solution** for parsing, validation, transformation, and minification.
* **Standards-based CSS validation** powered by the W3C specification definitions
  ([@webref/css](https://github.com/w3c/webref/tree/main/packages/css)).
* **Full CSS Modules support** for modern component-based workflows.
* **Fault-tolerant parsing** that follows the CSS Syntax Module Level 3 specification and always yields a complete
  parse tree.
* **Typed tokens and AST** — parsed CSS is exposed as typed tokens and nodes for safer plugin and transform logic.
* **High-performance minification** with safe optimizations and no unsafe transforms.
* **Advanced color processing** with support for modern color spaces and functions, including `color()`, `lab()`,
  `lch()`, `oklab()`, `oklch()`, `color-mix()`, `light-dark()`, system colors, and relative colors.
* **Color conversion engine** capable of transforming colors between all supported formats.
* **HDR colors** (CSS Color HDR 1): `color(rec2100-pq …)`, `color(rec2100-hlg …)`, `color(rec2100-linear …)`,
  `jzazbz()`, `jzczhz()`, `ictcp()`, with an `xyz-d65` fallback for the browsers that do not support them, and the
  deltaE ITP color distance.
* **Automatic CSS nesting generation** from compatible selectors.
* **Nested CSS transpilation** to legacy-compatible syntax.
* **`if()` function transpilation** for broader browser compatibility.
* **Source map generation** for easier debugging and development workflows.
* **Shorthand property computation** to reduce output size and improve optimization.
* **Transform function optimization** for more compact CSS output.
* **Math function evaluation**, including `calc()`, `clamp()`, `min()`, `max()`, and related expressions.
* **CSS variable inlining** where values can be safely resolved.
* **Duplicate declaration removal** to eliminate redundant rules.
* **`@import` flattening** to produce self-contained stylesheets.
* **Vendor prefix cleanup** to modernize generated CSS.
* **Command line tool** — see [Command line](./files/cli.md).
* **Experimental**: evaluate `@mixin` and `@function`.

## Benchmark

The minification of the files of the [benchmark](benchmark) of @tbela99/css-parser, with the extension (the default
settings, and `fastMode`) and the CSS parsers and minifiers written in PHP, from the fastest to the slowest. The ratios
are the total size and the total time of every library divided by the ones of the extension. Every file, the libraries
and the method: [Performance](./files/performance.md).

<!-- benchmark:start -->
| Library | Total size | Reduction | Size ratio | Total time | Time ratio |
|---------|-----------:|----------:|-----------:|-----------:|-----------:|
| [wikimedia/minify - 2.12.0](https://github.com/wikimedia/minify) | 2,538,612 bytes | -20.1% | ×1.18 | 24.68 ms | ×0.10 |
| [tbela99/css (fast) - 2.6.0](https://github.com/tbela99/css) | 2,324,372 bytes | -26.8% | ×1.08 | 62.95 ms | ×0.25 |
| [matthiasmullie/minify - 1.3.76](https://github.com/matthiasmullie/minify) | 2,543,054 bytes | -20.0% | ×1.18 | 138.90 ms | ×0.56 |
| [tbela99/css - 2.6.0](https://github.com/tbela99/css) | 2,153,473 bytes | -32.2% | ×1.00 | 155.92 ms | ×0.63 |
| [tubalmartin/cssmin - 4.1.1](https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port) | 2,526,249 bytes | -20.5% | ×1.17 | 404.71 ms | ×1.63 |
| [cerdic/css-tidy - 2.2.1](https://github.com/Cerdic/CSSTidy) | 2,499,570 bytes | -21.3% | ×1.16 | 900.69 ms | ×3.62 |
| [wikimedia/less.php - 5.5.2](https://github.com/wikimedia/less.php) | 2,562,943 bytes | -19.3% | ×1.19 | 2617.64 ms | ×10.52 |
| [sabberworm/php-css-parser - 9.5.0](https://github.com/MyIntervals/PHP-CSS-Parser) | 2,516,244 bytes | -20.8% | ×1.17 | 2880.03 ms | ×11.58 |
| [scssphp/scssphp - 2.1.0](https://github.com/scssphp/scssphp) | 2,581,674 bytes | -18.8% | ×1.20 | 7189.97 ms | ×28.90 |
<!-- benchmark:end -->

## Installation

The extension is installed with [PIE](https://github.com/php/pie), the PHP Installer for Extensions:

```shell
pie install tbela99/css
```

PIE downloads the binary that matches your PHP version, then enables the extension (`extension=css_parser` in
php.ini). Binaries are published for every [supported version of PHP](https://www.php.net/supported-versions.php):

| OS    | Architecture   | C library      | Thread safety |
|-------|----------------|----------------|---------------|
| Linux | x86_64, arm64  | glibc          | NTS, ZTS      |
| Linux | x86_64         | musl (Alpine)  | NTS, ZTS      |
| macOS | x86_64, arm64  |                | NTS           |
| Windows | x86_64       |                | NTS, TS       |

On Windows, run PIE from the PHP of [windows.php.net](https://windows.php.net/download/): PIE picks the binary of its
compiler (the `PHP Extension Build` of `php -i`) and installs it as `ext\php_css_parser.dll`.

Check the installation:

```shell
php -r 'echo TBela\CSS\VERSION, PHP_EOL;'
```

### Building from source

The extension is built from a clone of this repository, with the [Rust toolchain](https://rustup.rs), for the PHP that
runs the build: the `php` of the `PATH` (its version, and its thread safety: NTS or ZTS). bindgen generates the
bindings of the PHP headers: it needs libclang. The sources of the extension are in [src/](src).

```shell
git clone https://github.com/tbela99/css.git
cd css/src
```

#### Linux and macOS

Requirements: the PHP headers and `php-config` (`apt install php-dev`, `apk add php85-dev`, Homebrew's `php`),
libclang (`apt install libclang-dev`, `apk add clang-dev`, the Xcode command line tools) and a C compiler.

```shell
cargo build --release
# the library: target/release/libcss_parser.so (Linux) or target/release/libcss_parser.dylib (macOS)
lib=$(ls target/release/libcss_parser.so target/release/libcss_parser.dylib 2>/dev/null | head -1)
# the directories of the php of the PATH (prefix the commands with sudo when they belong to root)
ext_dir=$(php -r 'echo ini_get("extension_dir");')
ini_dir=$(php -r 'echo PHP_CONFIG_FILE_SCAN_DIR;')
mkdir -p "$ext_dir" "$ini_dir"
cp "$lib" "$ext_dir/css_parser.so"
echo 'extension=css_parser' > "$ini_dir/90-css_parser.ini"
# check
php --ri css_parser
```

The commands run from the `src` directory. When `ini_dir` is empty (php built without a scan directory), add
`extension=css_parser` to the `php.ini` that `php --ini` shows.

On Alpine Linux (musl), build from the `src` directory: its `.cargo/config.toml` links the C runtime dynamically.

#### Windows

Requirements:

- PHP from [windows.php.net](https://windows.php.net/download/) (x64, NTS or TS), in the `PATH`. The build downloads its
  development pack (headers and `php8.lib`)
- the [Visual Studio Build Tools](https://visualstudio.microsoft.com/visual-cpp-build-tools/), with the workload
  "Desktop development with C++"
- [LLVM](https://github.com/llvm/llvm-project/releases) (libclang): `winget install LLVM.LLVM`
- the **nightly** Rust toolchain: ext-php-rs uses the `vectorcall` calling convention of PHP on Windows, a nightly
  feature of Rust

In PowerShell, from the `src` directory:

```powershell
rustup toolchain install nightly
$env:LIBCLANG_PATH = "C:\Program Files\LLVM\bin"
# the linker of the toolchain: the version of the MSVC linker must match the one of PHP
$env:CARGO_TARGET_X86_64_PC_WINDOWS_MSVC_LINKER = "rust-lld"
cargo +nightly build --release

# target\release\css_parser.dll: copied to the extension directory of PHP
$ext = Join-Path (Split-Path (Get-Command php).Source) "ext"
Copy-Item target\release\css_parser.dll (Join-Path $ext "php_css_parser.dll")
```

Then enable it in php.ini (`php --ini` shows the file): `extension=css_parser`.

## Usage

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.a {
    color: rgb(255 0 0);
    margin-top: 10px;
    margin-right: 5px;
    margin-bottom: 10px;
    margin-left: 5px;
    width: calc(round(up, 13px, 5px) + abs(-2px) + pow(2, 3) * 1px);
    height: calc(max(10px, 2em) + sqrt(16) * 1px);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::SRGB,
]);

echo $result->code;
```

Output:

```css
.a {
 color: color(srgb 1 0 0);
 margin: 10px 5px;
 width: 25px;
 height: calc(max(10px,2em) + 4px)
}
```

The margin longhands are merged into the `margin` shorthand, and the math functions are computed:
`max(10px, 2em)` is kept because its units cannot be compared until the page is rendered.

The options are the options of the JavaScript API, as arrays. The functions are in the `TBela\CSS` namespace:

| Function | |
|----------|-|
| `transform($css, $options)` | parse then render: a `TransformResult` (`code`, `errors`, `stats`, `map`, `ast`, `arena`, ...) |
| `bundle($files, $options)` | `transform()` for files: they are merged into one stylesheet, with their `@import` rules |
| `parse($css, $options)` | parse: a `ParseResult` (`ast`, `arena`, `errors`, `stats`, ...) |
| `parseSync()`, `transformSync()` | aliases of `parse()` and `transform()` |
| `render($arena, $node, $options)` | render a node: a `RenderResult` (`code`, `errors`, `stats`, `map`) |
| `renderValue()`, `parseString()`, `parseDeclarations()`, `minify()` | values and declarations |
| `convertColor()`, `okLabDistance()`, `isOkLabClose()`, `hdr1ColorDistance()`, `isHDR1ColorClose()` | colors, see [Colors](https://tbela99.github.io/css/colors.html) |
| `resolve()`, `dirname()`, `load()` | paths and the default loader |

The optional features are flags of the `features` option (`TBela\CSS\Features`): start from `Features::DEFAULT`,
add a flag with `|` and remove one with `& ~`. The boolean options of the previous versions (`expandNestingRules`,
`removePrefix`, `removeEmpty`, ...) still work but are deprecated, see [Features](https://tbela99.github.io/css/usage.html#features):

```php
use TBela\CSS\Features;

$result = transform($css, [
    'features' => (Features::DEFAULT | Features::EXPAND_NESTING_RULES | Features::REMOVE_PREFIXES) & ~Features::REMOVE_EMPTY_RULES,
]);
```

The css can be given with the options, or loaded from a file:

```php
$result = transform(['file' => __DIR__ . '/style.css', 'beautify' => true]);
$result = transform(['input' => '.a { color: red }']);
```

Several files are merged into one stylesheet with `bundle()`, their `@import` rules are resolved:

```php
use function TBela\CSS\bundle;

$result = bundle(['reset.css', 'theme.css', 'app.css']);
```

`parse()` and `transform()` load the `@import` rules and the css modules with `load()`: files, and urls with
`file_get_contents()`. Give your own loader with the `load` option:
`fn (string|array $url, string $currentDirectory, int $responseType): string`.

### The AST

The AST is an arena of nodes (`AstArena`): a node is an integer id. The arena has the methods of the JavaScript
`AstArena`, and `toObject()` returns an object view of a node, whose properties are read from and written to the
arena:

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{parse, render};

$result = parse('a { color: blue } b { margin: 0 }');
$arena = $result->arena;

foreach ($arena->children($result->ast) as $id) {
    if ($arena->getType($id) === EnumToken::RuleNodeType) {
        $arena->setSelector($id, $arena->getSelector($id) . ', .x');
    }
}

$rule = $arena->toObject($arena->getFirstChild($result->ast));
echo $rule->sel, PHP_EOL; // a, .x

echo render($arena, $result->ast)->code; // a, .x{color:blue}b, .x{margin:0}
```

Assign the properties of a node view through a variable (`$rule = $ast->chi[0]; $rule->sel = 'a';`): PHP gives a
notice for `$ast->chi[0]->sel = 'a'`, the node is still changed.

`$arena->walk($node, $filter)` and `$arena->walkValues($tokens, $filter)` are iterators. The enums are classes of
constants: `EnumToken::RuleNodeType`, `ColorType::HEX`, `WalkerOptionEnum::Ignore`, ...

### Visitors

The visitors are callables (a `Closure`, or an object with `__invoke()`), called with the arena and the node id:

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$result = transform('.a { color: red; width: 10px }', [
    'visitor' => [
        'Declaration' => [
            'color' => fn (AstArena $arena, int $node) => [
                $node,
                $arena->createDeclaration(EnumToken::DeclarationNodeType, 'height', [$arena->createToken(EnumToken::LengthTokenType, 3, 'px')], null, null),
            ],
        ],
    ],
]);

echo $result->code; // .a{color:red;height:3px;width:10px}
```

Returning `[]` removes the node. To sanitize the css written by users, remove the `@import` rules and the
declarations that load a resource, even from a nested function such as
`background: light-dark(url(light.gif), url(dark.gif))`:

```php
$resources = [EnumToken::UrlFunctionTokenType, EnumToken::UrlTokenTokenType, EnumToken::BadUrlTokenType, EnumToken::ImageFunctionTokenType, EnumToken::ImageTokenType];

$result = transform($userCss, [
    'visitor' => [
        'Declaration' => function (AstArena $arena, int $id) use ($resources): ?array {
            // walkValues() walks the arguments of the functions as well
            foreach ($arena->walkValues($id) as $token) {
                // -webkit-image-set("image.png" 1x) and src("image.png") are functions that load a string. a name with
                // an escape (-webkit-image\2dset) is removed too
                if (in_array($arena->getType($token), $resources, true)
                    || $arena->getType($token) === EnumToken::FunctionTokenType && preg_match('/^(-\w+-image-set|src)$|\\\\/i', $arena->getValue($token))) {
                    return [];
                }
            }
            return null;
        },
        // @IMPORT and @\69mport are the same rule
        'AtRule' => fn (AstArena $arena, int $id): ?array => preg_match('/^import$|\\\\/i', $arena->getName($id)) ? [] : null,
    ],
]);
```

See [sanitizing user CSS](https://tbela99.github.io/css/plugins.html#sanitizing-user-css).

A callable string (`'strtolower'`) or array (`[$object, 'method']`) is a value, not a function: use
`strtolower(...)` or `$object->method(...)`.

An exception thrown by a visitor, a loader or a filter is thrown by the function that called it. The other errors are
`TBela\CSS\CssException`s.

### Values

The PHP values are converted to the values of the JavaScript API: a list is an array, the other arrays are objects,
the numbers without a fraction are `int`s.

### IDE

The extension has no PHP code: [src/stubs/](src/stubs) describes its API for the IDEs and the static analysers
(PhpStorm, Psalm, PHPStan: add the directory to the stubs of the tool).


## Command line

[cli/css-parser](cli/css-parser) transforms files, urls, the standard input or inline css:

```shell
php cli/css-parser -m styles/main.css -o dist/main.min.css -s
cat styles.css | php cli/css-parser --remove-prefix --convert-color=oklch
```

See `php cli/css-parser --help` and the [guide](https://tbela99.github.io/css/#/cli).

## Documentation

The [documentation](https://tbela99.github.io/css) is generated from the guides of [files/](files) and from the
stubs: `php scripts/build-docs.php` writes [docs/](docs), served with `npx docsify-cli serve docs`.

## Migrating from 0.x

The 0.x versions were a PHP library (`TBela\CSS\Parser`, `TBela\CSS\Renderer`, `TBela\CSS\Element\*`). Version 2 is a
native extension with the API of [@tbela99/css-parser](https://github.com/tbela99/css-parser):

| 0.x | 2.x |
|-----|-----|
| `composer require tbela99/css` | `pie install tbela99/css` |
| `(new Parser($css))->parse()` | `parse($css)` |
| `(new Renderer(['compress' => true]))->render($ast)` | `render($arena, $ast)` or `transform($css)->code` |
| `new Renderer(['compress' => false])` | `['beautify' => true]` |
| `Element` objects | node ids of an `AstArena`, or `$arena->toObject($id)` |
| `$element->query('...')` | `$arena->walk()`, `$arena->find()`, `$arena->findAll()` |

Pin `tbela99/css:^0.3` to keep the PHP library.

## Development

| Directory | |
|-----------|-|
| [src/](src) | the extension: a Rust crate ([ext-php-rs](https://github.com/davidcole1340/ext-php-rs)) built on [rust-css-parser](https://crates.io/crates/rust-css-parser) |
| [src/stubs/](src/stubs) | the stubs of the API |
| [src/tests/](src/tests) | the tests ([src/tests/run.php](src/tests/run.php), a runner with no dependency), with the test suite of rust-css-parser ported to PHP ([src/tests/specs/](src/tests/specs)) |
| [cli/](cli) | the command line |
| [files/](files) | the guides, the sources of [docs/](docs) |
| [benchmark/](benchmark) | the minification benchmark against the PHP CSS parsers and minifiers ([results](benchmark/results/benchmark.html)) |
| [scripts/](scripts) | the enum generator, the documentation generator, the runner of the examples of the guides |

```shell
# build, then test
(cd src && cargo build --release)
# linux: libcss_parser.so, macOS: libcss_parser.dylib
lib=$(ls $PWD/src/target/release/libcss_parser.so $PWD/src/target/release/libcss_parser.dylib 2>/dev/null | head -1)
php -d extension=$lib src/tests/run.php

# only the tests whose name (Class::method) contains a string
php -d extension=$lib src/tests/run.php ColorTest

# npm test: the tests with the extension of npm run build (src/target/release), without php.ini (-n): the extension
# installed by PIE is not loaded
npm test

# the benchmark (the sizes and the timings of the libraries), then its report: benchmark/results/benchmark.html and the
# benchmark section of this file. The extension must be loaded (php.ini)
npm run benchmark

# the report of the benchmark only, from the results of the last run (benchmark/results/*.json): benchmark/results/benchmark.html
# and the benchmark section of this file
npm run report

# check the examples of the guides
php scripts/run-examples.php --extension=$lib

# regenerate the enum classes from the javascript bindings
npm run enums

# port the javascript test suite to PHP
npm run specs
```

The tests include the test suite of rust-css-parser (`test/specs/code/*.js`), ported to PHP by
[scripts/record-specs.js](scripts/record-specs.js): one test class per spec file in [src/tests/specs/](src/tests/specs),
one test method per test. The script runs the specs with the javascript bindings, and every call of `transform()`,
`parse()` and `resolve()` made by a passing test becomes the same call of the PHP API, with assertions on the code, the
errors and the source map that the javascript bindings returned. In PHP, `transformSync()` and `parseSync()` are aliases
of `transform()` and `parse()`: their calls become calls of `transform()` and `parse()`.

The tests run with [src/tests/run.php](src/tests/run.php), a small runner with no dependency, so that they run on every
supported version of PHP: the test classes (`*Test`) extend `TBela\CSS\Tests\TestCase`, which has the assertions of
PHPUnit that the tests use (`assertSame()`, `assertInstanceOf()`, ...). A warning, a notice or a deprecation fails a
test.

`npm run specs` and `npm run enums` are run from this repository: they clone rust-css-parser at the tag of the version
(`v<version>`) in `.rust-css-parser/` (ignored by git), and `npm run specs` builds its N-API bindings
([scripts/checkout.js](scripts/checkout.js)). Git, node and a Rust toolchain are required. The stylesheets that
the tests read are copied to `src/tests/specs/files/`. The calls that pass a callback (visitors, a loader) or an object
(an arena) are not ported: the other tests of `src/tests` cover them. The classes are generated: port the suite again
when the version changes.

The version of the package is the version of `package.json` and `src/Cargo.toml`. Its
`rust-css-parser = "=x.y.z"` dependency has the same major and minor version: the version of the crate, or a patch
release of the extension with the same crate (2.4.1 with rust-css-parser 2.4.0). `npm run specs` and `npm run enums`
use the version of the dependency. A push to `master` with a new
version builds the binaries of every PHP version and platform, and attaches them to the GitHub release of the version
([.github/workflows/release.yml](.github/workflows/release.yml)).

Parser behavior, validation and feature changes are maintained in
[@tbela99/css-parser](https://github.com/tbela99/css-parser). Open issues there for parser behavior, output,
minification or standards support. This repository accepts PHP-specific issues involving bindings, packaging or the
native extension.


## Changelog

Parser changes are tracked in the [TypeScript repository changelog](https://github.com/tbela99/css-parser/blob/master/CHANGELOG.md).
This repository tracks PHP binding, packaging and extension changes only.

## History of the project

The project started in December 2019 as a CSS parser written in PHP, this repository. Its 0.x versions (0.1 in July
2020, 0.3 in December 2021) parsed CSS into a tree of elements, then queried, changed, minified and rendered it.

In April 2023 the parser was rewritten in TypeScript, from the same concepts, as
[@tbela99/css-parser](https://github.com/tbela99/css-parser). It grew from there: validation against the W3C
definitions, modern colors, CSS Modules, syntax lowering, an arena-based AST.

In 2026 the TypeScript parser was ported to Rust as [rust-css-parser](https://crates.io/crates/rust-css-parser). The
same crate builds the N-API addon and the WebAssembly module. Porting it to PHP was cheap and a nice excuse to revive
this project: version 2 jumps from 0.3 to the version of the JavaScript package, with its API.

## License

[MIT](LICENSE.md)
