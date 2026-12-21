```php
use function TBela\CSS\{parseDeclarations, renderValue};

$declarations = parseDeclarations('color: red; margin: 0 auto');
$arena = $declarations['arena'];

foreach ($declarations['nodes'] as $node) {
    echo $arena->getName($node), ': ', implode('', array_map(fn (int $token) => renderValue($arena, $token), $arena->tokens($node))), PHP_EOL;
}
```

Output:

```text
color: red
margin: 0 auto
```
