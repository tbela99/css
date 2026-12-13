---
title: Utility Functions
---

# Color manipulation

```php
use TBela\CSS\{AstArena, ColorType};
use function TBela\CSS\{convertColor, isOkLabClose, okLabDistance, parseString, renderValue};

// the tokens are allocated in an arena
$arena = new AstArena();
$color = parseString($arena, 'color-mix(red, green)')['tokens'][0];

// the arguments of the color function
$components = $arena->tokens($color);
// do something with the color components ...

// convert to the srgb color space. the converted color is a new token allocated in the arena
$srgbColor = convertColor($arena, $color, ColorType::SRGB);

// render a value token
echo renderValue($arena, $srgbColor, ['convertColor' => false]), PHP_EOL;

// the distance of the colors
$distance = okLabDistance($arena, $color, $srgbColor);

// are the colors visually close?
var_dump(isOkLabClose($arena, $color, $srgbColor));
```

Output:

```text
color(srgb .651595 .41238 .000819)
bool(true)
```

# Ast utility functions

## $arena->clone()

Clone an ast node. The clone is allocated in the same arena, detached, and returned as a node id. The children are
cloned too when `$deep` is `true`.

```php
use function TBela\CSS\{parse, render};

$result = parse('.ruler { height: 10px }');

// deep clone
$clone = $result->arena->clone($result->ast, true);

echo render($result->arena, $clone)->code; // .ruler{height:10px}
```

## Replacing AST nodes

`$arena->replaceChild()` replaces an AST node in its parent with one or more node ids.

```php
use function TBela\CSS\{parse, render};

$result = parse('.foo { color: red } .bar { color: blue }');
$arena = $result->arena;
[$foo, $bar] = $arena->children($result->ast);

$arena->replaceChild($foo, $arena->clone($bar, true));

echo render($arena, $result->ast)->code; // .bar{color:blue}.bar{color:blue}
```

## Replacing value tokens

`$arena->replaceToken($target, ...$replacement)` replaces a value token in its token list with one or more token ids.

```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{parse, render};

$result = parse('.foo { width: calc(1px + 2px) }');
$arena = $result->arena;
$declaration = $arena->getFirstChild($arena->getFirstChild($result->ast));

// replace the first value token
$arena->replaceToken($arena->getFirstToken($declaration), $arena->createToken(EnumToken::LengthTokenType, 3, 'px'));

echo render($arena, $result->ast)->code; // .foo{width:3px}
```

# CSS parsing utility functions

The extension provides functions that parse parts of a stylesheet.

## Parsing CSS values

`parseString()` parses a CSS value. The tokens are allocated in the arena given as the first argument, or in a new
arena when it is `null`. It returns the arena, the token ids and the parse errors
(`['arena' => ..., 'tokens' => [...], 'errors' => [...]]`).

```php
use function TBela\CSS\parseString;

['arena' => $arena, 'tokens' => $values] = parseString(null, 'linear-gradient(to bottom, white, black) color-mix(red, green)');

echo json_encode($arena->toObject($values[0])), PHP_EOL; // the image function
echo json_encode($arena->toObject($values[2])), PHP_EOL; // the color function
```

## Parsing CSS declarations

`parseDeclarations()` parses a list of declarations. The declarations are allocated in the arena given as the first
argument (`parseDeclarations($arena, $css)`), or in a new arena (`parseDeclarations($css)`): it returns the arena and
the node ids (`['arena' => ..., 'nodes' => [...]]`). The order of the versions 2.4, `parseDeclarations($css, $arena)`,
is still accepted.

```php
use function TBela\CSS\parseDeclarations;

['arena' => $arena, 'nodes' => $nodes] = parseDeclarations('width: 2px; background: linear-gradient(to bottom, white, black) color-mix(red, green)');

echo $arena->toObject($nodes[0])->nam, PHP_EOL; // width
echo $arena->toObject($nodes[1])->nam, PHP_EOL; // background
```

## Parsing CSS rules and at-rules

The CSS rules and at-rules are parsed with `parse()`.

```php
use function TBela\CSS\parse;

$result = parse(<<<'CSS'
.s {width: 2px; background: linear-gradient(to bottom, white, black) color-mix(red, green)
}
.g {width: 2px; background: linear-gradient(to bottom, white, black) color-mix(red, green)
}
CSS, ['minify' => false]);

$rules = $result->arena->children($result->ast);

echo $result->arena->toObject($rules[0])->sel, PHP_EOL; // .s
echo $result->arena->toObject($rules[1])->sel, PHP_EOL; // .g
```

# Paths and files

- `TBela\CSS\load($url, $currentDirectory = '.', $responseType = false)`: the content of a file or a url, the default
  loader of `parse()` and `transform()`. `ResponseType::JSON` decodes the json
- `TBela\CSS\resolve($url, $currentDirectory, $cwd = null)`: the absolute and the relative path of a url
  (`['absolute' => ..., 'relative' => ...]`)
- `TBela\CSS\dirname($path)`: the directory of a path or a url

```php
use function TBela\CSS\{dirname, resolve};

echo dirname('https://example.com/css/styles.css'), PHP_EOL; // https://example.com/css
echo json_encode(resolve('../img/logo.png', '/assets/css')), PHP_EOL;
```

Output:

```text
https://example.com/css
{"absolute":"\/assets\/img\/logo.png","relative":"..\/img\/logo.png"}
```
