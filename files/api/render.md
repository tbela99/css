```php
use function TBela\CSS\{parse, render};

$result = parse('.card { color: red } .title { margin: 0 }');

// the whole stylesheet, then one rule
echo render($result->arena, $result->ast, ['beautify' => true])->code, PHP_EOL;
echo render($result->arena, $result->arena->getLastChild($result->ast))->code, PHP_EOL;
```

Output:

```text
.card {
 color: red
}
.title {
 margin: 0
}
.title{margin:0}
```
