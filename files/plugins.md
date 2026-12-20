---
title: Plugins
---

# Plugins

The parser supports plugins through its [visitor API](./transform.md): a plugin is a visitor map, or a function that
returns one.

## Sanitizing user CSS

CSS written by users can load remote resources: `@import` fetches another stylesheet and `url()` fetches an image, a
font or a cursor, which can track the visitors of the page. The plugin below removes every `@import` rule and every
declaration that loads a resource.

The url is found wherever it is: `walkValues()` walks the arguments of the functions, so the `url()` inside
`light-dark()`, `image-set()` or a custom property is found as well. The escaped form `u\72l()` is parsed as a `url()`.
The gradients are image functions (`EnumToken::ImageFunctionTokenType`): they are removed too, like
the keyword `none` used as an image (`EnumToken::ImageTokenType`): `background: none`.
Returning `[]` from a visitor removes the node.

```php
use TBela\CSS\{AstArena, EnumToken};
use function TBela\CSS\transform;

/**
 * a visitor that removes the @import rules and the declarations that load a resource
 */
function sanitizePlugin(): array
{
    // the tokens of the urls and of the images. EnumToken::ImageTokenType is the keyword none used as an image
    $resources = [
        EnumToken::UrlFunctionTokenType,
        EnumToken::UrlTokenTokenType,
        EnumToken::BadUrlTokenType,
        EnumToken::ImageFunctionTokenType,
        EnumToken::ImageTokenType,
    ];

    // the functions that are not standard images and load a string: -webkit-image-set("image.png" 1x), src("image.png").
    // a name with an escape is removed too: -webkit-image\2dset() is the same function
    $loads = fn (AstArena $arena, int $token): bool => in_array($arena->getType($token), $resources, true)
        || $arena->getType($token) === EnumToken::FunctionTokenType && preg_match('/^(-\w+-image-set|src)$|\\\\/i', $arena->getValue($token));

    return [
        // remove the declarations that contain a url, even in a nested function
        'Declaration' => function (AstArena $arena, int $id) use ($loads): ?array {
            foreach ($arena->walkValues($id) as $token) {
                if ($loads($arena, $token)) {
                    return [];
                }
            }

            return null;
        },
        // remove the @import rules
        'AtRule' => ['import' => fn (): array => []],
    ];
}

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
  content: -webkit-image-set("https://tracker.example/prefixed.png" 1x);
  mask-image: light-dark(none, url(https://tracker.example/mask.svg));
  list-style: square url("javascript:alert(1)");
  margin: 0;
}

@font-face {
  font-family: Tracker;
  src: url(https://tracker.example/font.woff2);
}
CSS;

$result = transform($css, [
    'beautify' => true,
    'visitor' => sanitizePlugin(),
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

## Inlining images

A plugin that inlines the images smaller than a given size.

```php // skip
use TBela\CSS\{AstArena, EnumToken, ResponseType, WalkerEvent};
use function TBela\CSS\{load, transform};

/**
 * a visitor that inlines the images smaller than $maxSize
 */
function inlineImagesPlugin(int $maxSize, array $extensions): array
{
    return [
        'UrlFunctionTokenType' => function (AstArena $arena, int $node) use ($maxSize, $extensions): void {
            // the parent of a top level value token is the declaration
            if ($arena->getType($arena->getParent($node)) != EnumToken::DeclarationNodeType) {
                return;
            }

            // the url: the first token that is not a whitespace or a comma
            $token = $arena->findToken(
                $node,
                fn (AstArena $arena, int $t) => !in_array($arena->getType($t), [EnumToken::WhitespaceTokenType, EnumToken::CommaTokenType]),
            );

            if ($token === null) {
                return;
            }

            $url = $arena->getType($token) == EnumToken::StringTokenType ? substr($arena->str($token), 1, -1) : $arena->str($token);

            if (str_starts_with($url, 'data:') || !preg_match('#(.*?/)?([^/.]+)\.([^?\#]+)([?\#].*)?$#', $url, $matches)) {
                return;
            }

            $extension = strtolower($matches[3]);

            if (!in_array($extension, $extensions)) {
                return;
            }

            $content = load($url, '.', ResponseType::ArrayBuffer);

            if (strlen($content) > $maxSize) {
                return;
            }

            $arena->setType($token, EnumToken::StringTokenType);
            $arena->setStr($token, '"data:image/' . $extension . ';base64,' . base64_encode($content) . '"');
        },
    ];
}

$css = <<<'CSS'
.goal .bg-indigo {
  background: url(img/animatecss-opengraph.jpg);
}
CSS;

$result = transform($css, [
    // 35 kb
    'visitor' => inlineImagesPlugin(35 * 1024, ['jpg', 'gif', 'png', 'webp']),
]);

echo $result->code;
```

Output:

```css
.goal .bg-indigo{background:url("data:image/jpg;base64,/9j/4AAQSkZJRgABAQEASABIAAD/4QugRXhpZgAA ...")}
```

The same plugin runs when the node is entered, with the event of the visitor:

```php // skip
return [
    'UrlFunctionTokenType' => [
        'type' => WalkerEvent::Enter,
        'handler' => function (AstArena $arena, int $node) use ($maxSize, $extensions): void {
            // ...
        },
    ],
];
```

## Using several plugins

Several plugins are given as a list: `'visitor' => [sanitizePlugin(), inlineImagesPlugin(...), ...]`.
