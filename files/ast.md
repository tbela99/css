---
title: Ast Manipulation
---

# Ast manipulation

## What is an arena

An arena is a block of memory that holds many values of the same kind, allocated together and released together.
Instead of one object per node, with its own allocation, the parser stores every node of the stylesheet in the same
arena, and a node is a number: its index in the arena (its _id_).

Think of the arena as a table: one row per node, one column per property of the nodes (the type, the parent, the first
child, the name, the value, ...). The node id is the row number, and each column is one contiguous array. The value
tokens are rows of the same table. The arena of `.foo { color: red }`:

| id | type (`dataTypes`) | parent (`parents`) | first child (`firstChild`) | first token (`firstToken`) | name (`name`) |
|---:|--------------------|-------------------:|---------------------------:|---------------------------:|---------------|
| 1 | StyleSheetNodeType | 0 | 4 | 0 | |
| 2 | ClassSelectorTokenType | 4 | 0 | 0 | |
| 4 | RuleNodeType | 1 | 9 | 2 | `.foo` |
| 7 | Color | 9 | 0 | 0 | |
| 9 | DeclarationNodeType | 4 | 0 | 7 | `color` |

The stylesheet (1) has one child, the rule (4), whose selector is the token 2 and whose first child is the declaration
(9), whose value is the color token 7. The missing ids are rows that the parser used while it worked and released: the
next allocations reuse them.

Reading a property of a node reads one cell: `$arena->getParent(9)` is `parents[9]`, `4`. The id `0` is never
allocated: it means "no node" (no parent, no child, no next sibling).

This layout (a _structure of arrays_) is what makes the parser fast and small:

- **no object per node**: parsing a large stylesheet allocates a few large arrays, not hundreds of thousands of
  objects. A node takes 62 bytes, whatever its type
- **fast traversal**: the values of a column are next to each other in memory, which is what processors read fastest
- **cheap references**: a node id is a plain `int`. It can be stored, compared and used as an array key, and it costs
  nothing to pass around
- **one release**: the whole tree is freed at once with its arena, there is nothing to free node by node
- **the same tree everywhere**: the arena is the one of the Rust parser, read and written in place by PHP, without
  converting the tree to PHP objects and back

It has a few consequences:

- **an id only means something in its arena**: always use it with the arena it comes from (`$result->arena`). To copy a
  node to another arena, use `$arena->import($source, $id)`
- **the arena grows, it does not shrink by itself**: its capacity doubles when it is full (`$arena->getCapacity()`).
  A detached node (`$arena->detach($id)`) leaves the tree but keeps its row, and its id stays valid
- **reclaiming memory changes the ids**: `$arena->compact()` removes the rows of the detached nodes and renumbers the
  others. It returns the new id of every node, by old id (`0` for a removed node): update the ids you keep

```php
use function TBela\CSS\{render, transform};

$result = transform('.a { color: red } .b { margin: 0 } .c { padding: 0 }', ['minify' => false]);
$arena = $result->arena;

$b = $arena->getNextSibling($arena->getFirstChild($result->ast));
$arena->detach($b);

echo $arena->getSelector($b), PHP_EOL; // .b: the node is detached, its id is still valid

$ids = $arena->compact();
$ast = $ids[$result->ast];

var_dump($ids[$b]); // int(0): the node is removed
echo render($arena, $ast)->code; // .a{color:red}.c{padding:0}
```

How the arena grows and how its memory is reclaimed is described in [Arena Memory](./arena.md).

If you prefer objects, `$arena->toObject($id)` returns an object view of a node (`AstArenaNode`): its properties are
read from and written to the arena.

## Arena memory layout

The ast nodes are not PHP objects. They are allocated in an arena (`TBela\CSS\AstArena`) and referenced by their
**node id**, an integer. The node data is stored column-wise (a _structure of arrays_) and is read and written with
the methods of the arena: the type of the node `$n` is `$arena->getType($n)`, its parent is `$arena->getParent($n)`,
etc. The children are stored as doubly linked lists (`$arena->getFirstChild($n)`, `$arena->getLastChild($n)`,
`$arena->getNextSibling($n)`, `$arena->getPreviousSibling($n)`) and the strings (selectors, at-rule names, declaration
names) are interned (`$arena->getName($n)`, `$arena->resolveString($id)`).

Every function that works with ast nodes takes the arena as its first argument and node ids instead of node objects.
Both are returned by `parse()` and `transform()`.

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{parse, render};

$result = parse('.foo { color: red }');
$arena = $result->arena;
$stylesheet = $result->ast; // node id

// the first child of the stylesheet
$rule = $arena->getFirstChild($stylesheet);

var_dump($arena->getType($rule) == EnumToken::RuleNodeType); // true
var_dump($arena->getName($rule)); // '.foo'
var_dump($arena->getSelector($rule)); // '.foo'

$declaration = $arena->getFirstChild($rule);

var_dump($arena->getName($declaration)); // 'color'

// the value tokens are ids too
$token = $arena->getFirstToken($declaration);

var_dump($arena->getType($token) == EnumToken::ColorTokenType); // true
var_dump($arena->str($token)); // 'red'
var_dump($arena->tokens($declaration) == [$token]); // true

echo render($arena, $stylesheet)->code; // .foo{color:red}
```

The value tokens are ids allocated in the same arena: the declaration values, the rule selector tokens and the at-rule
prelude tokens are stored in the _token list_ of the node (`$arena->tokens($n)`). The parser never allocates token
objects: the output of the tokenizer is written directly into the columns of the arena.

An arena is created with `new AstArena()`. The arenas are released at the end of the request.

### Arena columns

Each column is read and written with a method of the arena. The methods of the arena are the methods of the
JavaScript [AstArena](https://tbela99.github.io/css-parser/docs/classes/node.AstArena.html).

| Column            | Read                                                     | Write                                                    | Description |
|-------------------|----------------------------------------------------------|----------------------------------------------------------|-------------|
| `dataTypes`       | `$arena->getType($n)`                                       | `$arena->setType($n, $type)`                                 | node type (`EnumToken`) |
| `parents`         | `$arena->getParent($n)`                                     | tree operations (see below)                              | parent node id, `0` when the node is detached |
| `firstChild`      | `$arena->getFirstChild($n)`, `$arena->children($n)`            | tree operations                                          | first child id, `0` when empty |
| `lastChild`       | `$arena->getLastChild($n)`                                  | tree operations                                          | last child id |
| `nextSibling`     | `$arena->getNextSibling($n)`                                | tree operations                                          | next sibling id, `0` for the last node of the list |
| `previousSibling` | `$arena->getPreviousSibling($n)`                            | tree operations                                          | previous sibling id, `0` for the first node of the list |
| `firstToken`      | `$arena->getFirstToken($n)`, `$arena->tokens($n)`              | `$arena->setTokenList($n, $tokens)`, `$arena->appendToken($n, $token)` | first token id of the token list (declaration values, selector / prelude tokens, function arguments), `0` when empty |
| `lastToken`       | `$arena->getLastToken($n)`                                  | `$arena->appendToken($n, $token)`                            | last token id |
| `name`            | `$arena->getName($n)`, `$arena->getSelector($n)`               | `$arena->setNameString($n, $name)`, `$arena->setSelector($n, $selector)` | rule selector, at-rule name or declaration name |
| `stringValue`     | `$arena->getValue($n)`, `$arena->str($n)`                      | `$arena->setStr($n, $value)`, `$arena->setValueString($n, $value)` | at-rule prelude, comment or token string value (identifier, string, function name, color name, ...) |
| `numericValue`    | `$arena->getNumericValue($n)`                               | `$arena->setNumericValue($n, $value)`                        | numeric value of number, dimension and percentage tokens. The operator of binary expressions |
| `unit`            | `$arena->getUnit($n)`                                       | `$arena->setUnitString($n, $unit)`                           | dimension unit |
| `colorType`       | `$arena->getColorType($n)`                                  | `$arena->setColorType($n, $type)`                            | color type of color tokens (`ColorType`), `ColorType::NONE` until the color is parsed |
| `strings`         | `$arena->resolveString($id)`                                | `$arena->internString($str)`                                | interned strings |
| `flags`           | `$arena->getFlags($n)`, `$arena->getState($n)`                 | `$arena->setFlags($n, $flags)`, `$arena->setState($n, $state)`   | validation state (`EnumAstNodeStatus`) and node flags |
| `errors`          | `$arena->getErrors($n)`                                     |                              | validation errors |
| `spans`           | `$arena->getLocation($n)`, `$arena->getSource($n)`, `$arena->getSpanStart($n)`, `$arena->getSpanEnd($n)` | `$arena->copyLocation($n, $source)` | packed source location |
The tokens and the nodes share the same columns: a token list is a doubly linked list (`$arena->getFirstToken($n)`,
`$arena->getLastToken($n)`, `$arena->getNextSibling($token)`, `$arena->getPreviousSibling($token)`) and the parent of
a token is the node or the token that owns the list (`$arena->getParent($token)`).

### Node types

The root node returned by the parser is always a stylesheet node (`EnumToken::StyleSheetNodeType`). The other node
types are rules (`EnumToken::RuleNodeType`), at-rules (`EnumToken::AtRuleNodeType`), keyframes at-rules
(`EnumToken::KeyframesAtRuleNodeType`), keyframes rules (`EnumToken::KeyframesRuleNodeType`), declarations
(`EnumToken::DeclarationNodeType`) and comments (`EnumToken::CommentNodeType`).

The enums are classes of constants. The name of a value is read with reflection:

```php
use TBela\CSS\EnumToken;

$names = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

echo $names[EnumToken::RuleNodeType]; // RuleNodeType
```

### Reading and writing nodes

| Data                | Read                                      | Write                                  |
|---------------------|-------------------------------------------|----------------------------------------|
| rule selector       | `$arena->getSelector($n)`                    | `$arena->setSelector($n, '.foo,.bar')`    |
| at-rule name        | `$arena->getName($n)`                        | `$arena->setNameString($n, 'media')`      |
| at-rule prelude     | `$arena->getValue($n)`                       | `$arena->setValueString($n, 'screen')`    |
| declaration name    | `$arena->getName($n)`                        | `$arena->setNameString($n, 'width')`      |
| declaration values  | `$arena->tokens($n)`                         | `$arena->setTokens($n, ...$tokens)`        |
| selector / prelude tokens | `$arena->tokens($n)`                   | `$arena->setTokens($n, ...$tokens)`        |
| validation state    | `$arena->getState($n)`                       | `$arena->setState($n, $state)`             |
| validation errors   | `$arena->getErrors($n)`                      |            |
| location            | `$arena->getLocation($n)`                    | `$arena->setLocation($n, $srcId, $sta, $end)` |
The object view of a node, `$arena->toObject($n)`, gives access to the same data by property name (see
[Object views](#object-views)).

### Creating nodes

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\render;

$arena = new AstArena();
$stylesheet = $arena->createStyleSheet();
$rule = $arena->createRule(EnumToken::RuleNodeType, '.foo', null, null, null);
$declaration = $arena->createDeclaration(
    EnumToken::DeclarationNodeType,
    'width',
    [$arena->createToken(EnumToken::LengthTokenType, 3, 'px')],
    null,
    null,
);
$media = $arena->createAtRule(EnumToken::AtRuleNodeType, 'media', 'screen', true, null, null, null);

$arena->appendChildren($stylesheet, $media);
$arena->appendChildren($media, $rule);
$arena->appendChildren($rule, $declaration);

echo render($arena, $stylesheet)->code; // @media screen{.foo{width:3px}}
```

The declarations can also be parsed with `parseDeclarations()`.

### Tree operations

- `$arena->children($n)`: the children ids
- `$arena->childCount($n)`, `$arena->getChildAt($n, $index)`, `$arena->indexOf($n)`
- `$arena->appendChildren($n, ...$nodes)`, `$arena->prependChildren($n, ...$nodes)`, `$arena->setChildren($n, ...$nodes)`
- `$arena->insertBefore($reference, ...$nodes)`, `$arena->insertAfter($reference, ...$nodes)`
- `$arena->replaceChild($n, ...$nodes)`: replace a node in its parent
- `$arena->detach($n)`: remove a node from its parent. the node memory is not reclaimed: node ids are never reused
- `$arena->mark(...$nodes)`: mark nodes to be released or trimmed later
- `$arena->release(?$n, ?$deep)`: detach a node and drop its data (strings, caches, errors). without argument, every marked node is released
- `$arena->trim(?$errors)`: release the marked nodes, then reclaim the memory of the nodes that are not reachable from the root (see `compact()`). the `node` of the errors is updated: pass a variable
- `$arena->recycle($n)`: reuse the id of a detached leaf node that is no longer referenced (the parser recycles the tokens it does not attach to the tree)
- `$arena->clone($n, ?$deep)`: clone a node, its children too when `deep` is true. the clone is detached
- `$arena->appendText($css)`, `$arena->appendFile($file)`: parse css and append its nodes to the stylesheet, see [Usage](./usage.md#appending-css-to-a-stylesheet)
- `$arena->import($otherArena, $n)`: copy a node allocated in another arena
- `$arena->compact(?$errors)`: drop the nodes and tokens that are not reachable from the root and renumber the ids in document order. the `node` of the errors is updated: pass a variable
  The library never compacts the arena by itself: detached nodes and the tokens allocated while rendering stay
  allocated. Call `compact()` to reclaim their memory. The ids obtained before the call are no longer valid
A node is always attached to at most one parent: appending a node to a new parent detaches it from its previous
parent.

```php
use function TBela\CSS\{parse, render};

$result = parse('.foo { color: red } .bar { color: blue }');
$other = parse('html { --base-color: pink }');
$arena = $result->arena;

// the nodes of another arena are copied
$arena->prependChildren($result->ast, $arena->import($other->arena, $other->arena->getFirstChild($other->ast)));

// move the first rule at the end
$arena->appendChildren($result->ast, $arena->getChildAt($result->ast, 1));

echo render($arena, $result->ast)->code;
// html{--base-color:pink}.bar{color:blue}.foo{color:red}
```

### Object views

`$arena->toObject($n)` returns an object view of a node or a token: a `TBela\CSS\AstArenaNode`. The view does not
copy the node: it holds the arena (`$view->getArena()`) and the node id (`$view->getId()`). Its properties read and
write the arena, with the names of the JavaScript plain objects (`typ`, `sel`, `nam`, `val`, `chi`, `tokens`, `unit`,
`kin`, `l`, `r`, `op`, ... and `loc`, `state`, `errors`, `parent`).

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{parse, render};

$result = parse('.foo { color: red; width: 3px }');
$arena = $result->arena;
$rule = $arena->toObject($arena->getFirstChild($result->ast));

echo $rule->sel, PHP_EOL; // .foo
echo implode(', ', array_map(fn ($node) => $node->nam, $rule->chi)), PHP_EOL; // color, width

[$color, $width] = $rule->chi;

// the properties write the arena
$color->nam = 'background-color';
// the values can be node ids, views or arrays
$width->val = [['typ' => EnumToken::LengthTokenType, 'val' => 5, 'unit' => 'px']];

echo render($arena, $result->ast)->code, PHP_EOL; // .foo{background-color:red;width:5px}
var_dump($color->getId() == $arena->getFirstChild($rule->getId())); // true
```

- the nodes and the tokens (children, value tokens, fields) are returned as new views in an array. The arrays are
  copies: assign the property to modify the arena (`$rule->chi = [...$rule->chi, $declaration]`). Assign the
  properties of a view through a variable (`$rule = $ast->chi[0]; $rule->sel = 'a';`): PHP gives a notice for
  `$ast->chi[0]->sel = 'a'`, the node is still changed,
- two views of the same node are different objects: compare their ids (`getId()`),
- `$arena->fromObject($object)` imports an object: importing a view of the same arena is a noop (the node id is
  returned, nothing is copied), a view of another arena is copied, an array tree is allocated in the arena. The
  visitors can return views, arrays or node ids,
- `$arena->toPlainObject($n)`, `$view->toJson()` and `json_encode($view)` return a deep copy as arrays, `var_dump()`
  and `print_r()` print it.

The extension itself only works with node ids: the views are created on demand.

## Tokens

The tokens are ids allocated in the arena. The type of a token is `$arena->getType($t)`, its string value (identifier,
string, function name, color name, ...) is `$arena->str($t)`, its numeric value `$arena->getNumericValue($t)` and its
unit `$arena->getUnit($t)`.

```php
use TBela\CSS\{EnumToken, TokenField};
use function TBela\CSS\{parse, renderValue};

$result = parse('.foo { width: calc(1px + 2px) }', ['minify' => false]);
$arena = $result->arena;
$declaration = $arena->getFirstChild($arena->getFirstChild($result->ast));
$calc = $arena->getFirstToken($declaration);

var_dump($arena->getType($calc) == EnumToken::MathFunctionTokenType); // true
var_dump($arena->str($calc)); // 'calc'

// the function arguments are the token list of the function token
$expression = $arena->getFirstToken($calc);

var_dump($arena->getType($expression) == EnumToken::BinaryExpressionTokenType); // true
var_dump($arena->getNumericValue($expression) == EnumToken::Add); // true: the operator of a binary expression
var_dump($arena->getNumericValue($arena->field($expression, TokenField::L))); // 1
var_dump($arena->getUnit($arena->field($expression, TokenField::R))); // 'px'

echo renderValue($arena, $calc), PHP_EOL; // calc(1px + 2px)
echo json_encode($arena->toPlainObject($calc)), PHP_EOL; // {"typ":106,"val":"calc","chi":[{"typ":57,"op":61,"l":{...},"r":{...}}]}
var_dump($arena->toObject($expression)->l->val); // 1
```

`parseString()` parses a css value into tokens allocated in the given arena (or in a new arena when it is `null`): it
returns the arena, the token ids and the parse errors (`['arena' => ..., 'tokens' => [...], 'errors' => [...]]`):

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\parseString;

$arena = new AstArena();
['tokens' => $tokens] = parseString($arena, 'linear-gradient(to bottom, white, black) red');
$names = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

echo implode(', ', array_map(fn ($t) => $names[$arena->getType($t)], $tokens)), PHP_EOL;
echo json_encode(array_map(fn ($t) => $arena->str($t), $arena->tokens($tokens[0]))), PHP_EOL;
```

Output:

```text
ImageFunc, Whitespace, Color
["to","","bottom","","white","","black"]
```

| Token data            | Read                                         | Write                                         |
|-----------------------|----------------------------------------------|-----------------------------------------------|
| type                  | `$arena->getType($t)`                           | `$arena->setType($t, EnumToken::IdenTokenType)`   |
| string value          | `$arena->str($t)`, `$arena->getValue($t)`          | `$arena->setStr($t, 'red')`                      |
| numeric value         | `$arena->getNumericValue($t)`                   | `$arena->setNumericValue($t, 3)`                 |
| unit                  | `$arena->getUnit($t)`                           | `$arena->setUnitString($t, 'px')`                |
| color type            | `$arena->getColorType($t)`                      | `$arena->setColorType($t, ColorType::HEX)`        |
| children (`chi`)      | `$arena->tokens($t)`                            | `$arena->setTokens($t, ...$tokens)`, `$arena->appendTokens($t, ...$tokens)` |
| structured fields     | `$arena->field($t, TokenField::L)`, `$arena->fieldTokens($t, TokenField::R)` | `$arena->setField($t, TokenField::L, ...$tokens)` |
| fraction value        | `$arena->hasFraction($t)`, `$arena->getFraction($t)` | `$arena->setFraction($t, $fraction)`            |
| location              | `$arena->getLocation($t)`                       | `$arena->copyLocation($t, $source)`               |
The tokens are created with `$arena->createToken($typ, $value, $unit)`, `$arena->createColor($name, $kin, $tokens)`,
`$arena->createFunction($typ, $name, $tokens)`, `$arena->createList($typ, $tokens)`,
`$arena->createBinaryExpression($op, $l, $r)` and `$arena->createFraction($l, $r)`.

A token belongs to at most one token list: `$arena->take($t)` returns the token itself when it is detached and a deep
clone otherwise. `$arena->replaceToken($t, ...$tokens)` replaces a token in its list.

## Ast node values

### Rule value

The selector of a rule is parsed into the selector tokens (`$arena->tokens($n)`, token ids). `$arena->getSelector($n)`
is the string representation of the selector. Modifying the selector does not affect the selector tokens, and the
changes of the selector tokens do not update the selector.

```php
use TBela\CSS\AstArena;
use function TBela\CSS\{parseDeclarations, transform};

$css = <<<'CSS'
.foo {
        height: calc(100px * 2/ 15);
}
CSS;

$result = transform($css, [
    'visitor' => [
        'Rule' => function (AstArena $arena, int $node): int {
            $arena->setSelector($node, '.foo,.bar,.fubar');

            // parse the declarations in the same arena
            $arena->appendChildren($node, ...parseDeclarations($arena, 'width: 3px')['nodes']);
            return $node;
        },
    ],
]);

echo $result->code;
```

Output:

```css
.foo,.bar,.fubar{height:calc(40px/3);width:3px}
```

### At-rule value

The prelude of an at-rule is parsed into the prelude tokens (`$arena->tokens($n)`, token ids). `$arena->getValue($n)`
is the string representation of the prelude. Modifying the prelude string does not affect the prelude tokens, and the
changes of the prelude tokens do not update the prelude string.

```php
use TBela\CSS\AstArena;
use function TBela\CSS\transform;

$css = <<<'CSS'
@media screen {

    .foo {

            height: calc(100px * 2/ 15);
    }
}
CSS;

$result = transform($css, [
    'visitor' => [
        'AtRule' => [
            'media' => function (AstArena $arena, int $node): int {
                $arena->setValueString($node, 'all');
                return $node;
            },
        ],
    ],
]);

echo $result->code;
```

Output:

```css
.foo{height:calc(40px/3)}
```

### Declaration value

`$arena->getName($n)` is the name of the declaration, `$arena->tokens($n)` the token ids of its value.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$css = <<<'CSS'
.foo {
    height: calc(100px * 2/ 15);
}
.selector {
color: lch(from peru calc(l * 0.8) calc(c * 0.7) calc(h + 180))
}
CSS;

$result = transform($css, [
    'visitor' => [
        'Declaration' => [
            // called only for the height declarations
            'height' => fn (AstArena $arena, int $node): array => [
                $node,
                $arena->createDeclaration(EnumToken::DeclarationNodeType, 'width', [
                    $arena->createToken(EnumToken::LengthTokenType, 3, 'px'),
                ], null, null),
            ],
        ],
    ],
]);

echo $result->code;
```

Output:

```css
.foo{height:calc(40px/3);width:3px}.selector{color:#0880b0}
```

## Ast traversal

The traversal and search functions are methods of the arena. They return node ids, and their callbacks (filters,
matchers) are called with the arena and the node id: the other properties of the node (parent, type, name, ...) are
read from the arena.

### $arena->walk()

`$arena->walk($node, $filter = null, $reverse = false)` returns an iterator (`TBela\CSS\Walker`) of the node and its
descendants, in document order.

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\parse;

$css = <<<'CSS'
body { color:    color(from var(--base-color) display-p3 r calc(g + 0.24) calc(b + 0.15)); }

html,
body {
    line-height: 1.474;
}

.ruler {

    height: 10px;
}
CSS;

$result = parse($css);
$arena = $result->arena;
$names = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

foreach ($arena->walk($result->ast) as $node) {
    // the parent is 0 for the stylesheet
    echo $names[$arena->getType($node)], ' ', $arena->getParent($node), PHP_EOL;
}
```

Output:

```text
StyleSheetNodeType 0
RuleNodeType 1
DeclarationNodeType 4
RuleNodeType 1
DeclarationNodeType 28
RuleNodeType 1
DeclarationNodeType 32
```

The traversal is controlled by a filter, called with the arena and the node id. The filter returns a
`WalkerOptionEnum` value (or `null`). The children of a node are read when the next node is requested: the current
node can be modified or detached.

```php
use TBela\CSS\{AstArena, EnumToken, WalkerOptionEnum};
use function TBela\CSS\transform;

$css = <<<'CSS'
body { color:    color(from var(--base-color) display-p3 r calc(g + 0.24) calc(b + 0.15)); }

html,
body {
    line-height: 1.474;
}

.ruler {

    height: 10px;
}
CSS;

$filter = function (AstArena $arena, int $node): ?int {
    if ($arena->getType($node) == EnumToken::RuleNodeType && str_contains($arena->getSelector($node), 'html')) {
        // skip the children of the current node
        return WalkerOptionEnum::IgnoreChildren;
    }

    return null;
};

$result = transform($css);
$arena = $result->arena;
$names = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

foreach ($arena->walk($result->ast, $filter) as $node) {
    echo $names[$arena->getType($node)], PHP_EOL;
}
```

Output:

```text
StyleSheetNodeType
RuleNodeType
DeclarationNodeType
RuleNodeType
RuleNodeType
DeclarationNodeType
```

The second argument can also be an array of options:

| option | default | effect |
|--------|---------|--------|
| `filter` | `null` | the filter |
| `reverse` | `false` | walk the children from the last one to the first one |
| `children` | `true` | walk the children of the nodes |
| `attributes` | `false` | walk the value tokens of the nodes too, after their children |

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\parse;

$result = parse('.ruler { height: 10px }');
$arena = $result->arena;
$names = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

foreach ($arena->walk($result->ast, ['attributes' => true]) as $node) {
    echo $names[$arena->getType($node)], PHP_EOL;
}
```

Output:

```text
StyleSheetNodeType
RuleNodeType
DeclarationNodeType
Length
ClassSelectorTokenType
```

An exception thrown by a filter ends the walk and is thrown by the loop. A walker cannot be rewound once it has started:
call `walk()` again to traverse the tree again.

### $arena->walkValues()

`$arena->walkValues($tokens, $filter = null, $reverse = false)` traverses the value tokens and their descendants
(function arguments, structured token fields, ...): each token can be inspected or modified during the traversal.
`$tokens` is an array of token ids, or a node id: its value tokens are walked. The parent of a token is
`$arena->getValueParent($token)`, the node that owns it `$arena->getValueOwner($token)`.

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\transform;

$css = <<<'CSS'
body { color:    color(from var(--base-color) display-p3 r calc(g + 0.24) calc(b + 0.15)); }
CSS;

$result = transform($css);
$arena = $result->arena;
$declaration = $arena->getFirstChild($arena->getFirstChild($result->ast));
$names = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

// walk the value tokens of the declaration in reverse order
foreach ($arena->walkValues($declaration, null, true) as $value) {
    echo json_encode([$names[$arena->getType($value)], $arena->getValue($value) ?: $arena->getNumericValue($value)]), PHP_EOL;
}
```

Output:

```text
["Color","color"]
["MathFunctionTokenType","calc"]
["Number",0.15]
["Add",0]
["Iden","b"]
["Whitespace",0]
["MathFunctionTokenType","calc"]
["Number",0.24]
["Add",0]
["Iden","g"]
["Whitespace",0]
["Iden","r"]
["Whitespace",0]
["Iden","display-p3"]
["Whitespace",0]
["WildCardFunctionTokenType","var"]
["DashedIden","--base-color"]
["Whitespace",0]
["Iden","from"]
```

The filter is called with the arena, the token id and the event (`WalkerEvent`). It can be restricted to some token
types and events. This one prints every math function of a declaration, the nested ones included:

```php
use TBela\CSS\{AstArena, EnumToken, WalkerEvent};
use function TBela\CSS\transform;

$css = <<<'CSS'
.foo {
  width: calc(100% - max(2px, min(3vw, 4rem)) - clamp(1rem, 2.5vw, abs(-3rem)) * round(up, 1.6, 0.5)
    + hypot(3px, 4px) * sin(30deg) / pow(2, sqrt(4)) + mod(7px, 3px) + exp(log(2)) * 1px + sign(-1) * rem(9px, 4px));
}
CSS;

$result = transform($css, ['minify' => false]);
$arena = $result->arena;
$declaration = $arena->getFirstChild($arena->getFirstChild($result->ast));

$walker = $arena->walkValues($declaration, [
    'event' => WalkerEvent::Enter,
    'type' => EnumToken::MathFunctionTokenType,
    'fn' => function (AstArena $arena, int $token, int $event): ?int {
        echo $arena->getValue($token), PHP_EOL;
        // null: walk the arguments too
        return null;
    },
]);

foreach ($walker as $value) {
    // ...
}
```

Output:

```text
calc
max
min
clamp
abs
round
hypot
sin
pow
sqrt
mod
exp
log
sign
rem
```

Returning `WalkerOptionEnum::IgnoreChildren` instead of `null` skips the arguments of the function: only `calc` would
be printed. The `WalkerEvent::Leave` event of a token is sent when the walker moves to the next token, before its
arguments are walked: with `WalkerEvent::Enter | WalkerEvent::Leave`, `calc` is left before `max` is entered.

### $arena->find()

Search the AST and return the first node that matches a callback, or `null`.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$css = <<<'CSS'
button {
  aspect-ratio: 1;
  width: if(media(any-pointer: fine): 30px; else: 44px);
}
CSS;

$matcher = fn (AstArena $arena, int $node) => $arena->getType($node) == EnumToken::DeclarationNodeType && $arena->getName($node) == 'aspect-ratio';

$result = transform($css);
$node = $result->arena->find($result->ast, $matcher);

echo $result->arena->getName($node); // aspect-ratio
```

### $arena->findByValue()

Search the AST through the value tokens of the nodes: return the first node that has a matching value token, and the
token (`['node' => ..., 'value' => ...]`), or `null`.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$css = <<<'CSS'
button {
  aspect-ratio: 1;
  width: if(media(any-pointer: fine): 30px; else: 44px);
}
CSS;

$result = transform($css);
$arena = $result->arena;

// the declaration that contains the length token '30px'
$matcher = fn (AstArena $arena, int $value) => $arena->getType($value) == EnumToken::LengthTokenType
    && $arena->getNumericValue($value) == 30 && $arena->getUnit($value) == 'px';

['node' => $node, 'value' => $value] = $arena->findByValue($result->ast, $matcher);

echo $arena->getName($node), ' ', var_export($arena->getValueOwner($value) == $node, true); // width true
```

### $arena->findAll()

Search the AST and return all the nodes that match a callback.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$css = <<<'CSS'
button {
  aspect-ratio: 1;
  width: if(media(any-pointer: fine): 30px; else: 44px);
}
CSS;

$matcher = fn (AstArena $arena, int $node) => $arena->getType($node) == EnumToken::DeclarationNodeType;

$result = transform($css);
$nodes = $result->arena->findAll($result->ast, $matcher);

echo count($nodes); // 2
```

### $arena->findLast()

Search the AST and return the last node that matches a callback.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$css = <<<'CSS'
button {
  aspect-ratio: 1;
  width: if(media(any-pointer: fine): 30px; else: 44px);
}
CSS;

$matcher = fn (AstArena $arena, int $node) => $arena->getType($node) == EnumToken::DeclarationNodeType;

$result = transform($css);
$node = $result->arena->findLast($result->ast, $matcher);

echo $result->arena->getName($node); // width
```

### $arena->findValue()

Find the value token of a node (or of a token and its descendants) that matches a callback.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\{renderValue, transform};

$css = <<<'CSS'
button {
  aspect-ratio: 1;
  width: if(media(any-pointer: fine): 30px; else: 44px);
}
CSS;

$result = transform($css);
$arena = $result->arena;

$matcher = fn (AstArena $arena, int $value) => $arena->getType($value) == EnumToken::LengthTokenType
    && $arena->getNumericValue($value) == 30 && $arena->getUnit($value) == 'px';

// button -> width
$declaration = $arena->getChildAt($arena->getFirstChild($result->ast), 1);
$token = $arena->findValue($declaration, $matcher);

echo renderValue($arena, $token); // 30px
```

### $arena->expand()

`$arena->expand($node)` expands the css nesting rules of a stylesheet, a rule or an at-rule in place. It is called by
the parser and the renderer with `Features::EXPAND_NESTING_RULES` in the `features` option.

```php
use function TBela\CSS\{parse, render};

$result = parse('.foo { color: red; .bar & { color: blue } }', ['minify' => false]);

$result->arena->expand($result->ast);
echo render($result->arena, $result->ast)->code; // .foo{color:red}.bar .foo{color:blue}
```
