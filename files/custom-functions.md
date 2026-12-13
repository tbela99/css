---
title: Custom Functions
---

# Custom functions

The CSS custom functions are evaluated with `Features::MIXINS`, a part of the
[syntax lowering](./syntax-lowering.md). The mixins, evaluated by the same feature, are described in
[Mixins](./mixins.md).

## CSS custom functions (experimental)

Evaluate [CSS custom functions](https://drafts.csswg.org/css-mixins-1/#defining-custom-functions): a custom function call is replaced by the result of the function, like `var()` is replaced by the value of a custom property.
This feature is enabled using `['features' => Features::DEFAULT | Features::MIXINS]`.

The `var()` functions of the function body reference, by order of precedence:
- the local variables: the custom properties declared in the function body. A local variable declared with `initial` has the value of the parameter with the same name (the argument or the default value), a local variable declared with `inherit` (or `unset`) has the value of the variable with the same name in the calling context
- the arguments and the default values of the parameters
- the local variables and the arguments of the calling functions
- the custom properties of the call site: the custom properties declared by the rule that calls the function
- otherwise the `var()` function is kept, the browser evaluates it on the element that uses the function

A call is evaluated when:
- the function is visible from the call and it is defined only once in its scope. A function defined in a rule or an at-rule (`@media`, `@supports`, `@layer`, ...) is only visible inside of it, it hides the functions with the same name of the outer scopes
- the function body does not contain conditional rules (`@media`, `@supports`, `@container`, `@when`, `@else`)
- the arguments match the parameters: there are no extra arguments, every parameter without a default value has an argument, the arguments, the default values and the result match their types
- the function does not call itself, directly or through other functions
- the call is not located in a custom property declaration, or the function is not typed: the value of a typed argument or result is computed on the element that declares the custom property

Otherwise, the call is left as is, as well as a call that returns an invalid value or no value. A call that is not evaluated makes the declaration, the function and the mixin that contain it fail: they are not evaluated.
A function whose parameters contain the same name more than once is not valid: it is dropped. The custom functions are not modified when the feature is disabled.

```css
@function --body(
  --one: 10px,
  --two: 20px,
  --three: 30px,
) returns <length> {
  --one: initial; /* the argument: 5px */
  --two: initial; /* the default value: 20px */
  --three: inherit; /* the custom property of the call site: 3px */
  --four: inherit; /* the custom property of the call site: 4px */
  result: calc(var(--one) + var(--two) + var(--three) + var(--four));
}
.foo {
  --one: 1px;
  --two: 2px;
  --three: 3px;
  --four: 4px;
  width: --body(5px); /* 32px */
}

@function --add-a-b-c(--b, --c) {
  --c: 300;
  /* --a from the custom property of the call site, --b from the argument, --c from the local variable */
  result: calc(var(--a) + var(--b) + var(--c));
}
div {
  --a: 1;
  --b: 2;
  --c: 3;
  z-index: --add-a-b-c(20, 30);
}
```

Output:

```css
.foo {
 --one: 1px;
 --two: 2px;
 --three: 3px;
 --four: 4px;
 width: 32px
}
div {
 --a: 1;
 --b: 2;
 --c: 3;
 z-index: 321
}
```

The evaluated functions are dropped and replaced with a comment. They are kept with `Features::KEEP_MIXINS`:
`'features' => Features::DEFAULT | Features::MIXINS | Features::KEEP_MIXINS`.

```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$css = <<<'CSS'
@function --double(--v <length>: 1px) returns <length> {
  --two: 2;
  result: calc(var(--two) * var(--v));
}
@function --negative(--value) {
  result: calc(-1 * var(--value));
}
.x {
  width: --double();
  padding: --negative(var(--gap));
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'features' => Features::DEFAULT | Features::MIXINS,
]);

echo $result->code;
```

Output:

```css
.x {
 width: 2px;
 padding: calc(-1*var(--gap))
}
```
