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

This feature is disabled by default. It is enabled with `['inlineCssVariables' => true]`.
The CSS variables must be defined only once, in the `html` or `:root` selectors.

```php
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
    'inlineCssVariables' => true,
    'computeCalcExpression' => false,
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
The mixins are evaluated with `['evaluateMixins' => true]`, see [Syntax Lowering](./syntax-lowering.md).

### Math functions

This feature is enabled by default: the math functions such as `calc()` are evaluated. It is disabled with
`['computeCalcExpression' => false]`. The math functions of a mixin body are not evaluated: they are evaluated when
the mixin is applied, see `['evaluateMixins' => true]`.

```php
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
    'inlineCssVariables' => true,
    'computeCalcExpression' => true,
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
 --color1: oklch(.519752 .176858 142.495339/50%);
 --color2: oklch(.473386 .954378 47.183297);
 --color3: oklch(.742513 .219804 51.159709);
 --color4: oklch(.742513 .219804 51.159709/50%);
 --color5: oklch(.572282 .075648 303.424956);
 --color6: oklch(.77643 .115501 143.96445)
}
```

### CSS transform functions

This feature is enabled by default: the CSS transform functions are computed and the shortest value is kept. It
is disabled with `['computeTransform' => false]`.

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
`['removeDuplicateDeclarations' => false]`.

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
    'removeDuplicateDeclarations' => false,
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

To keep the declarations of some properties, pass an array of property names.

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
    'removeDuplicateDeclarations' => ['width'],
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

The `calc()` functions are evaluated.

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
use function TBela\CSS\transform;

$css = <<<'CSS'
html { --bluegreen:  oklab(54.3% -22.5% -5%); }
.overlay {
  background:  oklab(from var(--bluegreen) calc(1.0 - l) calc(a * 0.8) b);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'inlineCssVariables' => true,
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
    'removeDuplicateDeclarations' => ['background', 'width'],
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
use function TBela\CSS\transformSync;

// the ast is not minified, the adjacent rules are merged
$result = transformSync('.a { color: red } .b { color: red } .a { width: 1px }', [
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

`'optimizeSelectors' => false` keeps the selectors as they are: they are not reduced or factored with `:is()`. It only
applies with `'nestingRules' => false`: the nesting of the rules reads the optimized selectors.

### Wrapping or unwrapping selectors with :is()

This feature is enabled by default. It is disabled with `['minify' => false]`. The rules are wrapped or unwrapped
with `:is()` when the selector is shorter.

```php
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
    'nestingRules' => false,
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

This feature is enabled by default. It is disabled with `['nestingRules' => false]`. When it is enabled, the css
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
  background-color: oklch(.673098 .162442 144.208259);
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

Below is the list of computed shorthands properties. The minification is fully
supported for the properties with a checkmark.

- [x] all
- [x] animation
- [ ] animation-range
- [x] background
- [x] border
- [x] border-block
- [x] border-block-end
- [x] border-block-start
- [x] border-block-width
- [x] border-block-style
- [x] boder-block-color
- [x] border-bottom
- [x] border-color
- [x] border-image
- [x] border-inline
- [x] border-inline-end
- [x] border-inline-start
- [x] border-inline-width
- [x] border-inline-style
- [x] border-inline-color
- [x] border-left
- [x] border-radius
- [x] border-right
- [x] border-style
- [x] border-top
- [x] border-width
- [x] column-rule
- [x] columns
- [x] container
- [x] contain-intrinsic-size
- [x] flex
- [x] flex-flow
- [x] font
- [ ] font-synthesis
- [ ] font-variant
- [x] gap
- [ ] grid
- [x] grid-area
- [x] grid-column
- [x] grid-row
- [x] grid-template
- [x] inset
- [x] inset-block
- [x] inset-inline
- [x] list-style
- [x] margin
- [x] margin-block
- [x] margin-inline
- [x] mask
- [x] mask-border
- [ ] offset
- [x] outline
- [x] overflow
- [x] overscroll-behavior
- [x] padding
- [x] padding-block
- [x] padding-inline
- [ ] place-content
- [ ] place-items
- [ ] place-self
- [ ] position-try
- [x] scroll-margin
- [x] scroll-margin-block
- [x] scroll-margin-inline
- [x] scroll-padding
- [x] scroll-paddng-block
- [x] scroll-paddng-inline
- [x] scroll-timeline
- [ ] text-box
- [x] text-decoration
- [x] text-emphasis
- [ ] text-wrap
- [x] transition
- [x] view-timeline
- [x] -webkit-text-stroke
- [x] -webkit-border-before


### UTF-8 escape sequences

The UTF-8 escape sequences are decoded and replaced by their characters.

------
[← CSS Modules](./css-module.md) | [Custom Transform →](./transform.md)
