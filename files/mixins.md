---
title: Mixins
---

# Mixins

The CSS mixins are evaluated with `Features::MIXINS`, a part of the [syntax lowering](./syntax-lowering.md). The
custom functions, evaluated by the same feature, are described in [Custom Functions](./custom-functions.md).

## CSS mixins (experimental)

Evaluate [CSS mixins](https://drafts.csswg.org/css-mixins-1/#mixin-rule): the `@apply` rules are replaced by the body of the mixin they reference.
This feature is disabled by default. It is enabled using `['features' => Features::DEFAULT | Features::MIXINS]`.

The custom properties visible to the mixin body are private variables, they are substituted with a copy of their value. By order of precedence:
- the custom properties declared with `@private` inside the mixin body
- the mixin arguments and the default values of the mixin parameters
- the custom properties declared in the rule that contains the `@apply` rule

`&` represents the rule that contains the `@apply` rule. The private variables of the mixin are only visible to that rule and its descendants (`& *`, `& > *`, ...).
They are undefined for its siblings (`& + *`, `& ~ *`): the fallback of `var()` is used.
In the nested rules, the private variables of the parent rule (`@private`) are also private variables of its nested rules. Each nested rule has its own context: its private variables are not visible from the other nested rules.

A value that is not valid (a variable that is not defined and has no fallback, a dependency cycle) is left as is.
A mixin that is not valid (its parameters are not unique, ...) is ignored: it is left as is, the `@apply` rules that reference it are not evaluated, the mixins it references are kept.

An `@apply` rule is evaluated when:
- the mixin is visible from the `@apply` rule and it is defined only once in its scope. A mixin can be defined at the top level of the stylesheet, in a cascade layer (`@layer`), or in a conditional rule (`@media`, `@supports`, `@container`, `@when`, `@else`). A mixin defined in a rule or an at-rule is only visible inside of it, it hides the mixins with the same name of the outer scopes. The mixins that contain conditional rules are evaluated
- the arguments match the mixin parameters: there are no extra arguments, every parameter without a default value has an argument, and the arguments and the default values match the parameter type (`--color <color>`, `--size type(<length> | auto)`). An argument that references a variable (`var()`, `env()`, ...) is not checked
- the mixin does not apply itself, directly or through other mixins
- the custom functions called by the mixin body are evaluated

Otherwise, the `@apply` rule is left as is. The comments and the whitespace in the arguments are ignored: `@apply --mixin(/* comment */)` applies the mixin without arguments.

The evaluated mixins and the mixins that are not referenced are dropped and replaced with a comment. They are kept with `Features::KEEP_MIXINS`:
`'features' => Features::DEFAULT | Features::MIXINS | Features::KEEP_MIXINS`.
The mixins referenced by an `@apply` rule that is not evaluated are kept, they are reduced to their last definition in the same scope.

Example
```css
@media (min-width: 100px) {
  @mixin --only-descs(--arg) {
    color: var(--arg);
  }
  .foo {
    /* evaluated */
    @apply --only-descs(green);
  }
}
.s {
  /* not evaluated: --only-descs is only visible in @media (min-width: 100px) {} */
  @apply --only-descs(brown);
}
```


```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
@mixin --shadowed-values(--color2: green, --color3: green) {
  @private { --color3: blue; }
  background: linear-gradient(var(--color1), var(--color2), var(--color3));
}

@mixin --only-descs(--arg) {
  color: var(--arg);
  & * { color: var(--arg, red); }
  & + * { color: var(--arg, red); }
}

p {
  --color1: red;
  --color2: red;
  --color3: red;
  @apply --shadowed-values();
}

.foo {
  @apply --only-descs(green);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::MIXINS | Features::EXPAND_NESTING_RULES,
]);

echo $result->code;
```

Output:

```css
p {
 --color1: red;
 --color2: red;
 --color3: red;
 background: linear-gradient(red,green,blue)
}
.foo,.foo * {
 color: green
}
.foo+* {
 color: red
}
```

### Contents block

A mixin can be applied with a contents block, a declaration list. `@contents` is replaced with a copy of that block. When the `@apply` rule has no contents block, `@contents` is replaced with a copy of its own block (the default contents), otherwise it is removed.
The content of `@result` is the result of the mixin.

```css
@mixin --one-column() {
  @media (width <= 800px) {
    @contents;
  }
}

@mixin --just-contents() {
  @contents { color: red; }
}

.a {
  @apply --one-column {
    display: flex;
    flex-flow: column;
  }
}

.foo {
  /* the default contents: color: red */
  @apply --just-contents;
}

.bar {
  /* nothing at all */
  @apply --just-contents {};
}
```

Output:

```css
.a {
 @media (width<=800px) {
  display: flex;
  flex-flow: column
 }
}
.foo {
 color: red
}
```

### Typed arguments

The value of a typed argument is computed on the element the mixin is applied to, the descendants inherit the computed value.
When a descendant references a typed argument, the value is stored in a registered custom property that is declared on that element.

```css
@mixin --same-size(--size <length>) {
  @result {
    &, & > * {
      width: calc(10 * var(--size));
    }
  }
}
.parent {
  font-size: 10px;
  @apply --same-size(1em);
}
.parent > .child {
  font-size: 20px;
}
```

Output:

```css
@property --same-size-size-1 {
 syntax: "<length>";
 inherits: true;
 initial-value: 0px
}
.parent {
 font-size: 10px;
 --same-size-size-1: 1em;
 & {
  width: 10em
 }
 &>* {
  width: calc(10*var(--same-size-size-1))
 }
 >.child {
  font-size: 20px
 }
}
```

The width of `.parent > .child` is `100px`: `--same-size-size-1` is computed on `.parent`.
