```php
use function TBela\CSS\{parseString, renderValue};

$value = parseString(null, 'rgb(255 0 0) calc(1px + 2px)');

foreach ($value['tokens'] as $token) {
    echo json_encode(renderValue($value['arena'], $token)), PHP_EOL;
}
```

Output:

```text
"red"
" "
"calc(1px + 2px)"
```
