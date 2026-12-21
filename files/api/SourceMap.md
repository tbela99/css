```php
use function TBela\CSS\transform;

$result = transform(".a {\n  color: red;\n}\n.b {\n  margin: 0;\n}", ['sourcemap' => true, 'src' => 'styles.css']);

echo $result->code, PHP_EOL;
echo json_encode($result->map->toJson()['sources']), PHP_EOL;

// the original position of .b: the line 1, column 14 of the minified css (from 1)
[[$source, $line, $column]] = $result->map->find(1, 14);

echo "$source:$line:$column", PHP_EOL;
```

Output:

```text
.a{color:red}.b{margin:0}
["styles.css"]
styles.css:4:1
```
