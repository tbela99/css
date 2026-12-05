# Plugins

The parser supports plugins through its [visitor API](./transform.md): a plugin is a visitor map, or a function that
returns one.

## Example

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

Several plugins are given as a list: `'visitor' => [inlineImagesPlugin(...), otherPlugin(), ...]`.

------
[← Sourcemap](./sourcemap.md) | [Syntax Lowering →](./syntax-lowering.md)
