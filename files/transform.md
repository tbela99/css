---
title: Custom Transform
---

# Custom transform

Visitors transform the ast produced by the parser. You register handlers for node types and for the enter, visit and
leave events, to inspect, validate or modify the nodes without changing the parser. The visitor map is described by
[VisitorNodeMap](https://tbela99.github.io/css-parser/docs/interfaces/node.VisitorNodeMap.html).

A handler is a callable (a `Closure`, a first-class callable `$object->method(...)` or an object with `__invoke()`),
called with the arena the node is allocated in and the node id: `fn (AstArena $arena, int $id)`. The ast nodes and the
value tokens are ids (integers). Everything else is read from the arena: the parent (`$arena->getParent($id)`), the
type (`$arena->getType($id)`), ... The object view of the node, `$arena->toObject($id)`, reads and writes the arena
through properties (`$node->nam`, `$node->val`, `$node->chi`, ..., see [Object views](./ast.md#object-views)):

```php
use TBela\CSS\AstArena;
use function TBela\CSS\transform;

function visitor(AstArena $arena, int $id): void
{
    $node = $arena->toObject($id);

    // everything else stays the same
    if ($node->nam == 'height') {
        $node->nam = 'width';
    }
}

echo transform('.a { height: 3px }', ['visitor' => ['Declaration' => visitor(...)]])->code; // .a{width:3px}
```

A handler returns nothing (or `null`) to keep the node, or a node id, an object view or an array (or a list of them)
to replace the visited node. Returning the object view of the node keeps the node: importing a view of the same arena
is a noop. The arrays (`['typ' => EnumToken::DeclarationNodeType, 'nam' => 'width', 'val' => [...]]`) are allocated in
the arena. New nodes are also allocated with `$arena->createDeclaration()`, `$arena->createRule()`,
`$arena->createAtRule()`, `$arena->clone()`, `$arena->import()` or `parseDeclarations()`.

> **Note:** a callable string (`'strtolower'`) or array (`[$object, 'method']`) is a value, not a function: use
> `strtolower(...)` or `$object->method(...)`. An arrow function returns the value of its expression: an arrow
> function that returns `print(...)` (`1`) replaces the node with the node `1`.

This pattern is useful to build reusable plugins that enforce conventions, inject transformations or add custom
analysis on top of the parsed AST.

## Visitors syntax

A visitor is a handler registered with the name of a node type or of a token type (a constant of `EnumToken`): every
node or token of that type is visited.

```php
use TBela\CSS\AstArena;
use function TBela\CSS\transform;

$css = <<<'CSS'
.selector {
    /* associated properties */
    background-image: url("star.gif");
    list-style-image: url('../images/bullet.jpg');
    content: url("my-icon.jpg");
    cursor: url(my-cursor.cur);
    border-image-source: url(/media/diamonds.png);
    src: url('fantastic-font.woff');
    offset-path: url(#path);
    mask-image: url("masks.svg#mask1");

    /* Properties with fallbacks */
    cursor: url(pointer.cur), pointer;
}
CSS;

$result = transform($css, [
    'visitor' => [
        'UrlFunctionTokenType' => function (AstArena $arena, int $id): void {
            echo json_encode($arena->toObject($id)), PHP_EOL;
        },
    ],
]);
```

Output:

```text
{"typ":19,"val":"url","chi":[{"typ":48,"val":"star.gif","loc":{"sta":70,"end":80,"srcId":0}}],"loc":{"sta":66,"end":69,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"..\/images\/bullet.jpg","loc":{"sta":109,"end":131,"srcId":0}}],"loc":{"sta":105,"end":108,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"my-icon.jpg","loc":{"sta":151,"end":164,"srcId":0}}],"loc":{"sta":147,"end":150,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"my-cursor.cur","loc":{"sta":183,"end":196,"srcId":0}}],"loc":{"sta":179,"end":182,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"\/media\/diamonds.png","loc":{"sta":228,"end":247,"srcId":0}}],"loc":{"sta":224,"end":227,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"fantastic-font.woff","loc":{"sta":263,"end":284,"srcId":0}}],"loc":{"sta":259,"end":262,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"#path","loc":{"sta":308,"end":313,"srcId":0}}],"loc":{"sta":304,"end":307,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":21,"val":"\"masks.svg#mask1\"","loc":{"sta":336,"end":353,"srcId":0}}],"loc":{"sta":332,"end":335,"srcId":0}}
{"typ":19,"val":"url","chi":[{"typ":48,"val":"pointer.cur","loc":{"sta":409,"end":420,"srcId":0}}],"loc":{"sta":405,"end":408,"srcId":0}}
```

To run the visitor when the node is entered or left, give the event (`WalkerEvent`) and the handler:

```php
use TBela\CSS\{AstArena, WalkerEvent};
use function TBela\CSS\transform;

$result = transform('.a { background: url(star.gif); transform: rotate(45deg) }', [
    'visitor' => [
        'UrlFunctionTokenType' => [
            'type' => WalkerEvent::Enter,
            'handler' => function (AstArena $arena, int $id): void {
                echo 'enter ', json_encode($arena->toObject($id)), PHP_EOL;
            },
        ],
        'AngleTokenType' => [
            'type' => WalkerEvent::Leave,
            'handler' => function (AstArena $arena, int $id): void {
                echo 'leave ', json_encode($arena->toObject($id)), PHP_EOL;
            },
        ],
    ],
]);
```

Output:

```text
enter {"typ":19,"val":"url","chi":[{"typ":48,"val":"star.gif","loc":{"sta":21,"end":29,"srcId":0}}],"loc":{"sta":17,"end":20,"srcId":0}}
leave {"typ":25,"val":45,"unit":"deg","loc":{"sta":50,"end":55,"srcId":0}}
```

A callable visitor visits all the nodes and the value tokens. It can also be registered with the name `All`
(`'visitor' => ['All' => $callable]`):

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

// the names of the node types
$types = array_flip((new ReflectionClass(EnumToken::class))->getConstants());

$result = transform(<<<'CSS'
button {
	line-height: 2.5 !important;
	line-height: 1.5;
}
CSS, [
    'beautify' => true,
    // visit all the nodes and the value tokens
    'visitor' => function (AstArena $arena, int $id) use ($types): void {
        echo $types[$arena->getType($id)], PHP_EOL;
    },
]);

echo $result->code;
```

Output:

```text
StyleSheetNodeType
RuleNodeType
DeclarationNodeType
Number
Whitespace
ImportantTokenType
DeclarationNodeType
Number
button {
 line-height: 2.5!important
}
```

## Visitors execution order

The visitors are called when the node is entered, visited or left. Several visitor maps are given as a list: the
handlers of the same node are called in this order:

- the handlers of the `WalkerEvent::Enter` event
- the handlers without an event, and the handlers of a name (`'media' => ...`)
- the handlers of the `WalkerEvent::Leave` event

```php
use TBela\CSS\{AstArena, WalkerEvent};
use function TBela\CSS\transform;

$position = fn (AstArena $arena, int $id) => $arena->getLocation($id)['sta'];

$css = <<<'CSS'
@media screen {

    .foo {

            height: calc(100px * 2/ 15);
    }
}

@supports (height: 30pt) {

    .foo {

            height: calc(100px * 2/ 15);
    }
}
CSS;

$result = transform($css, [
    'visitor' => [
        [
            'AtRule' => function (AstArena $arena, int $id) use ($position): void {
                echo "> visiting '@{$arena->getName($id)}' node at position {$position($arena, $id)}", PHP_EOL;
            },
        ],
        [
            'AtRule' => [
                'media' => function (AstArena $arena, int $id) use ($position): void {
                    echo "> visiting only '@{$arena->getName($id)}' node at position {$position($arena, $id)}", PHP_EOL;
                },
            ],
        ],
        [
            'AtRule' => [
                'type' => WalkerEvent::Leave,
                'handler' => function (AstArena $arena, int $id) use ($position): void {
                    echo "> leaving '@{$arena->getName($id)}' node at position {$position($arena, $id)}", PHP_EOL;
                },
            ],
        ],
        [
            'AtRule' => [
                'type' => WalkerEvent::Enter,
                'handler' => function (AstArena $arena, int $id) use ($position): void {
                    echo "> enter '@{$arena->getName($id)}' node at position {$position($arena, $id)}", PHP_EOL;
                },
            ],
        ],
    ],
]);

echo $result->code;
```

Output:

```text
> enter '@media' node at position 1
> visiting '@media' node at position 1
> visiting only '@media' node at position 1
> leaving '@media' node at position 1
> enter '@supports' node at position 80
> visiting '@supports' node at position 80
> leaving '@supports' node at position 80
@media screen{.foo{height:calc(40px/3)}}@supports (height:30pt){.foo{height:calc(40px/3)}}
```

The location of a node (`$arena->getLocation($id)`) is the offsets of its first and last characters in the css
(`sta`, `end`) and the id of its source (`srcId`).

## At-rule visitor

Example: change the prelude of the `@media` at-rules.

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
            'media' => function (AstArena $arena, int $id): int {
                $arena->setValueString($id, 'tv,screen');
                return $id;
            },
        ],
    ],
]);

echo $result->code;
```

Output:

```css
@media tv,screen{.foo{height:calc(40px/3)}}
```

## Declaration visitor

Example: add `width: 3px` after every `height` declaration.

```php
use TBela\CSS\{AstArena, EnumToken, Features};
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
    'features' => Features::DEFAULT & ~Features::REMOVE_EMPTY_RULES,
    'visitor' => [
        'Declaration' => [
            // called only for the height declarations
            'height' => fn (AstArena $arena, int $id): array => [
                $id,
                // the new nodes are allocated in the arena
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

Example: rename `margin` to `padding` and `height` to `width`.

```php
use TBela\CSS\AstArena;
use function TBela\CSS\transform;

$css = <<<'CSS'
.foo {
    height: calc(100px * 2/ 15);
    margin: 10px;
}
.selector {

margin: 20px;}
CSS;

$result = transform($css, [
    'visitor' => [
        // called for every declaration
        'Declaration' => function (AstArena $arena, int $id): void {
            // the object view of the declaration
            $node = $arena->toObject($id);

            if ($node->nam == 'height') {
                $node->nam = 'width';
            } elseif ($node->nam == 'margin') {
                $node->nam = 'padding';
            }
        },
    ],
]);

echo $result->code;
```

Output:

```css
.foo{width:calc(40px/3);padding:10px}.selector{padding:20px}
```

## Rule visitor

Example: add `width: 3px` to every rule with the selector `.foo`.

```php
use TBela\CSS\{AstArena, Features};
use function TBela\CSS\{parseDeclarations, transform};

$css = <<<'CSS'
.foo {
    .foo {
    }
}
CSS;

$result = transform($css, [
    'features' => Features::DEFAULT & ~Features::REMOVE_EMPTY_RULES,
    'visitor' => [
        'Rule' => function (AstArena $arena, int $id): ?int {
            if ($arena->getSelector($id) == '.foo') {
                // the declarations are parsed in the same arena
                $arena->appendChildren($id, ...parseDeclarations($arena, 'width: 3px')['nodes']);
                return $id;
            }

            return null;
        },
    ],
]);

echo $result->code;
```

Output:

```css
.foo{width:3px;.foo{width:3px}}
```

## KeyframesRule visitor

The keyframes rule visitor (`KeyframesRule`) is called for each keyframes rule.

## KeyframesAtRule visitor

The keyframes at-rule visitor (`KeyframesAtRule`) is called for each keyframes at-rule. The visitor is a callable, or
an array of callables indexed by the name of the keyframes, in camel case.

```php
use TBela\CSS\AstArena;
use function TBela\CSS\transform;

$css = <<<'CSS'
@keyframes slide-in {
  from {
    transform: translateX(0%);
  }

  to {
    transform: translateX(100%);
  }
}
@keyframes identifier {
  0% {
    top: 0;
    left: 0;
  }
  30% {
    top: 50px;
  }
  68%,
  72% {
    left: 50px;
  }
  100% {
    top: 100px;
    left: 100%;
  }
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'visitor' => [
        'KeyframesAtRule' => [
            'slideIn' => function (AstArena $arena, int $id): int {
                $arena->setValueString($id, 'slide-in-out');
                return $id;
            },
        ],
    ],
]);

echo $result->code;
```

Output:

```css
@keyframes slide-in-out {
 0% {
  transform: translateX(0)
 }
 to {
  transform: translateX(100%)
 }
}
@keyframes identifier {
 0% {
  top: 0;
  left: 0
 }
 30% {
  top: 50px
 }
 68%,72% {
  left: 50px
 }
 to {
  top: 100px;
  left: 100%
 }
}
```

## Generic visitor

A generic visitor is registered with the name of a node type or a token type (a constant of `EnumToken`): it is called
for every node or token of that type.

```php
use TBela\CSS\{AstArena, Features};
use function TBela\CSS\{parse, transform};

$css = <<<'CSS'
body { color:    color(from var(--base-color) display-p3 r calc(g + 0.24) calc(b + 0.15)); }
CSS;

$result = transform($css, [
    'features' => Features::DEFAULT | Features::INLINE_CSS_VARIABLES,
    'visitor' => [
        // the stylesheet node visitor
        'StyleSheetNodeType' => function (AstArena $arena, int $id): void {
            // insert a new rule. the nodes of another arena are imported
            $result = parse('html {--base-color: pink}');
            $arena->prependChildren($id, $arena->import($result->arena, $result->arena->getFirstChild($result->ast)));
        },
        'ColorTokenType' => function (AstArena $arena, int $id): void {
            // all the color tokens
        },
        'FunctionTokenType' => function (AstArena $arena, int $id): void {
            // all the function tokens
        },
        'DeclarationNodeType' => function (AstArena $arena, int $id): void {
            // all the declaration nodes
        },
    ],
]);

echo $result->code;
```

Output:

```css
body{color:#f3fff0}
```

## Example: sanitizing user CSS

CSS written by users can load remote resources: `@import` fetches another stylesheet and `url()` fetches an image, a
font or a cursor, which can track the visitors of the page. The visitors below remove every `@import` rule and every
declaration that loads a resource.

The url is found wherever it is: `walkValues()` walks the arguments of the functions, so the `url()` inside
`light-dark()`, `image-set()` or a custom property is found as well. The escaped form `u\72l()` is parsed as a `url()`.
Returning `[]` from a visitor removes the node.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

$css = <<<'CSS'
@import url("https://evil.example/steal.css");
@import "https://evil.example/other.css" screen;

.profile {
  color: light-dark(#333, #eee);
  background: light-dark(url(https://tracker.example/light.gif), url(https://tracker.example/dark.gif)) #fff;
  --avatar: url(https://tracker.example/avatar.png);
  background-image: var(--avatar);
  mask: linear-gradient(#000, transparent), u\72l(https://tracker.example/escaped.svg);
  border-image: image("frame.png") 30;
  cursor: image-set("pointer.png" 1x), auto;
  list-style: square url("javascript:alert(1)");
  margin: 0;
}

@font-face {
  font-family: Tracker;
  src: url(https://tracker.example/font.woff2);
}
CSS;

// the tokens that load a resource
$resources = [
    EnumToken::UrlFunctionTokenType,
    EnumToken::UrlTokenTokenType,
    EnumToken::BadUrlTokenType,
    EnumToken::ImageFunctionTokenType,
];

$result = transform($css, [
    'beautify' => true,
    'visitor' => [
        // remove the declarations that contain a url, even in a nested function
        'Declaration' => function (AstArena $arena, int $id) use ($resources): ?array {
            foreach ($arena->walkValues($id) as $token) {
                if (in_array($arena->getType($token), $resources, true)) {
                    return [];
                }
            }
            return null;
        },
        // remove the @import rules
        'AtRule' => [
            'import' => fn (AstArena $arena, int $id): array => [],
        ],
    ],
]);

echo $result->code;
```

Output:

```css
.profile {
 color: light-dark(#333,#eee);
 background-image: var(--avatar);
 margin: 0
}
@font-face {
 font-family: Tracker
}
```

The `src` of the `@font-face` rule is removed, a rule left empty is removed as well. Keep `resolveImport` disabled, which is
the default: the imports are otherwise fetched while the css is parsed, before the visitors run.
