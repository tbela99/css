```php
use function TBela\CSS\dirname;

echo dirname('/assets/css/main.css'), PHP_EOL;
echo dirname('https://example.com/css/main.css'), PHP_EOL;
```

Output:

```text
/assets/css
https://example.com/css
```
