```php
use TBela\CSS\CircularImportException;
use function TBela\CSS\bundle;

$files = ['a.css' => '@import "b.css";', 'b.css' => '@import "a.css";'];
$load = fn (string|array $url): string => $files[basename(is_array($url) ? $url['absolute'] : $url)];

try {
    bundle('a.css', ['load' => $load]);
} catch (CircularImportException $e) {
    echo implode(' -> ', array_map(basename(...), $e->getFiles())), PHP_EOL;
}
```

Output:

```text
a.css -> b.css -> a.css
```
