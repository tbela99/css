```php
use function TBela\CSS\bundle;

// the files, read by a loader
$files = [
    'theme.css' => '@import "colors.css"; .card { margin: 0 0 }',
    'colors.css' => ':root { --accent: #ff0000 }',
    'app.css' => '.app { color: var(--accent) }',
];
$load = fn (string|array $url): string => $files[basename(is_array($url) ? $url['absolute'] : $url)];

$result = bundle(['theme.css', 'app.css'], ['beautify' => true, 'load' => $load]);

echo $result->code, PHP_EOL;
echo count($result->errors), ' error(s)', PHP_EOL;
```

Output:

```text
:root {
 --accent: red
}
.card {
 margin: 0
}
.app {
 color: var(--accent)
}
0 error(s)
```

Without the `load` option, the files are read from the disk, or from their url: `bundle(['theme.css', 'app.css'])`.
