```php
use TBela\CSS\EnumToken;
use function TBela\CSS\{parseString, renderValue};

$value = parseString(null, '1px solid #ff0000');
// the names of the types: the constants *Type of EnumToken
$types = array_flip(array_filter((new ReflectionClass(EnumToken::class))->getConstants(), fn (string $name) => str_ends_with($name, 'Type'), ARRAY_FILTER_USE_KEY));

foreach ($value['tokens'] as $token) {
    echo $types[$value['arena']->getType($token)], ': ', json_encode(renderValue($value['arena'], $token)), PHP_EOL;
}
```

Output:

```text
LengthTokenType: "1px"
WhitespaceTokenType: " "
IdenTokenType: "solid"
WhitespaceTokenType: " "
ColorTokenType: "red"
```
