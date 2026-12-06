---
title: Validation
---

# Validation

Validation is powered by the CSS definitions of the W3C specifications
([@webref/css](https://github.com/w3c/webref/tree/main/packages/css)) and is enabled using the `validation` parser
option.

The `validation` option accepts a **boolean** value:

- `true` — validates all the CSS declaration nodes.
- `false` — validates the declaration nodes only when they are used as shorthand properties.

The CSS rules and at-rules are always validated, regardless of the `validation` setting. The option only controls
whether the CSS declarations are checked against their syntax definitions.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
@supports(height: 30pti) {

    .foo {

            height: calc(100px * 2/ 15);
            height: 'new';
            height: auto;
    }
}
CSS;

$result = transform($css, [
    'validation' => true,
    'beautify' => true,
    'removeDuplicateDeclarations' => 'height',
]);

echo $result->code;
```

Output:

```css
@supports (height:30pti) {
 .foo {
  height: calc(40px/3);
  height: 'new';
  height: auto
 }
}
```

## Lenient validation

The parser is lenient: the unknown at-rules and declarations are preserved by default. This behavior is changed using
the `lenient` option.

## Validation errors

The validation errors are returned with the result of `parse()` and `transform()` (`$result->errors`). An error is an
array, see
[ErrorDescription](https://tbela99.github.io/css-parser/docs/interfaces/node.ErrorDescription.html).

```php
use function TBela\CSS\transform;

$result = transform('.a { color: red; width: foo; }', ['validation' => true]);

foreach ($result->errors as $error) {
    echo $error['action'], ': ', $error['message'], PHP_EOL;
}
```

Output:

```text
drop: could not match syntax
```

## Ast nodes validation state

The validation result is the state of the node (`$arena->getState($id)`, or the `state` property of the object view),
and the detailed validation errors are its errors (`$arena->getErrors($id)`, or the `errors` property).

The example below prints the validation state of each node, with its validation errors.

```php
use TBela\CSS\{AstArena, EnumAstNodeStatus};
use function TBela\CSS\transform;

// the names of the states
$states = array_flip((new ReflectionClass(EnumAstNodeStatus::class))->getConstants());

$print = function (AstArena $arena, int $id) use ($states) {
    $node = $arena->toObject($id);

    echo '>>> ', $node->sel ?? $node->nam, PHP_EOL;
    echo ' state: ', $states[$node->state], PHP_EOL;
    echo ' errors: ', json_encode(array_column($node->errors ?? [], 'message')), PHP_EOL;
};

$css = <<<'CSS'
.xl\:stats-horizontal:where([dir="rtl"], [dir="rtl"] *),
.prose :where(tbody tr, thead):not(:where([class~="not-prose"] *)),
.prose :where(code):not(:where([class~="not-prose"] *, pre *)) {
  noise: 0.5;
}
@supports not selector(:has(*)) {
  noise: 0.5;
}
.table-bordered > :not(caption) > * {
    border-width: var(--bs-border-width) 0
}

.table-bordered > :not(caption) > * > * {
    border-width: 0 var(--bs-border-width);
    line-height: auto;
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'validation' => true,
    'visitor' => [
        'AtRule' => $print,
        'Rule' => $print,
        'Declaration' => $print,
    ],
]);
```

Output:

```text
>>> .xl\:stats-horizontal:where([dir=rtl],[dir=rtl] *),.prose :where(tbody tr,thead):not(:where([class~=not-prose] *)),.prose :where(code):not(:where([class~=not-prose] *,pre *))
 state: Validated
 errors: []
>>> noise
 state: Unknown
 errors: []
>>> supports
 state: Validated
 errors: []
>>> noise
 state: Unknown
 errors: []
>>> .table-bordered>:not(caption)>*
 state: Validated
 errors: []
>>> border-width
 state: Validated
 errors: []
>>> .table-bordered>:not(caption)>*>*
 state: Validated
 errors: []
>>> border-width
 state: Validated
 errors: []
>>> line-height
 state: ValidationFailed
 errors: ["could not match syntax"]
```

## Overriding the node validation state

The validation state of a node can be overridden by a visitor. The state is a `TBela\CSS\EnumAstNodeStatus` value.

By default, the nodes with any of the following states are discarded, unless their state is overridden by a visitor:

- `EnumAstNodeStatus::Invalid`
- `EnumAstNodeStatus::Disallowed`
- `EnumAstNodeStatus::Unknown` (preserved when `lenient` is `true`)
- `EnumAstNodeStatus::Unparsed`
- `EnumAstNodeStatus::Malformed`

In the example below, the state of the invalid at-rules is changed from `EnumAstNodeStatus::Invalid` to
`EnumAstNodeStatus::ValidationFailed`: the at-rule is kept in the output instead of being discarded.

```php
use TBela\CSS\{AstArena, EnumAstNodeStatus};
use function TBela\CSS\transform;

$css = <<<'CSS'
@supports 1 {

    .foo {

            height: calc(100px * 2/ 15);
            height: 'new';
            height: auto;
    }
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'validation' => true,
    'visitor' => [
        'AtRule' => function (AstArena $arena, int $id) {
            // the object view reads and writes the arena
            $node = $arena->toObject($id);

            if ($node->state == EnumAstNodeStatus::Invalid) {
                $node->state = EnumAstNodeStatus::ValidationFailed;
            }
        },
    ],
]);

echo $result->code;
```

Output:

```css
@supports 1 {
 .foo {
  height: 'new';
  height: auto
 }
}
```

## Syntax definitions

The syntaxes are generated from the consolidated CSS definitions of the W3C specifications
([@webref/css](https://github.com/w3c/webref/tree/main/packages/css)) by the JavaScript library. `parseSyntax()`
returns the parsed definition of a syntax:

```php
use function TBela\CSS\parseSyntax;

echo json_encode(parseSyntax('<length> | auto')), PHP_EOL;
```

Output:

```text
[{"typ":28,"chi":[[{"typ":2,"val":"length"}],[{"typ":1,"val":"auto"}]]}]
```

## Performance

- a declaration value is validated once per distinct value: the result is cached by syntax and by value (the content
  of the strings is not part of the key)
- the alternatives of a syntax (`<length> | auto | <color>`) are indexed by the tokens they may start with: only the
  alternatives that may match the first token of the value are matched. The first tokens of a syntax are computed
  once, the references to the other syntaxes are resolved when they are computed
