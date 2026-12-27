---
title: Getting started
---

# Getting started

`tbela99/css` is a high-performance, fault-tolerant, all-in-one CSS parsing solution for PHP. It is a native extension
(`css_parser`) built from [rust-css-parser](https://github.com/tbela99/rust-css-parser), the Rust port of
[@tbela99/css-parser](https://github.com/tbela99/css-parser): the PHP functions have the API of the JavaScript library
and produce the same output.

It implements the [CSS Syntax Module Level 3](https://www.w3.org/TR/css-syntax-3/) specification and validates CSS
using the syntax definitions of the W3C specifications from
[@webref/css](https://github.com/w3c/webref/tree/main/packages/css). Every stylesheet is fully parsed into a structured
AST, and token values are exposed as typed data, which supports robust transformations, validation and plugins
without falling back to raw strings.

It combines typed-AST parsing, W3C-based validation, visitor transformations, minification, syntax lowering (nesting,
`if()`, HDR colors, vendor prefixes, mixins and custom functions), source maps and CSS modules in one extension.
In the repository [benchmark](./performance.md), it produces the smallest output among the tested PHP libraries and
is faster than the tested PHP parsers; regex-based minifiers can remain faster because they rewrite text without
building a complete AST.

## Other platforms

The same parser, built from the same Rust crate, is also available as:

| Package | Platform |
|---------|----------|
| [@tbela99/rust-css-parser-wasm](https://www.npmjs.com/package/@tbela99/rust-css-parser-wasm) | WebAssembly: Node.js, Deno, Bun, the browsers and [PHP](./wasm.md#in-php) |
| [@tbela99/rust-css-parser-napi](https://www.npmjs.com/package/@tbela99/rust-css-parser-napi) | Node.js, native addon (N-API) |
| [rust-css-parser](https://crates.io/crates/rust-css-parser) | Rust |

They have the API of the PHP functions and produce the same output: a stylesheet can be processed in the browser with
the WebAssembly module and on the server with the extension.

Where the extension cannot be installed, the package `tbela/css-wasm` runs the same API with the WebAssembly module: see [WebAssembly](./wasm.md).

## Playground

Want to see it in action? Try the [playground](https://tbela99.github.io/css-parser/playground/): it runs the
WebAssembly build of the parser in the browser. The module is built from the same Rust crate as the extension, at the
same version: the options and the output are the same.

## Large files

The extension handles stylesheets of tens of megabytes. On `larger.css.txt` (23.5 MB) and `full.css.txt` (3.2 MB),
median time of `transform()` (Apple M2, PHP 8.6):

| Build | larger.css.txt | fastMode | full.css.txt | fastMode |
|-------|---------------:|---------:|-------------:|---------:|
| css_parser 2.7.0 | 1,485 ms | 512 ms | 119 ms | 57 ms |
| tbela/css-wasm 2.7.0 | 1,828 ms | 773 ms | 168 ms | 86 ms |

The default settings shrink `larger.css.txt` to 8.9 MB (-62.1%) and `full.css.txt` by 14.0%. `fastMode` is 2 to 3
times faster, with a smaller reduction: 0.8% on `larger.css.txt` and 11.6% on `full.css.txt`.

For large files, prefer the extension to `tbela/css-wasm`. The AST is stored outside of the PHP heap (it is not
limited by `memory_limit`), and released with the last reference to the result: `unset($result)` once the code is
written releases it at once. See [Arena memory](./arena.md) and the [large files benchmark](./benchmark.html#large)
(`npm run large`).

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
php.ini). Binaries are published for PHP 8.1 to 8.5:

| OS      | Architecture  | C library     | Thread safety |
|---------|---------------|---------------|---------------|
| Linux   | x86_64, arm64 | glibc         | NTS, ZTS      |
| Linux   | x86_64        | musl (Alpine) | NTS, ZTS      |
| macOS   | x86_64, arm64 |               | NTS           |
| Windows | x86_64        |               | NTS, TS       |

On Windows, run PIE from the PHP of [windows.php.net](https://windows.php.net/download/): PIE picks the binary of its
compiler (VS16 for PHP 8.1 to 8.3, VS17 for PHP 8.4 and 8.5) and installs it as `ext\php_css_parser.dll`.

Check the installation:

```shell
php -r 'echo TBela\CSS\VERSION, PHP_EOL;'
```

The extension can also be built from source, see the [readme](https://github.com/tbela99/css#building-from-source).

### IDE support

The extension has no PHP code: the stubs of the repository
([src/stubs](https://github.com/tbela99/css/tree/master/src/stubs)) describe its API for the IDEs and the static
analysers (PhpStorm, Psalm, PHPStan: add the directory to the stubs of the tool).

## First steps

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.ruler {
    height: 10px;
    background-color: orange
}
.hsl { color: #b3222280; }
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::SRGB,
]);

echo $result->code;
```

Output:

```css
.ruler {
 height: 10px;
 background-color: color(srgb 1 .647059 0)
}
.hsl {
 color: color(srgb .701961 .133333 .133333/50%)
}
```

The functions, the classes and the enums are in the `TBela\CSS` namespace. The options are the options of the
JavaScript library, given as arrays: `{beautify: true}` is `['beautify' => true]`, `ColorType.SRGB` is
`ColorType::SRGB`. See the [API reference](../docs/api.html).
