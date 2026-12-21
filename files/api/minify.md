```php
use function TBela\CSS\{minify, parse, render};

// the stylesheet is parsed without the minification, then minified
$result = parse('.a { color: red } .a { margin: 0 0 0 0 }', ['minify' => false]);

echo render($result->arena, $result->ast)->code, PHP_EOL;

minify($result->arena, $result->ast);

echo render($result->arena, $result->ast)->code, PHP_EOL;
```

Output:

```text
.a{color:red}.a{margin:0 0 0 0}
.a{color:red;margin:0}
```
