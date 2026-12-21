---
title: Minification
---

# Minification

The minification is enabled by default. It is applied to the ast as well as to the generated CSS code. It is
disabled with `['minify' => false]`.

Options control the minification features, see
[MinifyOptions](https://tbela99.github.io/css-parser/docs/interfaces/node.MinifyOptions.html).

### Keyframes

The keyframes rules are minified.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
@keyframes slide-in {
  from {
    transform: translateX(0%);
  }

  100% {
    transform: translateX(100%);
  }
}
CSS;

$result = transform($css, [
    'beautify' => true,
]);

echo $result->code;
```

Output:

```css
@keyframes slide-in {
 0% {
  transform: translateX(0)
 }
 to {
  transform: translateX(100%)
 }
}
```

### CSS variables inlining

This feature is disabled by default. It is enabled with `['features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES]`.
The CSS variables must be defined only once, in the `html` or `:root` selectors.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
:root {
--color: green;
}
._19_u :focus {
    color:  hsl(from var(--color) calc(h * 2) s l);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => true,
    'features' => (Features::DEFAULT | Features::INLINE_CSS_VARIABLES) & ~Features::COMPUTE_CALC_EXPRESSION,
]);

echo $result->code;
```

Output:

```css
._19_u :focus {
 color: navy
}
```

### Mixins

A mixin applied without arguments is referenced by its name: `@apply --mixin()` is minified to `@apply --mixin`.
The mixins are evaluated with `['features' => Features::DEFAULT | Features::MIXINS]`, see [Mixins](./mixins.md) and [Custom Functions](./custom-functions.md).

### Math functions

This feature is enabled by default: the math functions such as `calc()` are evaluated. It is disabled with
`['features' => Features::DEFAULT & ~Features::COMPUTE_CALC_EXPRESSION]`. The math functions of a mixin body are not evaluated: they are evaluated when
the mixin is applied, see `Features::MIXINS`.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
:root {
  --size-0: 100px;
  --size-1: hypot(var(--size-0));
  --size-2: hypot(var(--size-0), var(--size-0));
  --size-3: hypot(
    calc(var(--size-0) * 1.5),
    calc(var(--size-0) * 2)
  );
}
.one {
  width: var(--size-1);
  height: var(--size-1);
}
.two {
  width: var(--size-2);
  height: var(--size-2);
}
.three {
  width: var(--size-3);
  height: var(--size-3);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES,
]);

echo $result->code;
```

Output:

```css
.one {
 width: 100px;
 height: 100px
}
.two {
 width: 141.421356px;
 height: 141.421356px
}
.three {
 width: 250px;
 height: 250px
}
```

### CSS gradient functions

The CSS gradients are minified.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.s {
      background: linear-gradient(to bottom, white, black);
  }
CSS;

$result = transform($css, [
    'beautify' => true,
]);

echo $result->code;
```

Output:

```css
.s {
 background: linear-gradient(#fff,#000)
}
```

### Color minification

See [Colors](./colors.md) for the supported colors, the HDR colors and the color distance functions.

CSS colors level 4 and 5 are fully supported: the colors are converted between all the supported formats, the
relative colors and the `color-mix()` functions are computed.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.color1 {
    --color1: color(from green srgb r g b / 0.5);
    --color2: color(from #123456 xyz calc(x + 0.75) y calc(z - 0.35));
    --color3:
color(display-p3 1 0.5 0);
--color4: color(display-p3 1 0.5 0 / .5);
--color5: color-mix(in lab, plum 60%, #123456 50%);
--color6: color-mix(in lch longer hue, hsl(200deg 50% 80%), coral);
}
CSS;

$result = transform($css, [
    'beautify' => true,
]);

echo $result->code;
```

Output:

```css
.color1 {
 --color1: #00800080;
 --color2: red;
 --color3: #ff7600;
 --color4: #ff760080;
 --color5: #816d9d;
 --color6: #88ca86
}
```

### Color conversion

The format of the colors is set with the `convertColor` option.

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.color1 {
    --color1: color(from green srgb r g b / 0.5);
    --color2: color(from #123456 xyz calc(x + 0.75) y calc(z - 0.35));
    --color3:
color(display-p3 1 0.5 0);
--color4: color(display-p3 1 0.5 0 / .5);
--color5: color-mix(in lab, plum 60%, #123456 50%);
--color6: color-mix(in lch longer hue, hsl(200deg 50% 80%), coral);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::OKLCH,
]);

echo $result->code;
```

Output:

```css
.color1 {
 --color1: oklch(.519752 .176858 142.495345/50%);
 --color2: oklch(.473386 .954378 47.183293);
 --color3: oklch(.742513 .219804 51.159703);
 --color4: oklch(.742513 .219804 51.159703/50%);
 --color5: oklch(.572282 .075648 303.424938);
 --color6: oklch(.77643 .115501 143.96446)
}
```

### CSS transform functions

This feature is enabled by default: the CSS transform functions are computed and the shortest value is kept. It
is disabled with `['features' => Features::DEFAULT & ~Features::COMPUTE_TRANSFORM]`.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.now {
    transform: scaleX(1) scaleY(1) ;
}

  .now1 {
    transform: scaleX(1.5)  scaleY(2);
}
CSS;

$result = transform($css);

echo $result->code;
```

Output:

```css
.now{transform:none}.now1{transform:scale(1.5,2)}
```

### CSS values

The dimensions and the numeric values are minified.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.now {
    width: 0px;
}
CSS;

$result = transform($css);

echo $result->code;
```

Output:

```css
.now{width:0}
```

### Redundant declarations

By default, only the last declaration of a property is kept. To keep all the declarations, pass
`['features' => Features::DEFAULT & ~Features::REMOVE_DUPLICATE_DECLARATIONS]`.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
.table {

    width: 100%;
    width: calc(100% + 40px);
    margin-left: 20px;
    margin-left: min(100% , 20px)
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'validation' => true,
    'features' => Features::DEFAULT & ~Features::REMOVE_DUPLICATE_DECLARATIONS,
]);

echo $result->code;
```

Output:

```css
.table {
 width: 100%;
 width: calc(100% + 40px);
 margin-left: 20px;
 margin-left: min(100%,20px)
}
```

### Keeping some redundant declarations

To keep the duplicate declarations of some properties, pass their names to `preserveDeclarations`: a property name or
an array of property names. The other duplicates are still removed.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.table {

    width: 100%;
    width: calc(100% + 40px);
    margin-left: 20px;
    margin-left: min(100% , 20px)
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'validation' => true,
    'preserveDeclarations' => ['width'],
]);

echo $result->code;
```

Output:

```css
.table {
 width: 100%;
 width: calc(100% + 40px);
 margin-left: min(100%,20px)
}
```

### Calc() resolution

The `calc()` functions are evaluated. A division is never rounded: its value replaces the fraction only when it is written
exactly and is shorter.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.a {
  line-height: calc(1/8);
  width: calc(1px/8);
  flex-grow: calc(100/3);
  height: calc(10px/4);
}
CSS;

echo transform($css, ['beautify' => true])->code;
```

Output:

```css
.a {
 line-height: .125;
 width: .125px;
 flex-grow: calc(100/3);
 height: 2.5px
}
```

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
a {

width: calc(100px * log(625, 5));
}
.foo-bar {
    width: calc(100px * 2);
    height: calc(((75.37% - 63.5px) - 900px) + (2 * 100px));
    max-width: calc(3.5rem + calc(var(--bs-border-width) * 2));
}
CSS;

$result = transform($css, [
    'beautify' => true,
]);

echo $result->code;
```

Output:

```css
a {
 width: 400px
}
.foo-bar {
 width: 200px;
 height: calc(75.37% - 763.5px);
 max-width: calc(3.5rem + var(--bs-border-width)*2)
}
```

### CSS variable inlining and relative colors

This feature is disabled by default.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
html { --bluegreen:  oklab(54.3% -22.5% -5%); }
.overlay {
  background:  oklab(from var(--bluegreen) calc(1.0 - l) calc(a * 0.8) b);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES,
]);

echo $result->code;
```

Output:

```css
.overlay {
 background: #0c6464
}
```

### Merging adjacent rules

The adjacent rules with common declarations and the at-rules with the same name and prelude are merged.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
@media tv {

  .rule {

    width: 100%;
    width: calc(100% + 40px);
    margin-left: min(100% , 20px)
  }
}

@media tv {

  .rule {

    margin-left: min(100% , 20px)
  }
}

    #converted-text { color: color(from green display-p3 r calc(g + .2) b );
      background: -o-linear-gradient(top, white, black);
      background: -webkit-gradient(linear, left top, left bottom, from(white), to(black));
      background: linear-gradient(to bottom, white, black);}
CSS;

$result = transform($css, [
    'beautify' => true,
    'validation' => true,
    'preserveDeclarations' => ['background', 'width'],
]);

echo $result->code;
```

Output:

```css
@media tv {
 .rule {
  width: 100%;
  width: calc(100% + 40px);
  margin-left: min(100%,20px)
 }
}
#converted-text {
 color: #00b400;
 background: -o-linear-gradient(top,#fff,#000);
 background: -webkit-gradient(linear,left top,left bottom,from(#fff),to(#000));
 background: linear-gradient(#fff,#000)
}
```

`mergeRules` controls the merge of the rules that have different selectors (`true` is a shortcut for
`MergeRulesEnum::All`, `false` for `MergeRulesEnum::None`):

- `MergeRulesEnum::All` (default when the ast is minified): the shared declarations are moved into a rule with both
  selectors, when the output is smaller
- `MergeRulesEnum::Identical`: only the rules that have the same declarations are merged, the size of the output is
  not computed: `.a{color:red}.b{color:red}` is merged into `.a,.b{color:red}`, `.a{color:red;width:1px}.b{color:red}`
  is left as is
- `MergeRulesEnum::None`: the rules that have different selectors are not merged

With `'minify' => false`, `MergeRulesEnum::Identical` and `MergeRulesEnum::All` merge the rules without minifying the
ast: the adjacent rules and keyframes rules that have the same selector and the adjacent at-rules that have the same
prelude are merged (`@font-face` is not merged), the last `@keyframes` of a name is kept, and the rules that have
different selectors are merged as above. The other minifications are not applied. The
[fast mode](./usage.md#minification-performance-vs-execution-speed) does not merge the rules (`MergeRulesEnum::None`).

```php
use TBela\CSS\MergeRulesEnum;
use function TBela\CSS\transform;

// the ast is not minified, the adjacent rules are merged
$result = transform('.a { color: red } .b { color: red } .a { width: 1px }', [
    'minify' => false,
    'mergeRules' => MergeRulesEnum::Identical,
]);

echo $result->code;
```

Output:

```css
.a,.b {
 color: red
}
.a {
 width: 1px
}
```

Removing `Features::OPTIMIZE_SELECTORS` from `features` keeps the selectors as they are: they are not reduced or factored with `:is()`. It only
applies when `Features::EXPAND_NESTING_RULES` is not set: the nesting of the rules reads the optimized selectors.

### Wrapping or unwrapping selectors with :is()

This feature is enabled by default. It is disabled with `['minify' => false]`. The rules are wrapped or unwrapped
with `:is()` when the selector is shorter.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
.table {
    border-collapse: collapse;
    width: 100%;
}

.table td,  .table  th,  .table tr {
    border: 1px solid #ddd;
    padding: 8px;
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
.table {
 border-collapse: collapse;
 width: 100%
}
.table :is(td,th,tr) {
 border: 1px solid #ddd;
 padding: 8px
}
```

### CSS nesting

This feature is enabled by default. It is disabled with `['features' => Features::DEFAULT | Features::EXPAND_NESTING_RULES]`, which expands the nested rules instead. When it is enabled, the css
rules are nested whenever possible.

```php
use TBela\CSS\ColorType;
use function TBela\CSS\transform;

$css = <<<'CSS'
.table {
    border-collapse: collapse;
    width: 100%;
}

.table td, .table th {
    border: 1px solid #ddd;
    padding: 8px;
}

.table tr:nth-child(even){background-color: #f2f2f2;}

.table tr:hover {background-color: #ddd;}

.table th {
    padding-top: 12px;
    padding-bottom: 12px;
    text-align: left;
    background-color: #4CAF50;
    color: white;
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'convertColor' => ColorType::OKLCH,
]);

echo $result->code;
```

Output:

```css
.table {
 border-collapse: collapse;
 width: 100%;
 & td,& th {
  border: 1px solid oklch(.897547 0 0);
  padding: 8px
 }
 & tr {
  &:nth-child(2n) {
   background-color: oklch(.961151 0 0)
  }
  &:hover {
   background-color: oklch(.897547 0 0)
  }
 }
 & th {
  padding-top: 12px;
  padding-bottom: 12px;
  text-align: left;
  background-color: oklch(.673098 .162442 144.208267);
  color: oklch(1 0 0)
 }
}
```

### Shorthands

The shorthand properties are computed and the default values are removed.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.table {

    margin-left: 25px;
    margin-top: 20px;
    margin-right: 25px;
    margin-bottom: 15px;
}
CSS;

$result = transform($css, [
    'beautify' => true,
]);

echo $result->code;
```

Output:

```css
.table {
 margin: 20px 25px 15px
}
```

### Computed shorthands properties

All the CSS shorthand properties are computed: the longhands are merged into their shorthand when all of them are
declared, and the default values are removed (`Features::COMPUTE_SHORTHAND`, enabled by default).

### UTF-8 escape sequences

The UTF-8 escape sequences are decoded and replaced by their characters.
