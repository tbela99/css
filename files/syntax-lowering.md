---
title: Syntax Lowering
---

# Syntax lowering

The parser features are enabled with the flags of the `features` option (`TBela\CSS\Features`). The syntax lowering
features convert the modern CSS syntax into a syntax that the older browsers support, the minification features compute
the values. The default is `Features::DEFAULT`: the math functions, the shorthands and the transform functions are
computed, the other features are opt-in.

| Flag                                 | Feature                                      | Default | Deprecated option       |
|--------------------------------------|----------------------------------------------|---------|-------------------------|
| `Features::EXPAND_NESTING_RULES`     | expand the nested rules                      |         | `expandNestingRules`    |
| `Features::IF_SYNTAX`                | convert the `if()` function                  |         | `expandIfSyntax`        |
| `Features::MIXINS`                   | evaluate the [mixins](./mixins.md) and the [custom functions](./custom-functions.md) |         | `evaluateMixins`        |
| `Features::REMOVE_PREFIXES`          | remove the [vendor prefixes](./prefix-removal.md) |    | `removePrefix`          |
| `Features::HDR_COLORS`               | convert the [HDR colors](./colors.md#hdr-colors) |     |                         |
| `Features::COMPUTE_CALC_EXPRESSION`  | compute the math functions (`calc()`, `min()`, `max()`, `clamp()`) | yes | `computeCalcExpression` |
| `Features::COMPUTE_SHORTHAND`        | compute the shorthand properties             | yes     | `computeShorthand`      |
| `Features::COMPUTE_TRANSFORM`        | compute the transform functions              | yes     | `computeTransform`      |
| `Features::INLINE_CSS_VARIABLES`     | inline the css variables                     |         | `inlineCssVariables`    |
| `Features::DEFAULT`                  | the features enabled by default              |         |                         |
| `Features::ALL`                      | every feature but `Features::KEEP_MIXINS`    |         |                         |

The other flags (the minification features and `Features::KEEP_MIXINS`) are listed in [Features](./usage.md#features).

A flag is added with `|` and removed with `& ~`. Setting `features` replaces the default: start from
`Features::DEFAULT` to keep the default features.

```php // skip
use TBela\CSS\Features;
use function TBela\CSS\transform;

// the default features, and the nested rules are expanded for the browsers that do not support css nesting
$result = transform($css, ['features' => Features::DEFAULT | Features::EXPAND_NESTING_RULES]);

// the default features, but the shorthands are not computed: the longhand properties are kept
$result = transform($css, ['features' => Features::DEFAULT & ~Features::COMPUTE_SHORTHAND]);
```

Every feature but the nested rules: the variables are inlined, the HDR colors are lowered, the output keeps the css
nesting.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
:root { --accent: color(rec2100-pq .58 .58 .58) }
.card {
    margin: 0 calc(2 * 4px) 0 0;
    border-color: var(--accent);
    & .title { margin-top: 1px; margin-left: 1px; margin-right: 1px; margin-bottom: 1px }
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::ALL & ~Features::EXPAND_NESTING_RULES,
]);

echo $result->code;
```

Output:

```css
.card {
 margin: 0 8px 0 0;
 border-color: color(xyz .9442113 .99342986 1.08190249);
 border-color: color(rec2100-pq .58 .58 .58);
 & .title {
  margin: 1px
 }
}
```

The deprecated options still work: `true` sets their flag, `false` clears it, and a warning with the fix is added to
the errors of the result.

## Colors

The HDR colors and the `color-mix()` syntax are lowered for the older browsers, see
[Colors](./colors.md#syntax-lowering).

## CSS if() syntax

Expand CSS if() syntax into legacy syntax.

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
    'features' => Features::DEFAULT | Features::IF_SYNTAX,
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

## CSS nesting

Expand CSS into legacy syntax.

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
table.colortable td:is(:first-child,:first-child+td) {
 border: 1px solid #000
}
table.colortable th {
 text-align: center;
 background: #000;
 color: #fff
}
```

## CSS mixins (experimental)

`Features::MIXINS` evaluates the [CSS mixins](https://drafts.csswg.org/css-mixins-1/#mixin-rule): the `@apply` rules
are replaced by the body of the mixin they reference. See [Mixins](./mixins.md):

- [Contents block](./mixins.md#contents-block)
- [Typed arguments](./mixins.md#typed-arguments)

## CSS custom functions (experimental)

`Features::MIXINS` evaluates the [CSS custom functions](https://drafts.csswg.org/css-mixins-1/#defining-custom-functions):
a custom function call is replaced by the result of the function. See [Custom Functions](./custom-functions.md).
