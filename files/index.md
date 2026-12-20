---
title: Guide
children:
    - ./getting-started.md
    - ./cli.md
    - ./usage.md
    - ./performance.md
    - ./wasm.md
    - ./architecture.md
    - ./validation.md
    - ./css-module.md
    - ./minification.md
    - ./colors.md
    - ./transform.md
    - ./plugins.md
    - ./sourcemap.md
    - ./syntax-lowering.md
    - ./mixins.md
    - ./custom-functions.md
    - ./prefix-removal.md
    - ./ast.md
    - ./arena.md
    - ./utilities.md
    - ./migration.md
---

# tbela99/css

A fast, fault-tolerant CSS parser, validator, minifier and renderer for PHP: a native extension written in Rust, the
PHP port of [@tbela99/css-parser](https://github.com/tbela99/css-parser), with the same API and the same output.

It is fast and it is the only fully featured CSS library for PHP: the only one that parses CSS into a typed AST,
validates it against the W3C syntax definitions, transforms it with visitors, minifies it (math functions, shorthands,
colors, selectors, rule merging), lowers the modern syntax for the older browsers (nesting, `if()`, HDR colors, vendor
prefixes, mixins and custom functions), and writes source maps and CSS modules. It produces the smallest output of the
[benchmark](./performance.md) and is 6 to 46 times faster than the other PHP libraries that parse CSS; the only faster
libraries are minifiers that rewrite the text with regular expressions instead of parsing it.

```php
use function TBela\CSS\transform;

echo transform('.a { color: #ff0000; width: calc(100px + 20px) }')->code;
// .a{color:red;width:120px}
```

## Contents

- [Getting started](./getting-started.md)
- [Command line](./cli.md)
- [Usage](./usage.md)
- [Performance](./performance.md)
- [WebAssembly](./wasm.md)
- [Architecture](./architecture.md)
- [Validation](./validation.md)
- [CSS Modules](./css-module.md)
- [Minification](./minification.md)
- [Colors](./colors.md)
- [Custom Transform](./transform.md)
- [Plugins](./plugins.md)
- [Sourcemap](./sourcemap.md)
- [Syntax Lowering](./syntax-lowering.md)
- [Mixins](./mixins.md)
- [Custom Functions](./custom-functions.md)
- [Prefix Removal](./prefix-removal.md)
- [Ast Manipulation](./ast.md)
- [Arena Memory](./arena.md)
- [Utility Functions](./utilities.md)
- [Migrating from 0.x](./migration.md)
- [API reference](./api.md)

## Links

- [Source code](https://github.com/tbela99/css)
- [The JavaScript library](https://github.com/tbela99/css-parser) and its
  [documentation](https://tbela99.github.io/css-parser/docs/): the options of the PHP functions are the options of
  its functions
- The same parser for JavaScript: [WebAssembly](https://www.npmjs.com/package/@tbela99/rust-css-parser-wasm)
  (Node.js, Deno, Bun and the browsers) and [N-API](https://www.npmjs.com/package/@tbela99/rust-css-parser-napi)
  (Node.js), and the [Rust crate](https://crates.io/crates/rust-css-parser)
- [Playground](https://tbela99.github.io/css-parser/playground/): the WebAssembly build, in the browser
- [Benchmark](https://tbela99.github.io/css-parser/benchmark/index.html)
