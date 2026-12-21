```php
use TBela\CSS\ColorType;
use function TBela\CSS\{convertColor, parseString, renderValue};

$value = parseString(null, '#ff0000');
[$red] = $value['tokens'];

foreach ([ColorType::HSL, ColorType::OKLCH, ColorType::DISPLAY_P3, ColorType::REC2100_PQ] as $type) {
    // 'convertColor' => false: the converted color is rendered as it is
    echo renderValue($value['arena'], convertColor($value['arena'], $red, $type), ['convertColor' => false]), PHP_EOL;
}
```

Output:

```text
hsl(0 100% 50%)
oklch(.627955 .257683 29.23388)
color(display-p3 .917488 .200287 .138561)
color(rec2100-pq .53254604 .32702322 .22006942)
```

See [Colors](./colors.md).
