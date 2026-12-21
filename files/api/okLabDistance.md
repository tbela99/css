```php
use function TBela\CSS\{isOkLabClose, okLabDistance, parseString};

$value = parseString(null, 'red #fe0000 orange');
[$red, , $almostRed, , $orange] = $value['tokens'];

printf("%.4f %.4f\n", okLabDistance($value['arena'], $red, $almostRed), okLabDistance($value['arena'], $red, $orange));
// the threshold
var_dump(isOkLabClose($value['arena'], $red, $almostRed, 0.01), isOkLabClose($value['arena'], $red, $orange, 0.01));
```

Output:

```text
0.0020 0.2381
bool(true)
bool(false)
```
