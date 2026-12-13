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

The module also runs in PHP, without the extension: in [wasmtime](https://wasmtime.dev), loaded through
[FFI](https://www.php.net/manual/en/book.ffi.php).
[examples/wasm/CssParserWasm.php](https://github.com/tbela99/css/blob/master/examples/wasm/CssParserWasm.php) is a
small class, with no dependency, that loads the module and calls its `transformSync()`.

### Requirements

- the FFI extension, enabled: `ffi.enable=true` in php.ini. The default value, `preload`, only enables it in the CLI and
  in the preloaded scripts. [examples/wasm/composer.json](https://github.com/tbela99/css/blob/master/examples/wasm/composer.json)
  requires `ext-ffi`, but Composer cannot check a php.ini setting: the class throws a `RuntimeException` when FFI is
  disabled
- the C API of wasmtime: `libwasmtime.so` (Linux), `libwasmtime.dylib` (macOS) or `wasmtime.dll` (Windows), in the
  `*-c-api` archive of a [wasmtime release](https://github.com/bytecodealliance/wasmtime/releases). The class has the
  structures of wasmtime 48
- `css_parser.wasm`, in the `dist/` folder of the npm package

```shell
npm install @tbela99/rust-css-parser-wasm
# the C API of wasmtime, macOS on Apple silicon (aarch64-linux, x86_64-linux, x86_64-windows, ... for the others)
curl -LO https://github.com/bytecodealliance/wasmtime/releases/download/v48.0.11/wasmtime-v48.0.11-aarch64-macos-c-api.tar.xz
tar -xJf wasmtime-v48.0.11-aarch64-macos-c-api.tar.xz
```

### Usage

```php // skip
require 'examples/wasm/CssParserWasm.php';

$parser = new CssParserWasm(
    'wasmtime-v48.0.11-aarch64-macos-c-api/lib/libwasmtime.dylib',
    'node_modules/@tbela99/rust-css-parser-wasm/dist/css_parser.wasm',
    // optional: the compiled module, written by the first run and loaded by the next ones
    '/var/cache/myapp/css_parser.cwasm'
);

$result = $parser->transform('.card { color: #ff0000; margin: 0 0 0 0; } .empty {}', ['beautify' => true]);

echo $result['code'];
```

Output:

```css
.card {
 color: red;
 margin: 0
}
```

`transform($css, $options)` returns an array:

| Key | Value |
|-----|-------|
| `code` | the CSS |
| `errors` | the errors of the parsing and of the rendering |
| `stats` | the statistics of the transformation |

The options are the options of [`transform()`](./usage.md), without the callbacks (visitors, `load`,
`generateScopedName`, ...): the module calls them through JavaScript. The AST is not returned.

[examples/wasm/example.php](https://github.com/tbela99/css/blob/master/examples/wasm/example.php) runs the class, and
compares its output with the one of the extension when it is installed:

```shell
php -d ffi.enable=1 examples/wasm/example.php /path/to/libwasmtime.dylib node_modules/@tbela99/rust-css-parser-wasm/dist/css_parser.wasm
```

### The compiled module

wasmtime compiles the module to machine code when it is loaded: about 0.3 to 0.5 s, on every request of a web
application. The third argument of the constructor is a cache file for the compiled module: the first run compiles
the module and writes the file, the next ones load it in less than a millisecond. A file that cannot be loaded (another
version of wasmtime, a damaged file) is replaced. The file is machine code: put it in a directory that only the
application can write.

### How it works

The module imports two functions, `env.css_now` (the clock) and `env.css_host` (the JavaScript callbacks), and exports
its memory and a call interface. A call is encoded in an exchange buffer of the memory: `css_buffer()` returns its
address, `css_call()` runs the call and returns the length of the result, encoded in the same buffer. The values are
tagged: null, booleans, numbers (f64), strings, arrays, objects, arenas, errors and buffers (the rendered CSS, read
with `css_output_take()`). The class encodes `['transformSync', $css, $options]`, decodes the result, and releases the
arena of the AST with `freeArena`.

The CSS is copied once each way: the request is written in the memory of the module from the PHP strings themselves
(the stylesheet is not concatenated into a request string first), and the result is read from it into PHP strings,
the rendered code from its output buffer. A copy cannot be avoided: the module only reads its own memory, and a PHP
string cannot be a view of it. Transforming a 9.5 MB stylesheet takes 6.5 MB of PHP memory: the rendered code.

## Benchmark

The extension and the module in PHP: the mean time of `transform()` (minification), and whether their outputs are the
same. The stylesheets are the ones of the
[benchmark of the JavaScript packages](https://tbela99.github.io/css-parser/benchmark/index.html), N-API and
WebAssembly: the fixtures of the [benchmark](./performance.md) without foundation.css and fotorama.css, which crash
esbuild and lightningcss in that benchmark.

| File | Size (bytes) | Extension | WebAssembly | Ratio | Same output |
|------|-------------:|----------:|------------:|------:|:-----------:|
| tailwind.css | 2,380,419 | 89.09 ms | 118.04 ms | ×1.32 | yes |
| bootstrap-5.css | 205,484 | 12.51 ms | 16.79 ms | ×1.34 | yes |
| bootstrap-4.css | 200,078 | 12.83 ms | 17.01 ms | ×1.33 | yes |
| font-awesome.css | 106,394 | 6.03 ms | 8.50 ms | ×1.41 | yes |
| animate.css | 95,374 | 5.75 ms | 7.48 ms | ×1.30 | yes |
| font-awesome-all.css | 73,117 | 2.56 ms | 3.69 ms | ×1.44 | yes |
| inuit.css | 53,133 | 1.76 ms | 2.30 ms | ×1.31 | yes |
| pure.css | 28,843 | 1.83 ms | 2.31 ms | ×1.26 | yes |
| blueprint.css | 17,422 | 1.21 ms | 1.73 ms | ×1.43 | yes |
| 960.css | 9,989 | 0.52 ms | 0.76 ms | ×1.45 | yes |
| normalize.css | 6,138 | 0.22 ms | 0.36 ms | ×1.64 | yes |
| reset.css | 1,092 | 0.11 ms | 0.21 ms | ×1.88 | yes |
| **Total** | **3,177,483** | **134.42 ms** | **179.16 ms** | **×1.33** | |

| Load of the module | Time |
|--------------------|-----:|
| compiled (`new CssParserWasm($library, $wasm)`) | 449 ms |
| from the cache file (`new CssParserWasm($library, $wasm, $cache)`) | 0.5 ms |

PHP 8.6.0, macOS arm64 (Apple silicon), css_parser 2.4.0, wasmtime 48.0.11, @tbela99/rust-css-parser-wasm 2.4.0.

The module is about 1.33 times slower than the extension, and its output is the same. The time of a call is the time
of the module: the copies of the CSS through the exchange buffer are a small part of it, the ratio is the same for a
large file (tailwind.css, 2.4 MB) as for a medium one. It is larger for the smallest files, where the cost of the call
counts more. Without the cache file, every request also pays the compilation of the module.

Run it:

```shell
php -d ffi.enable=1 examples/wasm/benchmark.php /path/to/libwasmtime.dylib node_modules/@tbela99/rust-css-parser-wasm/dist/css_parser.wasm
```

## Extension or WebAssembly

| | Extension | WebAssembly in PHP |
|-|-----------|--------------------|
| Install | the extension (PIE, or a binary of the release) | FFI enabled, wasmtime and the module |
| Speed | native | about 1.33 times slower (see the [benchmark](#benchmark)), and the module must be compiled or loaded from a cache file |
| API | the whole API: parse, render, transform, the AST, the visitors, the validation, ... | `transform()`, without the callbacks |

Use the extension when it can be installed. The module is an alternative where it cannot, but FFI is available.
