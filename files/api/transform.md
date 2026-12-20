```php
use TBela\CSS\Features;
use function TBela\CSS\transform;

$result = transform('.card { color: #ff0000; margin: 0 0 0 0; & .title { width: calc(1px + 2px) } } .empty {}', [
    'beautify' => true,
    // the default features, and the nested rules are expanded
    'features' => Features::DEFAULT | Features::EXPAND_NESTING_RULES,
]);

echo $result->code, PHP_EOL;
echo count($result->errors), ' error(s)', PHP_EOL;
```

Output:

```text
.card {
 color: red;
 margin: 0
}
.card .title {
 width: 3px
}
0 error(s)
```

The stylesheet can also be read from a file: `transform(['file' => 'styles.css', 'beautify' => true])`.
