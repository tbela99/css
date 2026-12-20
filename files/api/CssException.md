```php
use TBela\CSS\CssException;
use function TBela\CSS\transform;

try {
    transform(['file' => 'missing.css']);
} catch (CssException $e) {
    // File not found: '/path/to/missing.css'
    echo strstr($e->getMessage(), ':', true), PHP_EOL;
}
```

Output:

```text
File not found
```
