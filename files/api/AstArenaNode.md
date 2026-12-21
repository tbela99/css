```php
use function TBela\CSS\{parse, render};

$result = parse('.a { color: red }');
$arena = $result->arena;
$rule = $arena->getFirstChild($result->ast);
$declaration = $arena->getFirstChild($rule);

echo $arena->getSelector($rule), PHP_EOL;
echo $arena->getName($declaration), PHP_EOL;

// arena methods write the nodes directly
$arena->setSelector($rule, '.b');
$arena->setNameString($declaration, 'background-color');

echo render($result->arena, $result->ast)->code, PHP_EOL;
```

Output:

```text
.a
color
.b{background-color:red}
```
