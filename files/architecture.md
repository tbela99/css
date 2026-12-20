---
title: Architecture
---

# Architecture

The extension works in two steps: it **parses** the CSS into a tree (the AST), then **renders** the tree back into
CSS. `transform()` runs both steps, `parse()` and `render()` run each step on its own.

```mermaid
flowchart TB
    Input(["CSS"]) --> Parse["Parse"]
    subgraph Transform["Transform the tree"]
        direction TB
        Visitors["Visitors"] --> Minify["Minify"]
        Minify --> Modules["CSS modules"]
    end
    Parse --> Transform
    Transform --> Render["Render"]
    Render --> Output(["CSS"])
    Render --> SourceMap(["Source map"])
```

## Parse

The input is a string, or a file or a url (the `file` option, see [Usage](./usage.md#parsing)). Several inputs are
merged into one tree.

The parser reads the CSS and builds a tree of rules, at-rules and declarations. It is fault-tolerant, like a browser:
it always produces a tree. What is invalid is dropped and reported in `errors`, the rest is kept.

With `resolveImport`, the stylesheets of the `@import` rules are loaded and included in the tree.

## Transform the tree

Once the tree is built, these features run, each one enabled by a flag of the `features` option:

- **Mixins** (`Features::MIXINS`): `@apply` and the custom functions are replaced by their result
- **Nesting** (`Features::EXPAND_NESTING_RULES`): the nested rules are turned into flat rules
- **Plugins** (`visitor`): your [plugins](./plugins.md) read and change the tree
- **Minification** (`minify`): the rules, the declarations and the values are made shorter (see
  [Minification](./minification.md))
- **CSS modules** (`module`): the class names are made unique (see [CSS Modules](./css-module.md))

## Render

The renderer turns the tree back into CSS, minified or readable (`beautify`), with a [source map](./sourcemap.md) if
you ask for one. With `Features::LOWER_HDR_COLORS`, a converted copy is written before each declaration that uses HDR
colors (see [HDR colors](./colors.md#hdr-colors)).

## The tree

The tree is stored in an arena (`TBela\CSS\AstArena`): a compact structure where each node is an integer. This keeps
the parser fast and the memory usage low. You can still work with the nodes as objects when it is more convenient
(`$arena->toObject($id)`, see [Ast Manipulation](./ast.md)).

## The extension

The extension is written in Rust: it is built from [rust-css-parser](https://github.com/tbela99/rust-css-parser), the
port of the JavaScript library [@tbela99/css-parser](https://github.com/tbela99/css-parser), with
[ext-php-rs](https://github.com/davidcole1340/ext-php-rs). The PHP functions call the same bindings as the
JavaScript native and WebAssembly builds: they take the same options and produce the same output.

The PHP values are converted to the values of the JavaScript API: a list is an array, the other arrays are objects,
the numbers without a fraction are `int`s. The callables (visitors, loaders, filters) are called with PHP values. An
exception thrown by a callable is thrown by the function that called it; the other errors are
`TBela\CSS\CssException`s.

A call with a node id (a visitor, `$arena->getName($id)`) passes the id as a number: no PHP value is converted. The
iterators `$arena->walk()` and `$arena->walkValues()` read the columns of the arena.

The arenas and the callables given to the extension are released at the end of the request.
