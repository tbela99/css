---
title: Usage
---

# Usage

## Main functions

The extension provides `parse()` and `transform()`, which load files, `@import` rules and css modules, `bundle()`, which
merges files into one stylesheet, and `render()`.
`parseSync()` and `transformSync()` are aliases of `parse()` and `transform()`.

| Function      | Parses CSS | Loads files | CSS Output |
|---------------|------------|-------------|------------|
| `parse()`     | ✅          | ✅           | ❌          |
| `transform()` | ✅          | ✅           | ✅          |
| `bundle()`    | ✅          | ✅           | ✅          |
| `render()`    | ❌          | ❌           | ✅          |

> **Note:** `parse()` only produces the AST and does not generate CSS output.

`transform()` parses the CSS **and** generates the transformed CSS text: use it when you want the rendered CSS
directly, without a separate rendering step.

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

// several inputs are merged into one stylesheet
parse(['input' => [$css, $css2]] + $parserOptions);
parse(['file' => [$pathOrUrl, $pathOrUrl2]] + $parserOptions);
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

// the content of the files, read by the loader instead of the disk
$contents = [
    'main.css' => '@import "colors.css"; .a { color: var(--primary) }',
    'colors.css' => ':root { --primary: #ff0000 }',
    'theme.css' => '.b { margin: 0 0 }',
];

$result = transform([
    // a file, or a list of files: they are merged into one stylesheet
    'file' => ['main.css', 'theme.css'],
    'resolveImport' => true,
    // called for main.css, theme.css, and colors.css (the @import rule)
    'load' => fn (string|array $url, string $currentDirectory, int|bool $responseType): string => $contents[basename(is_array($url) ? $url['absolute'] : $url)],
]);

echo $result->code; // :root{--primary:red}.a{color:var(--primary)}.b{margin:0}
```

> **Note:** the `@import` rules of a file are resolved from the current directory: a file outside of the current
> directory (`../../styles/main.css`) is loaded, but its `@import` rules are not resolved. Change the current
> directory to the directory of the file (`chdir()`) or give a custom loader.

A file that imports a file that is being imported (`a.css` imports `b.css`, which imports `a.css`) throws a
`TBela\CSS\CircularImportException`, a `CssException`: `getFiles()` returns the files being imported.

### Merging several inputs

`input` and `file` accept lists: the inputs are parsed in order and merged into one stylesheet, which is then processed
once (features, minification, visitors). Each input keeps its own source: the urls and the imports of a file are resolved
from the file, and the errors and the source maps point to the file. `$result->stats['bytesIn']` counts every input,
`$result->stats['inputs']` holds the stats of the inputs that follow the first one.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$result = transform([
    'input' => [':root { --c: red }', '.a { color: var(--c) }'],
    'features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES,
]);

echo $result->code;
```

Output:

```css
.a{color:red}
```

An `@import` is only valid in the first input: the `@import` rules of the other inputs are dropped with an error, unless
the imports are resolved (`'resolveImport' => true`).

### bundle()

`bundle()` merges css files into one stylesheet, in order, and resolves their `@import` rules: it is `transform()` with
`resolveImport` enabled by default. The first argument is a file, a list of files, or the options of `transform()`. A
string or a list is **files**, never css: the css is given with `input`.

```php // skip
use function TBela\CSS\bundle;

// the files are merged in order, their imports are resolved from each file
$result = bundle(['reset.css', 'theme.css', 'app.css'], ['beautify' => true]);

// css, its imports are resolved from the current directory, or from the src option
$result = bundle(['input' => ['@import "reset.css";', '.app { color: red }']]);

// the imports are kept: an @import is then only valid in the first file
$result = bundle(['a.css', 'b.css'], ['resolveImport' => false]);
```

### Appending css to a stylesheet

Both methods parse css with the options of the stylesheet of the arena and append its nodes to the stylesheet. The arena
keeps the options of the last `parse()` or `transform()` that created or used it; they cannot be changed. The appended
css is processed on its own: it is not minified with the nodes of the stylesheet, and the css variables of the stylesheet
are not inlined in it.

#### `appendText($css)`

Parse a CSS string and append its stylesheet nodes:

```php
use function TBela\CSS\{parse, render};

$result = parse('.a { color: red }');

// the result has the errors and the stats of the css
$appended = $result->arena->appendText('.b { color: blue }');

echo render($result->arena, $result->ast)->code, PHP_EOL;
echo count($appended->errors), ' error(s)';
```

Output:

```text
.a{color:red}.b{color:blue}
0 error(s)
```

#### `appendFile($file)`

Load a file or URL and append its stylesheet nodes. URLs and `@import` rules are resolved relative to the file:

```php
use function TBela\CSS\{parse, render};

$result = parse('.a { color: red }');
$file = tempnam(sys_get_temp_dir(), 'css-');

if ($file === false) {
    throw new RuntimeException('Could not create a temporary CSS file');
}

try {
    file_put_contents($file, '.b { color: blue }');
    $appended = $result->arena->appendFile($file);

    echo render($result->arena, $result->ast)->code, PHP_EOL;
    echo count($appended->errors), ' error(s)';
} finally {
    unlink($file);
}
```

Output:

```text
.a{color:red}.b{color:blue}
0 error(s)
```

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
representations. `'convertColor' => false` keeps them as they are written. Pass the color type (a
`TBela\CSS\ColorType` constant) to convert them to another format:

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
- `ColorType::REC2100_PQ` (HDR)
- `ColorType::REC2100_HLG` (HDR)
- `ColorType::REC2100_LINEAR` (HDR)
- `ColorType::JZAZBZ` (HDR)
- `ColorType::JZCZHZ` (HDR)
- `ColorType::ICTCP` (HDR)

The HDR colors (`color(rec2100-pq …)`, `color(rec2100-hlg …)`, `color(rec2100-linear …)`, `jzazbz()`, `jzczhz()`,
`ictcp()`) are converted to `ColorType::XYZ_D65` and to the HDR color spaces only: the other color spaces would clamp
their values, so they are kept as they are. `Features::LOWER_HDR_COLORS` renders a converted copy of their
declarations instead, for the browsers that do not support them. See [Colors](./colors.md#hdr-colors).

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

The colors converted to an HDR color space:

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.hdr {
    color: #336699;
    background: jzazbz(.2 .01 -.02);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::REC2100_PQ,
]);

echo $result->code;
```

Output:

```css
.hdr {
 color: color(rec2100-pq .33745906 .38003634 .45839025);
 background: color(rec2100-pq .55560037 .5452018 .57185759)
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

### Features

The optional features are flags of the `features` option, a bitfield of `TBela\CSS\Features`. Start from
`Features::DEFAULT`, add a flag with `|` and remove one with `& ~`:

```php // skip
use TBela\CSS\Features;
use function TBela\CSS\transform;

// expand the nesting rules, keep the empty rules
$result = transform($css, [
    'features' => (Features::DEFAULT | Features::EXPAND_NESTING_RULES) & ~Features::REMOVE_EMPTY_RULES,
]);
```

| Flag                            | Default | Effect                                                         |
|---------------------------------|---------|----------------------------------------------------------------|
| `EXPAND_NESTING_RULES`          | no      | turn the nested rules into flat rules                          |
| `EXPAND_IF_SYNTAX`              | no      | expand the `if()` function                                     |
| `MIXINS`                        | no      | evaluate `@mixin`, `@apply` and `@function`                    |
| `KEEP_MIXINS`                   | no      | keep the evaluated mixins in the output                        |
| `REMOVE_PREFIXES`               | no      | remove the vendor prefixes                                     |
| `LOWER_HDR_COLORS`              | no      | render a fallback before the declarations that use hdr colors |
| `INLINE_CSS_VARIABLES`          | no      | replace the custom properties with their value                 |
| `INLINE_CUSTOM_MEDIA`           | no      | replace the `@custom-media` queries with their definition     |
| `COMPUTE_CALC_EXPRESSION`       | yes     | evaluate the math functions                                    |
| `COMPUTE_SHORTHAND`             | yes     | merge the longhand properties into shorthands                  |
| `COMPUTE_TRANSFORM`             | yes     | minify the `transform` functions                               |
| `OPTIMIZE_SELECTORS`            | yes     | reduce the selectors                                           |
| `MINIFY_AST`                    | yes     | minify the ast                                                 |
| `REMOVE_EMPTY_RULES`            | yes     | remove the empty rules and at-rules                            |
| `REMOVE_CHARSET`                | yes     | remove `@charset`                                              |
| `REMOVE_DUPLICATE_DECLARATIONS` | yes     | remove the duplicated declarations                             |

`Features::NONE` disables them all and `Features::ALL` enables them all except `LOWER_HDR_COLORS` and `KEEP_MIXINS`. The
former names `Features::IF_SYNTAX` (`EXPAND_IF_SYNTAX`), `Features::HDR_COLORS` (`LOWER_HDR_COLORS`) and
`Features::REMOVE_EMPTY` (`REMOVE_EMPTY_RULES`) are deprecated, they have the same values.

The boolean options of the previous versions (`expandNestingRules`, `removePrefix`, `removeEmpty`, ...) still work,
but they are deprecated: each one adds a warning to the errors.

`preserveDeclarations` lists the properties whose duplicate declarations are kept while
`Features::REMOVE_DUPLICATE_DECLARATIONS` removes the other duplicates: a property name or a list of property names.
The string and array forms of `removeDuplicateDeclarations` do the same and still work.

### Expand CSS nesting rules

Convert the css nesting rules to the legacy syntax.

```php
use TBela\CSS\Features;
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
    'features' => Features::DEFAULT | Features::EXPAND_NESTING_RULES,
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
table.colortable td:first-child,table.colortable td:first-child+td {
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
use TBela\CSS\Features;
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
    'features' => Features::DEFAULT | Features::EXPAND_IF_SYNTAX,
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
    [parse] => 0.921041
    [minify] => 0.001
    [total] => 0.998709
    [imports] => Array
        (
        )

    [render] => 0.031459
)
```

`'fastMode' => true` removes `Features::MINIFY_AST` from `features` and sets `'mergeRules' => MergeRulesEnum::None`: the ast is not
minified, the rules are not merged, the values are minified when they are rendered. The inexpensive minifications of
the parser are applied (the an+b expressions, the keyframes selectors, the media query ranges). An option given
explicitly takes precedence: `['fastMode' => true, 'minify' => true]` minifies the ast without merging the rules,
`['fastMode' => true, 'minify' => false]` does not apply the minifications of the parser.

The measures of both settings, and a comparison with other minifiers, are on the
[Performance](https://tbela99.github.io/css-parser/docs/documents/Guide.Performance.html) page of the JavaScript
library.
