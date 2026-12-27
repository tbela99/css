---
title: WebAssembly
---

# WebAssembly

The parser is also built as a WebAssembly module:
[@tbela99/rust-css-parser-wasm](https://www.npmjs.com/package/@tbela99/rust-css-parser-wasm). It is built from the same
Rust crate as the extension, [rust-css-parser](https://crates.io/crates/rust-css-parser), at the same version: it takes
the same options and produces the same output. A stylesheet can be processed in the browser with the module and on the
server with the extension, with the same result.

| Package | Runs in |
|---------|---------|
| `css_parser` (this extension) | PHP |
| [@tbela99/rust-css-parser-wasm](https://www.npmjs.com/package/@tbela99/rust-css-parser-wasm) | WebAssembly: Node.js, Deno, Bun and the browsers |
| [@tbela99/rust-css-parser-napi](https://www.npmjs.com/package/@tbela99/rust-css-parser-napi) | Node.js, native addon (N-API) |
| [rust-css-parser](https://crates.io/crates/rust-css-parser) | Rust |

## In JavaScript

```shell
npm install @tbela99/rust-css-parser-wasm
```

```js
import { transform } from "@tbela99/rust-css-parser-wasm";       // node, deno, bun
// import { transform } from "@tbela99/rust-css-parser-wasm/web"; // browsers

const result = await transform(".card { color: #ff0000; margin: 0 0 0 0; } .empty {}", { beautify: true });

console.log(result.code);
```

The same stylesheet with the extension:

```php
use function TBela\CSS\transform;

echo transform('.card { color: #ff0000; margin: 0 0 0 0; } .empty {}', ['beautify' => true])->code;
```

Output, in both cases:

```css
.card {
 color: red;
 margin: 0
}
```

The options of the PHP functions are the options of the JavaScript functions, as arrays: `{beautify: true}` is
`['beautify' => true]`. See the [documentation of the module](https://tbela99.github.io/css-parser/docs/documents/Guide.WebAssembly_build.html)
for its API.

## In PHP

The package [tbela/css-wasm](https://packagist.org/packages/tbela/css-wasm) runs the module in PHP, without the
extension: in [wasmtime](https://wasmtime.dev), loaded through [FFI](https://www.php.net/manual/en/book.ffi.php). It
declares the API of the extension when the extension is not loaded: the same functions (`TBela\CSS\transform()`,
`parse()`, `render()`, ...), the same classes (`AstArena`, `AstArenaNode`, `Walker`, `TransformResult`, `SourceMap`,
`CssException`, `CircularImportException`, ...) and the same enums (`Features`, `EnumToken`, `ColorType`, ...). The code written for the
extension runs unchanged with the package, and the visitors, the loaders and the other callbacks are PHP functions.
The tests of the extension run with the package in its repository (`composer test`).

`PropertyList` is not part of the package: the bindings of the module do not export it.

### Requirements

- PHP 8.1 or later, with the FFI extension enabled: `ffi.enable=true` in php.ini. The default value, `preload`, only
  enables it in the CLI and in the preloaded scripts. The package throws a `RuntimeException` when FFI is disabled
- the module and the C API of wasmtime: `vendor/bin/css-wasm-install` downloads in the package the module,
  `css_parser.wasm` of [@tbela99/rust-css-parser-wasm](https://www.npmjs.com/package/@tbela99/rust-css-parser-wasm)
  (checked against the checksum of the npm registry), and wasmtime from its GitHub release (Linux, macOS and Windows,
  x86_64 and arm64), then compiles the module

```shell
composer require tbela/css-wasm
vendor/bin/css-wasm-install
```

### Usage

```php // skip
require 'vendor/autoload.php';

use TBela\CSS\{AstArena, Features};
use function TBela\CSS\transform;

$result = transform('.card { color: #ff0000; margin: 0 0 0 0; & .title { width: 1px } } .empty {}', [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::EXPAND_NESTING_RULES,
    'visitor' => [
        // a PHP callback, called by the module
        'Declaration' => function (AstArena $arena, int $id): void {
            if ($arena->getName($id) === 'width') {
                $arena->setNameString($id, 'height');
            }
        },
    ],
]);

echo $result->code;
```

Output:

```css
.card {
 color: red;
 margin: 0
}
.card .title {
 height: 1px
}
```

The rest of this documentation applies to the package: the [usage](./usage.md), the [AST](./ast.md), the
[visitors](./transform.md), the [API reference](../docs/api.html), ...
[examples](https://github.com/tbela99/css-wasm/tree/main/examples) has an example and the benchmark.

### Settings

The settings have defaults. They are given by environment variables, or by `TBela\CSS\Wasm\Runtime::configure()` before
the first call:

| Setting | Environment variable | Default |
|---------|----------------------|---------|
| `wasmtime`: the C API of wasmtime | `CSS_WASM_WASMTIME` | `lib/` of the package |
| `module`: `css_parser.wasm` | `CSS_WASM_MODULE` | `dist/css_parser.wasm`, installed by `css-wasm-install` |
| `cache`: the directory of the compiled module, `false` to disable the cache | `CSS_WASM_CACHE` (`off` to disable it) | `css-wasm-<user id>` in the temporary directory |

```php // skip
TBela\CSS\Wasm\Runtime::configure([
    'wasmtime' => '/opt/wasmtime/lib/libwasmtime.so',
    'cache' => '/var/cache/myapp/css-wasm',
]);
```

### The compiled module

wasmtime compiles the module to machine code: about 0.4 s. The compiled module is cached by default: the first
request of a version of the module compiles it and writes it in the cache directory, the next ones load it in a few
milliseconds. The name of the file changes with the version of the module and with wasmtime: an update compiles the
module again.

The compiled module is machine code, loaded by every process. The cache directory is created private to the user (mode
0700), and it is not used when another user can write it: the module is then compiled on every request, with a warning.
`css-wasm-install` compiles the module for the user who runs it: run it as the user of the web server, or let the
first request compile it.

### How it works

The module imports three functions, `env.css_now` (the clock), `env.css_host` and `env.css_host_direct` (the callbacks),
and exports its memory and a call interface. A call is encoded in an exchange buffer of the memory: `css_buffer()` returns its address,
`css_call()` runs the call and returns the length of the result, encoded in the same buffer. The values are tagged:
null, booleans, numbers (f64), strings, arrays, objects, functions, arenas, nodes, errors and buffers (the rendered CSS,
read with `css_output_take()`). `css_init()` is called once the module is loaded: when a call stops the module (a trap),
the message of the internal error is read with `css_panic_ptr()` and `css_panic_len()`.

A PHP callback is encoded as a function id. When the module calls it, `css_host()` receives the request
`[id, arena, ...arguments]` in the exchange buffer, and the package writes the result (or the error) in the same
buffer. A callback calls the module again through the context of the caller. The columns of the arenas
(`getType()`, `getParent()`, `setFlags()`, ...) are read and written in the memory of the module, like the typed arrays
of the JavaScript bindings. An arena is released when its last object is released.

The calls and the callbacks whose arguments are node ids do not use the buffer: the visitors are called by
`css_host_direct()` and the methods of the arenas (`$arena->getName($id)`) call `css_direct()` with numbers. The iterators
`$arena->walk()` and `$arena->walkValues()` read the columns, the module is not called.

The CSS is copied once each way: the request is written in the memory of the module from the PHP strings themselves,
and the result is read from it into PHP strings, the rendered code from its output buffer. A copy cannot be avoided:
the module only reads its own memory, and a PHP string cannot be a view of it.

## Benchmark

The extension and the package: the mean time of `transform()` (minification), and whether their outputs are the same.
The stylesheets are the ones of the [benchmark of the JavaScript packages](https://tbela99.github.io/css-parser/benchmark/index.html),
N-API and WebAssembly, and of the [benchmark](./performance.md) of the extension.

| File | Size (bytes) | Extension | WebAssembly | Ratio | Same output |
|------|-------------:|----------:|------------:|------:|:-----------:|
| tailwind.css | 2,380,419 | 86.20 ms | 116.91 ms | ×1.36 | yes |
| bootstrap-5.css | 205,484 | 14.01 ms | 18.65 ms | ×1.33 | yes |
| bootstrap-4.css | 200,078 | 14.43 ms | 19.53 ms | ×1.35 | yes |
| font-awesome.css | 106,394 | 5.50 ms | 6.84 ms | ×1.24 | yes |
| animate.css | 95,374 | 5.63 ms | 7.61 ms | ×1.35 | yes |
| font-awesome-all.css | 73,117 | 2.65 ms | 3.73 ms | ×1.40 | yes |
| inuit.css | 53,133 | 1.92 ms | 2.63 ms | ×1.37 | yes |
| pure.css | 28,843 | 2.10 ms | 2.86 ms | ×1.36 | yes |
| blueprint.css | 17,422 | 1.75 ms | 2.45 ms | ×1.40 | yes |
| 960.css | 9,989 | 0.50 ms | 0.70 ms | ×1.40 | yes |
| normalize.css | 6,138 | 0.28 ms | 0.39 ms | ×1.40 | yes |
| reset.css | 1,092 | 0.11 ms | 0.16 ms | ×1.44 | yes |
| **Total** | **3,177,483** | **135.08 ms** | **182.44 ms** | **×1.35** | |

| First call (load of the module) | Time |
|---------------------------------|-----:|
| the module is compiled (`CSS_WASM_CACHE=off`) | 357 ms |
| the compiled module is cached (the default) | 5.9 ms |

PHP 8.6.0, macOS arm64 (Apple silicon), css_parser 2.7.0, wasmtime 48.0.11, @tbela99/rust-css-parser-wasm 2.7.0.

The module is about 1.35 times slower than the extension, and its output is the same. The ratio is the same for a large
file (tailwind.css, 2.4 MB) as for a medium one; it is larger for the smallest files, where the cost of a call counts
more. Run it (each one runs in its own process):

```shell
php examples/benchmark.php /path/to/css_parser.so
```

### Large files

The median time of `transform()` on `larger.css.txt` (23.5 MB) and `full.css.txt` (3.2 MB), the ratios compare with the
extension. The output of the package is the output of the extension, see [Large files](./performance.md#large-files):

<!-- benchmark:large:start -->
| File | css_parser 2.7.0 | tbela/css-wasm 2.7.0 |
|------|-----:|-----:|
| larger.css.txt | 1,485 ms | 1,828 ms (×1.23) |
| larger.css.txt, `fastMode` | 511 ms | 773 ms (×1.51) |
| full.css.txt | 119 ms | 168 ms (×1.41) |
| full.css.txt, `fastMode` | 57 ms | 86 ms (×1.50) |

PHP 8.6.0, Darwin arm64, 2026-12-27T19:56:18Z. The median time of at least 5 runs and 1000 ms, after 3 warm up runs, each library in its own process (`npm run large`).
<!-- benchmark:large:end -->

## Extension or WebAssembly

| | Extension | WebAssembly in PHP |
|-|-----------|--------------------|
| Install | the extension (PIE, or a binary of the release) | `composer require tbela/css-wasm`, FFI enabled, then `vendor/bin/css-wasm-install` |
| Speed | native | about 1.35 times slower (see the [benchmark](#benchmark)); the first request of a version compiles the module |
| Features | every feature: the parsing, the validation, the minification, the syntax lowering, the source maps, the CSS modules | the same: the module is built from the same Rust crate, with the same options and the same output |
| In PHP | the functions and the classes of `TBela\CSS` | the same functions and classes |

Use the extension when it can be installed. The package is an alternative where it cannot, but FFI is available: the
code is the same.
