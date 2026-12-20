The syntaxes are the definitions of the W3C specifications ([@webref/css](https://github.com/w3c/webref/tree/main/packages/css)),
used by the validation.

```php
use function TBela\CSS\parseSyntax;

echo json_encode(parseSyntax('<length> | auto')), PHP_EOL;
```

Output:

```text
[{"typ":28,"chi":[[{"typ":2,"val":"length"}],[{"typ":1,"val":"auto"}]]}]
```
