# tbela99/css

[![CI](https://github.com/tbela99/css/actions/workflows/ci.yml/badge.svg)](https://github.com/tbela99/css/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/tbela99/css)](https://packagist.org/packages/tbela99/css)
[![Documentation](https://img.shields.io/badge/documentation-guide-blue)](https://tbela99.github.io/css)

CSS parser, validator, minifier and renderer for PHP: a native extension written in Rust, the port of
[@tbela99/css-parser](https://github.com/tbela99/css-parser), with the API of its JavaScript bindings.

Version 2 replaces the PHP library of the 0.x versions: the API is new, see [Migrating from 0.x](#migrating-from-0x).

## Features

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
* **Command line tool** — see [Command line](./cli.md).
* **Experimental**: evaluate `@mixin` and `@function`.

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
| `parse($css, $options)` | parse: a `ParseResult` (`ast`, `arena`, `errors`, `stats`, ...) |
| `render($arena, $node, $options)` | render a node: a `RenderResult` (`code`, `errors`, `stats`, `map`) |
| `renderValue()`, `parseString()`, `parseDeclarations()`, `minify()` | values and declarations |
| `convertColor()`, `okLabDistance()`, `isOkLabClose()` | colors |
| `parseSyntax()`, `resolve()`, `dirname()`, `load()` | syntaxes and paths |

The css can be given with the options, or loaded from a file:

```php
$result = transform(['file' => __DIR__ . '/style.css', 'beautify' => true]);
$result = transform(['input' => '.a { color: red }']);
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

## Benchmark

The minification of the files of the [benchmark](benchmark) of @tbela99/css-parser, with the extension (the default
settings, and `fastMode`) and [sabberworm/php-css-parser](https://github.com/MyIntervention/PHP-CSS-Parser) (its compact
output), from the fastest to the slowest:

<!-- benchmark:start -->
| Library | Total size | Reduction | Total time |
|---------|-----------:|----------:|-----------:|
| [tbela99/css (fast) - 2.4.0](https://github.com/tbela99/css) | 2,616,419 bytes | -22.2% | 58.69 ms |
| [tbela99/css - 2.4.0](https://github.com/tbela99/css) | 2,276,663 bytes | -32.3% | 142.47 ms |
| [sabberworm/php-css-parser - 9.5.0](https://github.com/MyIntervention/PHP-CSS-Parser) | 2,664,390 bytes | -20.8% | 2678.64 ms |

The size of the output and the mean time of every file (original size: 3,363,366 bytes):

| File | Original | tbela99/css (fast) - 2.4.0 | tbela99/css - 2.4.0 | sabberworm/php-css-parser - 9.5.0 |
|------|---------:|---------:|---------:|---------:|
| tailwind.css | 2,380,419 | 1,888,365 (-20.7%)<br>38.03 ms | 1,624,129 (-31.8%)<br>86.14 ms | 1,928,628 (-19.0%)<br>1900.42 ms |
| bootstrap-5.css | 205,484 | 161,669 (-21.3%)<br>4.56 ms | 150,743 (-26.6%)<br>11.85 ms | 164,944 (-19.7%)<br>164.40 ms |
| bootstrap-4.css | 200,078 | 160,133 (-20.0%)<br>4.17 ms | 144,351 (-27.9%)<br>12.36 ms | 163,028 (-18.5%)<br>148.79 ms |
| foundation.css | 168,020 | 131,079 (-22.0%)<br>3.85 ms | 106,781 (-36.4%)<br>11.76 ms | 133,051 (-20.8%)<br>135.17 ms |
| font-awesome.css | 106,394 | 76,847 (-27.8%)<br>1.98 ms | 69,364 (-34.8%)<br>5.49 ms | 76,931 (-27.7%)<br>92.86 ms |
| animate.css | 95,374 | 74,075 (-22.3%)<br>2.16 ms | 64,267 (-32.6%)<br>5.55 ms | 72,528 (-24.0%)<br>95.83 ms |
| font-awesome-all.css | 73,117 | 55,882 (-23.6%)<br>1.49 ms | 55,789 (-23.7%)<br>2.49 ms | 55,949 (-23.5%)<br>57.78 ms |
| inuit.css | 53,133 | 18,150 (-65.8%)<br>0.69 ms | 17,349 (-67.3%)<br>1.66 ms | 18,401 (-65.4%)<br>29.26 ms |
| pure.css | 28,843 | 16,364 (-43.3%)<br>0.61 ms | 13,835 (-52.0%)<br>1.79 ms | 16,710 (-42.1%)<br>17.76 ms |
| fotorama.css | 17,863 | 14,772 (-17.3%)<br>0.40 ms | 12,479 (-30.1%)<br>1.40 ms | 15,095 (-15.5%)<br>12.81 ms |
| blueprint.css | 17,422 | 10,805 (-38.0%)<br>0.40 ms | 10,670 (-38.8%)<br>1.17 ms | 10,811 (-37.9%)<br>13.23 ms |
| 960.css | 9,989 | 5,772 (-42.2%)<br>0.19 ms | 4,522 (-54.7%)<br>0.50 ms | 5,772 (-42.2%)<br>6.45 ms |
| normalize.css | 6,138 | 1,733 (-71.8%)<br>0.10 ms | 1,637 (-73.3%)<br>0.21 ms | 1,769 (-71.2%)<br>2.95 ms |
| reset.css | 1,092 | 773 (-29.2%)<br>0.05 ms | 747 (-31.6%)<br>0.10 ms | 773 (-29.2%)<br>0.92 ms |

PHP 8.5.0, Darwin arm64, Sat, 05 Dec 2026 23:42:19 GMT. Each (file x library) benchmark runs for 300 ms and at least 5 iterations, after a warm up run ([benchmark/](benchmark), [HTML report](benchmark/results/benchmark.html)).
<!-- benchmark:end -->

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
| [src/tests/](src/tests) | the tests (PHPUnit), with the test suite of rust-css-parser ported to PHP ([src/tests/specs/](src/tests/specs)) |
| [cli/](cli) | the command line |
| [files/](files) | the guides, the sources of [docs/](docs) |
| [benchmark/](benchmark) | the minification benchmark against sabberworm/php-css-parser ([results](benchmark/results/benchmark.html)) |
| [scripts/](scripts) | the enum generator, the documentation generator, the runner of the examples of the guides |

```shell
# build, then test
(cd src && cargo build --release)
# linux: libcss_parser.so, macOS: libcss_parser.dylib
lib=$(ls $PWD/src/target/release/libcss_parser.so $PWD/src/target/release/libcss_parser.dylib 2>/dev/null | head -1)
composer install
php -d extension=$lib vendor/bin/phpunit

# composer test: the extension must be loaded (php.ini)
composer test

# the benchmark: benchmark/results/benchmark.html and the benchmark section of this file
composer benchmark

# check the examples of the guides
php scripts/run-examples.php --extension=$lib

# regenerate the enum classes from the javascript bindings
npm run enums

# port the javascript test suite to PHPUnit
npm run specs
```

The tests include the test suite of rust-css-parser (`test/specs/code/*.js`), ported to PHPUnit by
[scripts/record-specs.js](scripts/record-specs.js): one test class per spec file in [src/tests/specs/](src/tests/specs),
one test method per test. The script runs the specs with the javascript bindings, and every call of `transform()`,
`parse()` and `resolve()` made by a passing test becomes the same call of the PHP API, with assertions on the code, the
errors and the source map that the javascript bindings returned. PHP has no `transformSync()` and `parseSync()`: their
calls become calls of `transform()` and `parse()`.

`npm run specs` and `npm run enums` are run from this repository: they clone rust-css-parser at the tag of the version
(`v<version>`) in `.rust-css-parser/` (ignored by git), and `npm run specs` builds its N-API bindings
([scripts/checkout.js](scripts/checkout.js)). Git, node and a Rust toolchain are required. The stylesheets that
the tests read are copied to `src/tests/specs/files/`. The calls that pass a callback (visitors, a loader) or an object
(an arena) are not ported: the other tests of `src/tests` cover them. The classes are generated: port the suite again
when the version changes.

The version of the package is the version of rust-css-parser: `package.json`, `src/Cargo.toml` and its
`rust-css-parser = "=x.y.z"` dependency have the same version. A push to `master` with a new
version builds the binaries of every PHP version and platform, and attaches them to the GitHub release of the version
([.github/workflows/release.yml](.github/workflows/release.yml)).

Report the issues of the parser (the output, the validation, the minification) to
[rust-css-parser](https://github.com/tbela99/rust-css-parser/issues), the issues of the extension
[here](https://github.com/tbela99/css/issues).

## License

[MIT](LICENSE.md)
