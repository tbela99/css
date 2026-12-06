---
title: Usage
---

# Usage

## Main functions

The extension provides `parse()` and `transform()`, which load files, `@import` rules and css modules, and `render()`.

| Function      | Parses CSS | Loads files | CSS Output |
|---------------|------------|-------------|------------|
| `parse()`     | ✅          | ✅           | ❌          |
| `transform()` | ✅          | ✅           | ✅          |
| `render()`    | ❌          | ❌           | ✅          |

> **Note:** `parse()` only produces the AST and does not generate CSS output.

`transform()` parses the CSS **and** generates the transformed CSS text: use it when you want the rendered CSS
directly, without a separate rendering step.

The functions are run synchronously in PHP: `parse()` and `transform()` return their result, the files are loaded
while the css is parsed.

```php
use function TBela\CSS\{parse, render};

$css = '.a { color: red } .b { margin: 0 0 }';

$result = parse($css); // or parse(['input' => $css])
echo $result->ast, PHP_EOL; // the id of the stylesheet node in $result->arena
echo json_encode($result->arena->toObject($result->ast)), PHP_EOL; // the ast as json
print_r($result->stats);

$rendered = render($result->arena, $result->ast);
echo $rendered->code, PHP_EOL; // .a{color:red}.b{margin:0}
```

The ast nodes are allocated in an arena (`$result->arena`) and referenced by their node id. See
[Ast Manipulation](./ast.md).

or

```php
use function TBela\CSS\transform;

$result = transform('.a { color: red } .b { margin: 0 0 }'); // or transform(['input' => $css])

echo $result->ast, PHP_EOL; // the id of the stylesheet node in $result->arena
echo $result->code, PHP_EOL; // .a{color:red}.b{margin:0}
print_r($result->stats);
```

The results (`ParseResult`, `RenderResult`, `TransformResult`) are read-only objects: their properties are read like
the properties of the JavaScript results (`$result->code`, `$result->errors`, `$result->stats`, ...). `toArray()`
returns them as an array, and `json_encode()` serializes them.

## Parsing

Parsing converts input CSS into an **AST (Abstract Syntax Tree)**:

- `parse()` – parse CSS and return an AST.
- `transform()` – parse and generate CSS.

The parser options are described by
[`ParserOptions`](https://tbela99.github.io/css-parser/docs/interfaces/node.ParserOptions.html).

### Usage

```php // skip
parse($css, $parserOptions = []);
parse(['input' => $css] + $parserOptions);
parse(['file' => $pathOrUrl] + $parserOptions);
```

### Parsing files

`parse()` and `transform()` parse files and urls, given with the `file` option. The urls are loaded with
`file_get_contents()`.

```php // skip
use function TBela\CSS\transform;

$result = transform(['file' => 'https://docs.deno.com/styles.css']);
echo $result->code;

$result = transform(['file' => __DIR__ . '/styles.css', 'beautify' => true]);
echo $result->code;
```

The `@import` rules are inlined with `['resolveImport' => true]`.

The files are loaded by `TBela\CSS\load()`. Give your own loader with the `load` option:
`fn (string|array $url, string $currentDirectory, int|bool $responseType): string`. It is called with the file, the
`@import` rules and the css modules (`composes ... from`) to load: `$url` is the path of the file, or the resolved
path of an imported file (`['absolute' => ..., 'relative' => ...]`).

```php
use function TBela\CSS\transform;

$files = [
    'main.css' => '@import "colors.css"; .a { color: var(--primary) }',
    'colors.css' => ':root { --primary: #ff0000 }',
];

$result = transform([
    'file' => 'main.css',
    'resolveImport' => true,
    'load' => fn (string|array $url, string $currentDirectory, int|bool $responseType) => $files[basename(is_array($url) ? $url['absolute'] : $url)],
]);

echo $result->code; // :root{--primary:red}.a{color:var(--primary)}
```

> **Note:** the `@import` rules of a file are resolved from the current directory: a file outside of the current
> directory (`../../styles/main.css`) is loaded, but its `@import` rules are not resolved. Change the current
> directory to the directory of the file (`chdir()`) or give a custom loader.

## Rendering the AST

The render options are described by
[`RenderOptions`](https://tbela99.github.io/css-parser/docs/interfaces/node.RenderOptions.html).

### Usage

```php // skip
render($arena, $node, $renderOptions = []);
```

### Example

```php
use function TBela\CSS\{parse, render};

$css = <<<'CSS'
@media screen and (min-width: 40em) {
    .featurette-heading {
        font-size: 50px;
    }
    .a {
        color: red;
        width: 3px;
    }
}
CSS;

$result = parse($css);
$arena = $result->arena;

// @media -> .a -> width
$declaration = $arena->getChildAt($arena->getChildAt($arena->getChildAt($result->ast, 0), 1), 1);

// print the declaration without its parents
echo render($arena, $declaration, ['withParents' => false])->code, PHP_EOL;
// width:3px

// print the declaration with its parents
echo render($arena, $declaration, ['withParents' => true])->code, PHP_EOL;
// @media screen and (width>=40em){.a{width:3px}}
```

### Writing to a file

```php // skip
use function TBela\CSS\transform;

file_put_contents('styles.min.css', transform(['file' => 'styles.css'])->code);
```

### Pretty printing

By default, the CSS output is minified. Pass `['beautify' => true]` to pretty print it.

```php
use function TBela\CSS\transform;

$result = transform('.a { color: red; width: 3px }', ['beautify' => true]);
// or render($arena, $ast, ['beautify' => true])

echo $result->code;
```

Output:

```css
.a {
 color: red;
 width: 3px
}
```

### Preserving license comments

By default, all the comments are removed from the output. They are preserved with `['removeComments' => false]`.
To preserve only the license comments, pass `['preserveLicense' => true]` instead.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
/*!
 * Bootstrap  v5.3.3 (https://getbootstrap.com/)
 * Copyright 2011-2024 The Bootstrap Authors
 * Licensed under MIT (https://github.com/twbs/bootstrap/blob/main/LICENSE)
 */
/* a comment */
[data-bs-theme=dark] {
 color-scheme: dark;
}
CSS;

echo transform($css, ['preserveLicense' => true])->code;
```

Output:

```css
/*!
 * Bootstrap  v5.3.3 (https://getbootstrap.com/)
 * Copyright 2011-2024 The Bootstrap Authors
 * Licensed under MIT (https://github.com/twbs/bootstrap/blob/main/LICENSE)
 */[data-bs-theme=dark]{color-scheme:dark}
```

### Converting colors

The colors are converted with the `convertColor` option. By default, they are converted to the shortest of their
representations. Pass the color type (a `TBela\CSS\ColorType` constant) to convert them to another format:

- `ColorType::HEX`
- `ColorType::RGB` or `ColorType::RGBA`
- `ColorType::HSL` or `ColorType::HSLA`
- `ColorType::HWB`
- `ColorType::CMYK` or `ColorType::DEVICE_CMYK`
- `ColorType::SRGB`
- `ColorType::SRGB_LINEAR`
- `ColorType::DISPLAY_P3`
- `ColorType::DISPLAY_P3_LINEAR`
- `ColorType::PROPHOTO_RGB`
- `ColorType::A98_RGB`
- `ColorType::REC2020`
- `ColorType::XYZ` or `ColorType::XYZ_D65`
- `ColorType::XYZ_D50`
- `ColorType::LAB`
- `ColorType::LCH`
- `ColorType::OKLAB`
- `ColorType::OKLCH`

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.color-map {
    color: lab(from #123456 calc(l + 10) a b);
    background-color: lab(from hsl(180 100% 50%) calc(l - 10) a b);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::RGB,
    'computeCalcExpression' => true,
]);

echo $result->code;
```

Output:

```css
.color-map {
 color: rgb(45 74 111);
 background-color: rgb(0 226 226)
}
```

## Transform

`transform()` parses and renders CSS. It accepts the parser options and the render options, see
[`TransformOptions`](https://tbela99.github.io/css-parser/docs/interfaces/node.TransformOptions.html).

```php // skip
use function TBela\CSS\transform;

['code' => $code, 'map' => $map, 'errors' => $errors, 'stats' => $stats] = transform($css, [
    'minify' => true,
    'resolveImport' => true,
    'cwd' => 'files/css',
])->toArray();
```

### Expand CSS nesting rules

Convert the css nesting rules to the legacy syntax.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
table.colortable {
    & td {
        text-align: center;

        &.c {
            text-transform: uppercase
        }

        &:first-child, &:first-child + td {
            border: 1px solid #000
        }
    }

    & th {
        text-align: center;
        background: #000;
        color: #fff
    }
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'expandNestingRules' => true,
]);

echo $result->code;
```

Output:

```css
table.colortable td {
 text-align: center
}
table.colortable td.c {
 text-transform: uppercase
}
table.colortable td:is(:first-child,:first-child+td) {
 border: 1px solid #000
}
table.colortable th {
 text-align: center;
 background: #000;
 color: #fff
}
```

### CSS if() function expansion

Convert the CSS `if()` function to the legacy syntax.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
button {
	background: linear-gradient(
		if(media(min-width: 768px): to right; else: to bottom),
		if(style(--dark-mode): #333; else: #fff),
		if(style(--dark-mode): #000; else: #ccc)
	);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'expandIfSyntax' => true,
]);

echo $result->code;
```

Output:

```css
button {
 background: linear-gradient(#fff,#ccc);
 @media (min-width:768px) {
  background: linear-gradient(90deg,#fff,#ccc);
  @container style(--dark-mode) {
   background: linear-gradient(90deg,#333,#000)
  }
 }
 @container style(--dark-mode) {
  background: linear-gradient(#333,#000)
 }
}
```

## Difference between parse() and parse()

`parse()` and `transform()` have the restrictions of the synchronous API of the JavaScript library: they do
not load anything.

### Parsing features

| Feature                 | parse() | transform() | transform() | parse() |
|-------------------------|---------|-------------|-----------------|-------------|
| Parse from file         | ✅       | ✅           | ❌               | ❌           |
| Flatten @import at-rule | ✅       | ✅           | ❌               | ❌           |
| Load css files          | ✅       | ✅           | ❌               | ❌           |

### CSS Module features

| Feature                                                              | parse() | transform() | transform() | parse() |
|----------------------------------------------------------------------|---------|-------------|-----------------|-------------|
| Algorithms supported by `pattern`: <br> sha1, sha256, sha384, sha512 | ✅       | ✅           | ❌               | ❌           |
| CSS `composes` from file                                             | ✅       | ✅           | ❌               | ❌           |
| import CSS variables from file                                       | ✅       | ✅           | ❌               | ❌           |

## Minification performance vs execution speed

The parser is designed for maximum minification, but the optimal configuration depends on what matters most for your
workload:

- minification: the parser performs additional work to produce the smallest output.
- execution speed: the parser performs the least work to produce the output as fast as possible.

`fastMode` improves the execution speed by disabling the expensive minification features and keeping the inexpensive
ones.

```php
use function TBela\CSS\transform;

$css = '.a { color: red } .b { color: red; width: calc(1px + 2px) }';

// the ast is not minified, the rules are not merged
$result = transform($css, ['fastMode' => true]);

echo $result->code, PHP_EOL;
print_r($result->stats);
```

Output:

```text
.a{color:red}.b{color:red;width:calc(1px + 2px)}
Array
(
    [bytesOut] => 48
    [src] =>
    [bytesIn] => 59
    [nodesCount] => 5
    [tokensCount] => 34
    [importedBytesIn] => 0
    [tokenize] => 0ms
    [parse] => 0.72ms
    [minify] => 0.00ms
    [total] => 0.79ms
    [imports] => Array
        (
        )

    [render] => 0.02ms
)
```

`'fastMode' => true` sets `'minifyAST' => false` and `'mergeRules' => MergeRulesEnum::None`: the ast is not
minified, the rules are not merged, the values are minified when they are rendered. The inexpensive minifications of
the parser are applied (the an+b expressions, the keyframes selectors, the media query ranges). An option given
explicitly takes precedence: `['fastMode' => true, 'minify' => true]` minifies the ast without merging the rules,
`['fastMode' => true, 'minify' => false]` does not apply the minifications of the parser.

The measures of both settings, and a comparison with other minifiers, are on the
[Performance](https://tbela99.github.io/css-parser/docs/documents/Guide.Performance.html) page of the JavaScript
library.
