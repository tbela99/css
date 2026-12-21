```php
use TBela\CSS\{EnumToken, WalkerOptionEnum};
use function TBela\CSS\{parse, render};

$result = parse('.a { color: red } @media print { .b { color: blue } }');
$arena = $result->arena;

// the rules, without the content of @media
$filter = fn ($arena, int $id): ?int => $arena->getType($id) === EnumToken::AtRuleNodeType ? WalkerOptionEnum::IgnoreChildren : null;

foreach ($arena->walk($result->ast, $filter) as $id) {
    if ($arena->getType($id) === EnumToken::RuleNodeType) {
        echo $arena->getSelector($id), PHP_EOL;
    }
}

// a new declaration, appended to the first rule
$rule = $arena->getFirstChild($result->ast);
$arena->appendChild($rule, $arena->createDeclaration(EnumToken::DeclarationNodeType, 'margin', [$arena->createToken(EnumToken::NumberTokenType, 0)], null, null));

echo render($arena, $result->ast)->code, PHP_EOL;
```

Output:

```text
.a
.a{color:red;margin:0}@media print{.b{color:blue}}
```
