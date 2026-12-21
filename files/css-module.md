---
title: CSS Modules
---

# CSS Modules

CSS modules make the class names of a stylesheet unique, so they do not conflict with the other classes of a project.
CSS module support is enabled with the `module` option of `parse()` and `transform()`. The module options are
described by [ModuleOptions](https://tbela99.github.io/css-parser/docs/interfaces/node.ModuleOptions.html).

```php // skip
parse($css, ['module' => bool | ModuleCaseTransformEnum::* | ModuleScopeEnumOptions::* | $moduleOptions]);
transform($css, ['module' => bool | ModuleCaseTransformEnum::* | ModuleScopeEnumOptions::* | $moduleOptions]);
```

The result has the mapping of the class names (`$result->mapping`), the mapping of the imported modules
(`$result->importMapping`) and the css variables of the module (`$result->cssModuleVariables`).

The generated names contain a hash of the path of the file (the `src` option): the names of the examples below
change with the file.

The `module` option takes one of these values:

- `true`: the default settings
- flags of `ModuleScopeEnumOptions` and `ModuleCaseTransformEnum`, combined with `|`:
  `'module' => ModuleScopeEnumOptions::ICSS | ModuleCaseTransformEnum::CamelCase`
- an array with the settings below

| Setting              | Default                                                       | Description                                   |
|----------------------|---------------------------------------------------------------|-----------------------------------------------|
| `scoped`             | `ModuleScopeEnumOptions::Local`                               | how the names are scoped, see [Scope](#scope) |
| `naming`             | `ModuleCaseTransformEnum::IgnoreCase`                         | the case of the names, see [Naming](#naming)  |
| `pattern`            | `[local]_[hash]`, or `[local]_[hash]_[name]` with a file path | the scoped names, see [Pattern](#pattern)     |
| `hashLength`         | `5`                                                           | the length of `[hash]`                        |
| `filePath`           | the `src` option                                              | the file path used by the pattern             |
| `generateScopedName` |                                                               | your callable that makes the scoped names     |

CSS modules turn on `Features::EXPAND_NESTING_RULES`: the nested rules are flattened, and their names are scoped too.

## What is scoped

- the class names: `.card`, also in the prelude of `@scope (.card)`
- the custom properties: `--gap`, and the names of the `@property` rules
- the animations: `@keyframes fade` and `animation: fade 1s`
- the grid areas and lines: `grid-template-areas`, `grid-template-columns`, `grid-column-start`...

The ids, the element names and the other selectors are kept. `:global()` keeps a class name as is. `:local()` marks a
name as local, which is already the default:

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
#main .card { --gap: 4px; animation: fade 1s }
@keyframes fade { from { opacity: 0 } }
.a :global(.b) { color: red }
CSS;

$result = transform($css, ['module' => true, 'beautify' => true]);

echo $result->code, PHP_EOL;
echo json_encode($result->mapping);
```

Output:

```text
#main .card_krv4k {
 --gap_k15eu: 4px;
 animation: fade_qnr0g 1s
}
@keyframes fade_qnr0g {
 0% {
  opacity: 0
 }
}
.a_r8cl1 .b {
 color: red
}
{"card":"card_krv4k","--gap":"--gap_k15eu","fade":"fade_qnr0g","a":"a_r8cl1"}
```

Without parentheses, `:global` applies to the rest of the selector, until `:local`. `:global { … }` applies to its rules:

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
:global .a :local .b { color: red }
:global { .c { color: navy } }
CSS;

echo transform($css, ['module' => true, 'beautify' => true])->code;
```

Output:

```css
.a .b_qx1aq {
 color: red
}
.c {
 color: navy
}
```

## Scope

The `scoped` option configures the scope of the generated class names.

### Local scope

This is the default scope.

```php
use TBela\CSS\ModuleScopeEnumOptions;
use function TBela\CSS\transform;

$css = <<<'CSS'
.className {
  background: red;
  color: yellow;
}

.subClass {
  composes: className;
  background: blue;
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'module' => ['scoped' => ModuleScopeEnumOptions::Local],
]);

echo $result->code;
```

Output:

```css
.className_vimvb {
 background: red;
 color: #ff0
}
.subClass_sfjs8 {
 background: blue
}
```

### Global scope

The class names are not scoped, unless they are scoped with `:local` or `:local()`.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['scoped' => ModuleScopeEnumOptions::Global],
]);

echo $result->code;
```

Output:

```css
.className {
 background: red;
 color: #ff0
}
.subClass {
 background: blue
}
```

### ICSS scope

Export the class names using the ICSS format.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['scoped' => ModuleScopeEnumOptions::ICSS],
]);

echo $result->code;
```

Output:

```css
:export {
 className: className_vimvb;
 subClass: subClass_sfjs8 className_vimvb;
}
.className_vimvb {
 background: red;
 color: #ff0
}
.subClass_sfjs8 {
 background: blue
}
```

### Pure scope

Require at least one id or class in the selectors: an error is thrown when a selector has no id or class name.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['scoped' => ModuleScopeEnumOptions::Pure],
]);

echo $result->code;
```

Output:

```css
.className_vimvb {
 background: red;
 color: #ff0
}
.subClass_sfjs8 {
 background: blue
}
```

### Shortest scope

Produce the shortest scoped names.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['scoped' => ModuleScopeEnumOptions::Shortest],
]);

echo $result->code;
```

Output:

```css
.a {
 background: red;
 color: #ff0
}
.b {
 background: blue
}
```

### Mixing scopes

The scopes are combined with the bitwise OR operator `|`.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['scoped' => ModuleScopeEnumOptions::Pure | ModuleScopeEnumOptions::Global | ModuleScopeEnumOptions::ICSS],
]);

echo $result->code;
```

## Class composition

Class composition is supported using the `composes` property.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.goal .bg-indigo {
  background: indigo;
}

.indigo-white {
  composes: bg-indigo title;
  color: white;
}
CSS;

$result = transform($css, [
    'module' => true,
    'beautify' => true,
]);

echo $result->code, PHP_EOL;
echo json_encode($result->mapping, JSON_PRETTY_PRINT);
```

Generated css:

```css
.goal_r6ajz .bg-indigo_gx1aq {
 background: indigo
}
.indigo-white_whlua {
 color: #fff
}
```

Generated class mapping:

```json
{
    "goal": "goal_r6ajz",
    "bg-indigo": "bg-indigo_gx1aq",
    "indigo-white": "indigo-white_whlua bg-indigo_gx1aq title_qvz8o",
    "title": "title_qvz8o"
}
```

Classes can be composed from other files as well as from the global scope.

```php // skip
use function TBela\CSS\transform;

$result = transform(<<<'CSS'
.goal .bg-indigo {
  background: indigo;
}

.indigo-white {
  composes: bg-indigo;
  composes: title block ruler from global;
  composes: bg-indigo title from './other-file.css';
  color: white;
}
CSS, [
    'module' => true,
    'beautify' => true,
]);
```

## Values

`@value` imports the values another stylesheet exports. The names are replaced by their values. The file is loaded with
the `load` option, or from the disk:

```php
use function TBela\CSS\transform;

// colors.css
$colors = <<<'CSS'
@value blue: #0c77f8;
@value red: #ff0020;
CSS;

$css = <<<'CSS'
@value colors: "./colors.css";
@value blue, red from colors;

.button {
  color: blue;
  background: red;
}
CSS;

$result = transform($css, [
    'module' => true,
    'beautify' => true,
    'load' => fn (string|array $url, string $currentDirectory, int $responseType): string => $colors,
]);

echo $result->code;
```

Output:

```css
.button_ohlua {
 color: #0c77f8;
 background: #ff0020
}
```

A value the file does not export is reported in `errors`.

## Naming

The `naming` option configures the case of the generated class names and of the keys of the mapping.

The examples use this css:

```php // skip
$css = <<<'CSS'
:local(.class-name) {
  background: red;
  color: yellow;
}

:local(.sub-class) {
  composes: class-name;
  background: blue;
}
CSS;
```

### Ignore case

No case transformation.

```php // skip
use TBela\CSS\ModuleCaseTransformEnum;
use function TBela\CSS\transform;

$result = transform($css, [
    'beautify' => true,
    'module' => ['naming' => ModuleCaseTransformEnum::IgnoreCase],
]);
```

Generated mapping:

```json
{
    "class-name": "class-name_afjs8",
    "sub-class": "sub-class_neir7 class-name_afjs8"
}
```

### Camel case

Use camel case for the keys of the mapping.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['naming' => ModuleCaseTransformEnum::CamelCase],
]);
```

Generated css:

```css
.class-name_afjs8 {
 background: red;
 color: #ff0
}
.sub-class_neir7 {
 background: blue
}
```

Generated mapping:

```json
{
    "className": "class-name_afjs8",
    "subClass": "sub-class_neir7 class-name_afjs8"
}
```

### Camel case only

Use camel case for the keys of the mapping and for the scoped class names.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['naming' => ModuleCaseTransformEnum::CamelCaseOnly],
]);
```

Generated css:

```css
.className_afjs8 {
 background: red;
 color: #ff0
}
.subClass_neir7 {
 background: blue
}
```

Generated mapping:

```json
{
    "className": "className_afjs8",
    "subClass": "subClass_neir7 className_afjs8"
}
```

### Dash case

Use dash case for the keys of the mapping. The examples use this css:

```php // skip
$css = <<<'CSS'
:local(.className) {
  background: red;
  color: yellow;
}

:local(.subClass) {
  composes: className;
  background: blue;
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'module' => ['naming' => ModuleCaseTransformEnum::DashCase],
]);
```

Generated css:

```css
.className_vimvb {
 background: red;
 color: #ff0
}
.subClass_sfjs8 {
 background: blue
}
```

Generated mapping:

```json
{
    "class-name": "className_vimvb",
    "sub-class": "subClass_sfjs8 className_vimvb"
}
```

### Dash case only

Use dash case for the keys of the mapping and for the scoped class names.

```php // skip
$result = transform($css, [
    'beautify' => true,
    'module' => ['naming' => ModuleCaseTransformEnum::DashCaseOnly],
]);
```

Generated css:

```css
.class-name_vimvb {
 background: red;
 color: #ff0
}
.sub-class_sfjs8 {
 background: blue
}
```

Generated mapping:

```json
{
    "class-name": "class-name_vimvb",
    "sub-class": "sub-class_sfjs8 class-name_vimvb"
}
```

## Pattern

The `pattern` option configures the generated scoped names.

```php
use function TBela\CSS\transform;

$css = <<<'CSS'
.className {
  background: red;
  color: yellow;
}

.subClass {
  composes: className;
  background: blue;
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'module' => ['pattern' => '[local]-[hash:sha256]'],
]);

echo $result->code, PHP_EOL;
echo json_encode($result->mapping, JSON_PRETTY_PRINT);
```

Generated css:

```css
.className-b629f {
 background: red;
 color: #ff0
}
.subClass-a0c35 {
 background: blue
}
```

Generated mapping:

```json
{
    "className": "className-b629f",
    "subClass": "subClass-a0c35 className-b629f"
}
```

The supported placeholders are:

- name: the file base name without the extension
- hash: the file path hash
- local: the local name
- path: the file path
- folder: the folder name
- ext: the file extension

The placeholders can have a maximum number of characters:

```text
'pattern' => '[local:2]-[hash:5]'
```

The hash placeholder can take an algorithm, a maximum number of characters or both:

```text
'pattern' => '[local]-[hash:base64:5]'
'pattern' => '[local]-[hash:5]'
'pattern' => '[local]-[hash:sha1]'
```

The supported hash algorithms are:

- base64
- hex
- base64url
- sha1
- sha256
- sha384
- sha512
