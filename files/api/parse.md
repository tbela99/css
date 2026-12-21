```php
use TBela\CSS\EnumToken;
use function TBela\CSS\parse;

$result = parse('.card { color: #ff0000; & .title { margin: 0 } }');
// the names of the types: the constants *Type of EnumToken
$types = array_flip(array_filter((new ReflectionClass(EnumToken::class))->getConstants(), fn (string $name) => str_ends_with($name, 'Type'), ARRAY_FILTER_USE_KEY));

// the AST: the root node and its arena
foreach ($result->arena->walk($result->ast) as $id) {
    echo $id, ': ', $types[$result->arena->getType($id)], PHP_EOL;
}

echo count($result->errors), ' error(s)', PHP_EOL;
```

Output:

```text
1: StyleSheetNodeType
4: RuleNodeType
9: DeclarationNodeType
10: RuleNodeType
15: DeclarationNodeType
0 error(s)
```
