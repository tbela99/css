The default loader of `parse()` and `transform()`. A loader of the `load` option replaces it: it receives the same
arguments.

```php
use function TBela\CSS\transform;

$files = ['theme.css' => '.theme { color: red }'];

// the @import rules are read from an array instead of the disk
echo transform('@import "theme.css"; .a { margin: 0 }', [
    'resolveImport' => true,
    'load' => fn (string|array $url, string $currentDirectory, bool|int $responseType) => $files[basename(is_array($url) ? $url['absolute'] : $url)],
])->code, PHP_EOL;
```

Output:

```text
.theme{color:red}.a{margin:0}
```
