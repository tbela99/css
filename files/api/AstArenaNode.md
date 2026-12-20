```php
use function TBela\CSS\{parse, render};

$result = parse('.a { color: red }');
$rule = $result->arena->toObject($result->arena->getFirstChild($result->ast));
[$declaration] = $rule->chi;

echo $rule->sel, PHP_EOL;
echo $declaration->nam, PHP_EOL;

// the properties are written to the arena
$rule->sel = '.b';
$declaration->nam = 'background-color';

echo render($result->arena, $result->ast)->code, PHP_EOL;
```

Output:

```text
.a
color
.b{background-color:red}
```
