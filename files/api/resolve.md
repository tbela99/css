```php
use function TBela\CSS\resolve;

print_r(resolve('../images/logo.png', '/assets/css/'));
```

Output:

```text
Array
(
    [absolute] => /assets/images/logo.png
    [relative] => ../../images/logo.png
)
```
