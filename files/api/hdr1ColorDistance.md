```php
use function TBela\CSS\{hdr1ColorDistance, isHDR1ColorClose, parseString};

$value = parseString(null, 'red #fe0000 orange');
[$red, , $almostRed, , $orange] = $value['tokens'];

printf("%.4f %.4f\n", hdr1ColorDistance($value['arena'], $red, $almostRed), hdr1ColorDistance($value['arena'], $red, $orange));
var_dump(isHDR1ColorClose($value['arena'], $red, $almostRed), isHDR1ColorClose($value['arena'], $red, $orange));
```

Output:

```text
0.6299 137.1706
bool(true)
bool(false)
```
