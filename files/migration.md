---
title: Migrating from 0.x
---

# Migrating from 0.x

The 0.x versions of `tbela99/css` were a PHP library (`TBela\CSS\Parser`, `TBela\CSS\Renderer`,
`TBela\CSS\Element\*`). Version 2 is a native extension with the API of
[@tbela99/css-parser](https://github.com/tbela99/css-parser): a new API, faster, with a more complete minifier and a
validator.

To keep the PHP library, pin the version: `composer require tbela99/css:^0.3`.

## Installation

| 0.x                            | 2.x                         |
|--------------------------------|-----------------------------|
| `composer require tbela99/css` | `pie install tbela99/css`   |
| PHP >= 8.0, ext-mbstring       | PHP >= 8.1, the extension   |

The extension has no PHP code: the stubs ([src/stubs](https://github.com/tbela99/css/tree/master/src/stubs)) describe
its API for the IDEs.

## Parsing and rendering

| 0.x                                                              | 2.x                                                        |
|------------------------------------------------------------------|------------------------------------------------------------|
| `(new Parser($css))->parse()`                                    | `parse($css)`: the arena and the id of the stylesheet      |
| `(new Parser())->load('style.css')`, `$parser->append($url)`     | `parse(['file' => 'style.css'])`                           |
| `$parser->appendContent($css)`                                   | concatenate the css, or `$arena->appendChildren()`         |
| `(string) $parser->parse()`                                      | `transform($css, ['beautify' => true])->code`              |
| `(new Renderer(['compress' => true]))->renderAst($ast)`          | `render($arena, $ast)->code` or `transform($css)->code`    |
| `$parser->getErrors()`                                           | `$result->errors`                                          |
| `Element` objects                                                | node ids of an `AstArena`, or `$arena->toObject($id)`      |
| `$element->query('...')`, `$element->queryByClassNames('...')`   | `$arena->walk()`, `$arena->find()`, `$arena->findAll()`    |
| `Traverser`                                                      | `$arena->walk()`, or the `visitor` option                  |
| `cli/css-parser`                                                 | `cli/css-parser`, with new options (see [Command line](./cli.md)) |

```php
use function TBela\CSS\transform;

// 0.x: echo (new Parser($css))->parse();
echo transform('h1 { color: green; color: blue; color: black; } h1 { color: #000; color: aliceblue; }', ['beautify' => true])->code;
```

Output:

```css
h1 {
 color: #f0f8ff
}
```

## Options

| 0.x                                    | 2.x                                                       |
|----------------------------------------|-----------------------------------------------------------|
| `'compress' => true`                   | the default (`'beautify' => false`)                       |
| `'compress' => false`                  | `'beautify' => true`                                      |
| `'convert_color' => 'hex'`             | `'convertColor' => ColorType::HEX`                        |
| `'css_level' => 4`                     | not needed: the colors of CSS level 4 and 5 are supported |
| `'remove_comments' => true`            | the default, `'removeComments' => false` keeps them       |
| `'preserve_license' => true`           | `'preserveLicense' => true`                               |
| `'allow_duplicate_declarations' => true` | `'features' => Features::DEFAULT & ~Features::REMOVE_DUPLICATE_DECLARATIONS` |
| `'allow_duplicate_rules' => true`      | `'mergeRules' => false`                                   |
| `'compute_shorthand' => true`          | the default, `'features' => Features::DEFAULT & ~Features::COMPUTE_SHORTHAND` disables it |
| `'remove_empty_nodes' => true`         | the default, `'features' => Features::DEFAULT & ~Features::REMOVE_EMPTY_RULES` keeps them |
| `'flatten_import' => true`             | `'resolveImport' => true`                                 |
| `'legacy_rendering' => true`           | `'features' => Features::DEFAULT \| Features::EXPAND_NESTING_RULES` |
| `'sourcemap' => true`                  | `'sourcemap' => true` or `'sourcemap' => 'inline'`        |
| `'capture_errors' => true`             | the errors are returned in `$result->errors`              |
| `'charset' => true`                    | the default (`Features::REMOVE_CHARSET`)                  |

## The AST

The 0.x AST was a tree of `stdClass` objects or `Element` objects. The 2.x AST is an arena of nodes referenced by
integer ids, with object views (see [Ast Manipulation](./ast.md)):

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{parse, render};

$result = parse('a { color: blue } b { margin: 0 }');
$arena = $result->arena;

// 0.x: foreach ($stylesheet->query('a') as $rule) { $rule->setSelector('a, .x'); }
foreach ($arena->children($result->ast) as $id) {
    if ($arena->getType($id) === EnumToken::RuleNodeType && $arena->getSelector($id) === 'a') {
        $arena->setSelector($id, 'a, .x');
    }
}

echo render($arena, $result->ast)->code;
```

Output:

```css
a, .x{color:blue}b{margin:0}
```

## Imports and visitors

Use `resolveImport` to flatten imported stylesheets and the `visitor` option to inspect or rewrite nodes:

```php
use TBela\CSS\AstArena;
use TBela\CSS\EnumToken;
use function TBela\CSS\transform;

// a stylesheet of the tests, which imports c.css. With a file, the options are in the same array
$result = transform([
    'file' => '../src/tests/specs/files/test/files/css/inputs/sub/b.css',
    'resolveImport' => true,
    'visitor' => [
        'Declaration' => [
            'color' => fn (AstArena $arena, int $id): array => [
                $id,
                $arena->createDeclaration(EnumToken::DeclarationNodeType, 'width', [
                    $arena->createToken(EnumToken::LengthTokenType, 3, 'px'),
                ], null, null),
            ],
        ],
    ],
]);

echo $result->code;
print_r($result->errors);
```

The keyed visitor above is called only for `color` declarations and inserts a `width` declaration after each one.
Returning `[]` removes a visited node. Imported files and visitor exceptions report through the corresponding result
or exception types.
