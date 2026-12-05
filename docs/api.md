# API reference

The API of the extension, in the namespace `TBela\CSS`. The options of the functions are the options of the JavaScript library: see its [documentation](https://tbela99.github.io/css-parser/docs/).

## Functions

### parse()

```php
function parse(string|array $css, ?array $options = null): ParseResult
```

Parse css. The `@import` rules (`resolveImport`) and the css modules are loaded by `load()` (the `load` option).

- `@param` `string|array $css` the css, or the options with the css (`input`) or the file to parse (`file`)
- `@param` `array $options` the options of the parser
- `@throws` `CssException`

### parseSync()

```php
function parseSync(string|array $css, ?array $options = null): ParseResult
```

Parse css, with the restrictions of the typescript `parseSync()`: the `@import` rules are not resolved.

- `@param` `string|array $css` the css, or the options with the css (`input`)
- `@param` `array $options` the options of the parser
- `@throws` `CssException`

### transform()

```php
function transform(string|array $css, ?array $options = null): TransformResult
```

Transform css: parse it, then render it. The `@import` rules and the css modules are loaded by `load()`.

- `@param` `string|array $css` the css, or the options with the css (`input`) or the file to transform (`file`)
- `@param` `array $options` the options of the parser and of the renderer
- `@throws` `CssException`

### transformSync()

```php
function transformSync(string|array $css, ?array $options = null): TransformResult
```

Transform css, with the restrictions of the typescript `transformSync()`.

- `@param` `string|array $css` the css, or the options with the css (`input`)
- `@param` `array $options` the options of the parser and of the renderer
- `@throws` `CssException`

### render()

```php
function render(AstArena $arena, int|AstArenaNode $data, ?array $options = null, ?array $mapping = null): RenderResult
```

Render a node.

- `@param` `int|AstArenaNode $data` the node
- `@param` `array $options` the options of the renderer
- `@param` `array|null $mapping` the mapping of the css modules: `['mapping' => [...], 'importMapping' => [...]]`

### renderValue()

```php
function renderValue(AstArena $arena, int|AstArenaNode $token, ?array $options = null): string
```

Render a token.

- `@param` `array $options` the options of the renderer

### parseString()

```php
function parseString(AstArena $arena, string $src, ?array $options = ['parseColor' => true]): array
```

Parse a css value: the ids of its tokens.

- `@param` `array|null $options` `['src' => ..., 'parseColor' => true]`
- `@return` `int[]`

### parseDeclarations()

```php
function parseDeclarations(string $declaration, ?AstArena $arena = null): array
```

Parse declarations: `['arena' => AstArena, 'nodes' => int[]]`.

- `@param` `AstArena|null $arena` the arena of the nodes, a new arena by default
- `@return` `array{arena:` AstArena, nodes: int[]}

### minify()

```php
function minify(AstArena $arena, int|AstArenaNode $ast, ?array $options = null, ?bool $recursive = false, ?array $errors = null, ?bool $nestingContent = false): int
```

Minify a stylesheet: the id of the minified node.

### convertColor()

```php
function convertColor(AstArena $arena, int|AstArenaNode $token, int $to): ?int
```

Convert a color: the id of the converted token, null when the color cannot be converted.

- `@param` `int $to` a `ColorType`

### okLabDistance()

```php
function okLabDistance(AstArena $arena, int|AstArenaNode $color1, int|AstArenaNode $color2): ?float
```

The distance between two colors in the okLab space, null when a token is not a color.

### isOkLabClose()

```php
function isOkLabClose(AstArena $arena, int|AstArenaNode $color1, int|AstArenaNode $color2, ?float $threshold = null): bool
```

Whether two colors are close in the okLab space.

### parseSyntax()

```php
function parseSyntax(string $syntax): array
```

Parse a css value definition syntax (webref).

### dirname()

```php
function dirname(string $path): string
```

The directory of a path.

### resolve()

```php
function resolve(string $url, string $currentDirectory, ?string $cwd = null): array
```

Resolve a path.

- `@param` `string $url` the url or the path to resolve
- `@param` `string $currentDirectory` the directory of the url
- `@param` `string|null $cwd` the directory the relative path is relative to
- `@return` `array{absolute:` string, relative: string}

### load()

```php
function load(string|array $url, ?string $currentDirectory = '.', bool|int|null $responseType = false): string|array
```

Load a file or a url: the default loader of `parse()` and `transform()`.

- `@param` `string|array{absolute:` string, relative: string} $url the url or the path
- `@param` `string $currentDirectory` the directory of the url
- `@param` `bool|int|null $responseType` a `ResponseType`: `ResponseType::JSON` decodes the json, the content otherwise
- `@throws` `CssException` when the file does not exist

## Constants

- `VERSION`: the version of the package

## Classes

### CssException

```php
class CssException extends \Exception
```

The error of a function of the parser.

### AstArena

```php
final class AstArena
```

An arena of nodes: the AST of the parser. A node is an id of its arena, see `toObject()` for an object view.

The columns: `getType()`, `getParent()`, ... and the properties `dataTypes`, `parents`, ... (copies).
The other methods are the methods of the `AstArena` of the javascript bindings.

#### AstArena::__construct()

```php
public function __construct(?int $size = 4096)
```

- `@param` `int|null $size` the initial capacity (nodes)

#### AstArena::columns()

```php
public static function columns(): array
```

the names of the columns, by index

- `@return` `string[]`

#### AstArena::toObject()

```php
public function toObject(int|AstArenaNode $id): AstArenaNode
```

an object view of a node

#### AstArena::walk()

```php
public function walk(int|AstArenaNode $node, ?callable $filter = null, ?bool $reverse = false): Walker
```

the nodes of a tree. the filter returns a `WalkerOptionEnum` (or null)

- `@param` `callable(AstArena,` int): ?int|null $filter

#### AstArena::walkValues()

```php
public function walkValues(int|AstArenaNode|array $tokens, callable|array|null $filter = null, ?bool $reverse = false): Walker
```

the values of tokens

- `@param` `int|AstArenaNode|int[] $tokens`
- `@param` `callable|array|null $filter`

#### AstArena::getType()

```php
public function getType(int $id): int
```

#### AstArena::typeOf()

```php
public function typeOf(?int $id): ?int
```

#### AstArena::setType()

```php
public function setType(int $id, int $typ): void
```

#### AstArena::setName()

```php
public function setName(int $id, int $nameId): void
```

#### AstArena::setValue()

```php
public function setValue(int $id, int $valueId): void
```

#### AstArena::setNumericValue()

```php
public function setNumericValue(int $id, float $value): void
```

#### AstArena::getNumericValue()

```php
public function getNumericValue(int $id): int|float
```

#### AstArena::setUnit()

```php
public function setUnit(int $id, int $unit): void
```

#### AstArena::setParent()

```php
public function setParent(int $id, int $parentId): void
```

#### AstArena::getParent()

```php
public function getParent(int $id): int
```

#### AstArena::getFirstChild()

```php
public function getFirstChild(int $id): int
```

#### AstArena::getLastChild()

```php
public function getLastChild(int $id): int
```

#### AstArena::getNextSibling()

```php
public function getNextSibling(int $id): int
```

#### AstArena::getPreviousSibling()

```php
public function getPreviousSibling(int $id): int
```

#### AstArena::getFirstToken()

```php
public function getFirstToken(int $id): int
```

#### AstArena::getLastToken()

```php
public function getLastToken(int $id): int
```

#### AstArena::setColorType()

```php
public function setColorType(int $id, int $colorType): void
```

#### AstArena::getColorType()

```php
public function getColorType(int $id): int
```

#### AstArena::setFlags()

```php
public function setFlags(int $id, int $flags): void
```

#### AstArena::getFlags()

```php
public function getFlags(int $id): int
```

#### AstArena::hasFlags()

```php
public function hasFlags(int $id, int $flag): bool
```

#### AstArena::__call()

```php
public function __call(string $name, array $args): mixed
```

#### AstArena::__get()

```php
public function __get(string $name): mixed
```

#### AstArena::__isset()

```php
public function __isset(string $name): bool
```

#### The methods of the arena

The methods of the JavaScript [AstArena](https://tbela99.github.io/css-parser/docs/classes/node.AstArena.html):

```php
int allocate()
mixed recycle(mixed ...$args)
int internString(string $str)
int stringId(string $str)
int stringLength(int $id)
int stringCodeAt(int $id, int $index)
int stringIndexOf(int $id, int $code)
bool stringEquals(int $id, string $str)
bool stringEqualsIgnoreCase(int $id, string $str)
bool stringStartsWith(int $id, string $str)
int lowerStringId(int $id)
mixed stringFlag(mixed ...$args)
string stringText(int $id)
mixed releaseSourceCodes(mixed ...$args)
string getName(int|AstArenaNode $id)
string getValue(int|AstArenaNode $id)
string getUnit(int|AstArenaNode $id)
int getStringCount()
void setFirstChild(int $id, int $child)
void setLastChild(int $id, int $child)
void setNextSibling(int $id, int $sibling)
void setPreviousSibling(int $id, int $sibling)
void setFirstToken(int $id, int $token)
int|null getChildAt(int|AstArenaNode $id, int $index)
int|null getTokenAt(int|AstArenaNode $id, int $index)
mixed setChildAt(int|AstArenaNode $id, int $index, int $child)
int fieldList(int $id, int $field)
bool hasField(int $id, int $field)
int field(int $id, int $field)
int[] fieldTokens(int $id, int $field)
mixed setField(int $id, int $field, mixed $value)
mixed appendField(int $id, int $field, mixed $value)
mixed setLeft(int $id, mixed $value)
mixed getLeft(int $id)
mixed setRight(int $id, mixed $value)
mixed getRight(int $id)
mixed setOp(int $id, mixed $value)
mixed getOp(int $id)
mixed setOp2(int $id, mixed $value)
mixed getOp2(int $id)
mixed setSpan(mixed ...$args)
mixed copySpan(mixed ...$args)
int getSourceId(int $id)
int getSpanStart(int $id)
int getSpanEnd(int $id)
mixed setSpandStart(mixed ...$args)
mixed setSpanEnd(mixed ...$args)
string resolveString(int $id)
mixed detach(int|AstArenaNode $id)
int getValueParent(int $id)
int getValueOwner(int $id)
int|null find(int|AstArenaNode $id, callable $predicate)
int[] findAll(int|AstArenaNode $id, callable $predicate)
int|null findLast(int|AstArenaNode $id, callable $predicate)
mixed findByValue(int|AstArenaNode $id, callable $predicate)
int|null findValue(int|AstArenaNode $id, callable $predicate)
int[] subTokens(int|AstArenaNode $id)
int|null findChild(int|AstArenaNode $id, callable $predicate)
int|null findToken(int|AstArenaNode $id, callable $predicate)
int[] siblings(int|AstArenaNode $id)
int[] children(int|AstArenaNode $id)
int[] tokens(int|AstArenaNode $id)
int tokenCount(int|AstArenaNode $id)
mixed setChildren(int|AstArenaNode $id, int[] $children)
mixed setChildList(int|AstArenaNode $id, int[] $children)
mixed setTokens(int|AstArenaNode $id, int[] $tokens)
mixed setTokenList(int|AstArenaNode $id, int[] $tokens)
mixed moveChildren(mixed ...$args)
mixed appendChildren(int|AstArenaNode $id, int[] $children)
mixed appendChildList(int|AstArenaNode $id, int[] $children)
mixed appendTokens(int|AstArenaNode $id, int[] $tokens)
mixed appendTokenList(int|AstArenaNode $id, int[] $tokens)
mixed appendChild(int|AstArenaNode $id, int $child)
mixed appendToken(int|AstArenaNode $id, int $token)
mixed prependTokens(int|AstArenaNode $id, int[] $tokens)
bool equalsIgnoreCase(mixed ...$args)
bool startsWith(mixed ...$args)
mixed resize(int $size)
mixed compactStrings()
mixed mark(int $id)
bool isMarked(int $id)
mixed release(int $id)
array getErrors(int $id)
int childCount(int|AstArenaNode $id)
int[] compact(?array $errors = null)
int[] trim(?array $errors = null)
int[] walkIds(int|AstArenaNode $id)
int internRange(string $codes, int $start, int $end, int $source)
mixed setSourceText(int $source, string $text)
int getCapacity()
int getLastId()
int getState(int $id)
mixed setState(int $id, int $state)
bool isInvalid(int $id)
int sourceIndex(mixed ...$args)
mixed setLocation(mixed ...$args)
mixed setTokenLocation(mixed ...$args)
mixed copyLocation(int $from, int $to)
mixed spanLocation(mixed ...$args)
bool hasLocation(int $id)
array|null getLocation(int $id)
mixed getSource(int $id)
int createStyleSheet()
int createRule(string $selector, ?array $children = null, mixed ...$args)
int createAtRule(string $name, ?string $value = null, ?array $children = null, mixed ...$args)
int createDeclaration(int $type, string $name, array $values, mixed ...$args)
int createComment(mixed ...$args)
int createToken(int $type, mixed ...$args)
int createColor(mixed ...$args)
int createFunction(mixed ...$args)
int createList(mixed ...$args)
int createBinaryExpression(mixed ...$args)
int createFraction(mixed ...$args)
bool hasFraction(int $id)
mixed getFraction(int $id)
mixed setFraction(int $id, mixed ...$args)
mixed numerator(int $id)
mixed denominator(int $id)
string str(int $id)
mixed setStr(int $id, string $value)
mixed setUnitString(int $id, string $unit)
bool isNumeric(int $id)
mixed replaceToken(mixed ...$args)
mixed take(mixed ...$args)
int copyToken(mixed ...$args)
mixed resetToken(mixed ...$args)
int fromObject(array $node, mixed ...$args)
array toPlainObject(int|AstArenaNode $id, mixed ...$args)
array tokenToObject(int|AstArenaNode $id)
int cloneNode(int|AstArenaNode $id, mixed ...$args)
int clone(int|AstArenaNode $id, bool $deep = true)
int indexOf(mixed ...$args)
mixed insertBefore(mixed ...$args)
mixed insertAfter(mixed ...$args)
mixed prependChildren(int|AstArenaNode $id, int[] $children)
mixed replaceChild(mixed ...$args)
bool hasChildren(int|AstArenaNode $id)
string getSelector(int|AstArenaNode $id)
mixed setSelector(int|AstArenaNode $id, string $selector)
mixed setNameString(int|AstArenaNode $id, string $name)
mixed setValueString(int|AstArenaNode $id, string $value)
mixed expand(mixed ...$args)
mixed replaceCompound(mixed ...$args)
int import(AstArena $source, int|AstArenaNode $id, bool $deep = true)
```

### AstArenaNode

```php
final class AstArenaNode implements \JsonSerializable
```

An object view of a node: its properties are read from and written to the arena.

#### AstArenaNode::__construct()

```php
public function __construct(AstArena $arena, int $id)
```

#### AstArenaNode::getArena()

```php
public function getArena(): AstArena
```

the arena of the node

#### AstArenaNode::getId()

```php
public function getId(): int
```

the id of the node in its arena

#### AstArenaNode::toJson()

```php
public function toJson(): array
```

the plain object of the node

#### AstArenaNode::jsonSerialize()

```php
public function jsonSerialize(): mixed
```

#### AstArenaNode::__get()

```php
public function __get(string $name): mixed
```

#### AstArenaNode::__set()

```php
public function __set(string $name, mixed $value): void
```

#### AstArenaNode::__isset()

```php
public function __isset(string $name): bool
```

### Walker

```php
final class Walker implements \Iterator
```

The iterator of a walk. A walk cannot be restarted.

#### Walker::current()

```php
public function current(): mixed
```

#### Walker::key()

```php
public function key(): int
```

#### Walker::next()

```php
public function next(): void
```

#### Walker::rewind()

```php
public function rewind(): void
```

#### Walker::valid()

```php
public function valid(): bool
```

### ParseResult

```php
final class ParseResult implements \JsonSerializable
```

The result of `parse()` (read-only).

#### ParseResult::toArray()

```php
public function toArray(): array
```

#### ParseResult::jsonSerialize()

```php
public function jsonSerialize(): mixed
```

#### ParseResult::__get()

```php
public function __get(string $name): mixed
```

#### ParseResult::__isset()

```php
public function __isset(string $name): bool
```

#### ParseResult::__set()

```php
public function __set(string $name, mixed $value): void
```

- `@throws` `\Error` the result is read-only

### RenderResult

```php
final class RenderResult implements \JsonSerializable
```

The result of `render()` (read-only).

#### RenderResult::toArray()

```php
public function toArray(): array
```

#### RenderResult::jsonSerialize()

```php
public function jsonSerialize(): mixed
```

#### RenderResult::__get()

```php
public function __get(string $name): mixed
```

#### RenderResult::__isset()

```php
public function __isset(string $name): bool
```

#### RenderResult::__set()

```php
public function __set(string $name, mixed $value): void
```

- `@throws` `\Error` the result is read-only

### TransformResult

```php
final class TransformResult implements \JsonSerializable
```

The result of `transform()` (read-only).

#### TransformResult::toArray()

```php
public function toArray(): array
```

#### TransformResult::jsonSerialize()

```php
public function jsonSerialize(): mixed
```

#### TransformResult::__get()

```php
public function __get(string $name): mixed
```

#### TransformResult::__isset()

```php
public function __isset(string $name): bool
```

#### TransformResult::__set()

```php
public function __set(string $name, mixed $value): void
```

- `@throws` `\Error` the result is read-only

### SourceMap

```php
final class SourceMap implements \JsonSerializable, \Stringable
```

A source map (version 3).

#### SourceMap::__construct()

```php
public function __construct(string|array|null $sourcemaps = null)
```

- `@param` `string|array|null $sourcemaps` a source map: its json or its array

#### SourceMap::computePositions()

```php
public function computePositions(): void
```

kept for compatibility: the positions are computed by `find()`

#### SourceMap::find()

```php
public function find(int $line, int $column): mixed
```

the original position of a position of the generated css

#### SourceMap::toUrl()

```php
public function toUrl(): string
```

the source map as a data url

#### SourceMap::toJson()

```php
public function toJson(): array
```

the source map as an array

#### SourceMap::jsonSerialize()

```php
public function jsonSerialize(): mixed
```

#### SourceMap::__toString()

```php
public function __toString(): string
```

the source map as json

### PropertyList

```php
final class PropertyList implements \Iterator
```

The declarations of a rule, the duplicates removed and the shorthands computed: an iterator of declaration nodes.

#### PropertyList::__construct()

```php
public function __construct(AstArena $arena, ?array $options = null)
```

#### PropertyList::addDeclaration()

```php
public function addDeclaration(int|AstArenaNode $declaration): static
```

#### PropertyList::toArray()

```php
public function toArray(): array
```

the declarations

- `@return` `int[]`

#### PropertyList::current()

```php
public function current(): mixed
```

#### PropertyList::key()

```php
public function key(): int
```

#### PropertyList::next()

```php
public function next(): void
```

#### PropertyList::rewind()

```php
public function rewind(): void
```

#### PropertyList::valid()

```php
public function valid(): bool
```

## Enums

The enums of the JavaScript library, as classes of constants.

### ColorType

```php
public const NONE = 0
public const SYS = 1
public const DPSYS = 2
public const LIT = 3
public const HEX = 4
public const RGBA = 5
public const HSLA = 6
public const HWB = 7
public const CMYK = 8
public const OKLAB = 9
public const OKLCH = 10
public const LAB = 11
public const LCH = 12
public const COLOR = 13
public const SRGB = 14
public const PROPHOTO_RGB = 15
public const A98_RGB = 16
public const REC2020 = 17
public const DISPLAY_P3 = 18
public const SRGB_LINEAR = 19
public const XYZ_D50 = 20
public const XYZ_D65 = 21
public const LIGHT_DARK = 22
public const COLOR_MIX = 23
public const NON_STD = 24
public const CUSTOM_COLOR = 25
public const ALPHA = 26
public const DISPLAY_P3_LINEAR = 27
public const CONTRAST_COLOR = 28
public const COLOR_LAYERS = 29
public const RGB = 5
public const HSL = 6
public const XYZ = 21
public const DEVICE_CMYK = 8
```

### EnumAstNodeStatus

```php
public const Validated = 1
public const Invalid = 2
public const Unvalidated = 4
public const ValidationFailed = 8
public const Unknown = 16
public const Unparsed = 32
public const Disallowed = 64
public const Malformed = 128
public const ImportantDeclaration = 256
public const PowerlessColorComponent = 512
public const StateMask = 65535
public const HasChildren = 65536
public const HasValues = 131072
public const HasLocation = 262144
public const Marked = 524288
public const Matched = 1048576
public const LegacyColorSyntax = 2097152
public const ModernColorSyntax = 4194304
```

### EnumToken

```php
public const CommentTokenType = 1
public const CDOCOMMTokenType = 2
public const StyleSheetNodeType = 3
public const AtRuleNodeType = 4
public const RuleNodeType = 5
public const DeclarationNodeType = 6
public const LiteralTokenType = 7
public const IdenTokenType = 8
public const DashedIdenTokenType = 9
public const CommaTokenType = 10
public const ColonTokenType = 11
public const SemiColonTokenType = 12
public const NumberTokenType = 13
public const AtRuleTokenType = 14
public const PercentageTokenType = 15
public const FunctionTokenType = 16
public const TimelineFunctionTokenType = 17
public const TimingFunctionTokenType = 18
public const UrlFunctionTokenType = 19
public const ImageFunctionTokenType = 20
public const StringTokenType = 21
public const UnclosedStringTokenType = 22
public const DimensionTokenType = 23
public const LengthTokenType = 24
public const AngleTokenType = 25
public const TimeTokenType = 26
public const FrequencyTokenType = 27
public const ResolutionTokenType = 28
public const HashTokenType = 29
public const BlockStartTokenType = 30
public const BlockEndTokenType = 31
public const AttrStartTokenType = 32
public const AttrEndTokenType = 33
public const StartParensTokenType = 34
public const EndParensTokenType = 35
public const ParensTokenType = 36
public const WhitespaceTokenType = 37
public const IncludeMatchTokenType = 38
public const DashMatchTokenType = 39
public const EqualMatchTokenType = 40
public const LtTokenType = 41
public const LteTokenType = 42
public const GtTokenType = 43
public const GteTokenType = 44
public const PseudoClassTokenType = 45
public const PseudoClassFuncTokenType = 46
public const DelimTokenType = 47
public const UrlTokenTokenType = 48
public const EOFTokenType = 49
public const ImportantTokenType = 50
public const ColorTokenType = 51
public const AttrTokenType = 52
public const BadCommentTokenType = 53
public const BadCdoTokenType = 54
public const BadUrlTokenType = 55
public const BadStringTokenType = 56
public const BinaryExpressionTokenType = 57
public const UnaryExpressionTokenType = 58
public const FlexTokenType = 59
public const ListToken = 60
public const Add = 61
public const Mul = 62
public const Div = 63
public const Sub = 64
public const ColumnCombinatorTokenType = 65
public const ContainMatchTokenType = 66
public const StartMatchTokenType = 67
public const EndMatchTokenType = 68
public const MatchExpressionTokenType = 69
public const NameSpaceAttributeTokenType = 70
public const FractionTokenType = 71
public const IdenListTokenType = 72
public const GridTemplateFuncTokenType = 73
public const KeyframesRuleNodeType = 74
public const ClassSelectorTokenType = 75
public const UniversalSelectorTokenType = 76
public const ChildCombinatorTokenType = 77
public const DescendantCombinatorTokenType = 78
public const NextSiblingCombinatorTokenType = 79
public const SubsequentSiblingCombinatorTokenType = 80
public const NestingSelectorTokenType = 81
public const MediaQueryConditionTokenType = 82
public const MediaFeatureTokenType = 83
public const OnlyTokenType = 84
public const NotTokenType = 85
public const AndTokenType = 86
public const OrTokenType = 87
public const PseudoPageTokenType = 88
public const PseudoElementTokenType = 89
public const KeyframesAtRuleNodeType = 90
public const ComposesSelectorNodeType = 91
public const CssVariableTokenType = 92
public const CssVariableImportTokenType = 93
public const CssVariableDeclarationMapTokenType = 94
public const MediaRangeQueryTokenType = 95
public const SupportsQueryConditionTokenType = 96
public const SupportsQueryUnaryConditionTokenType = 97
public const WhenElseQueryConditionTokenType = 98
public const WhenElseUnaryConditionTokenType = 99
public const ContainerStyleRangeTokenType = 100
public const Star = 101
public const Plus = 102
public const Tilda = 103
public const PipeTokenType = 104
public const DoubleColonTokenType = 105
public const MathFunctionTokenType = 106
public const TransformFunctionTokenType = 107
public const WhenElseFunctionTokenType = 108
public const GeneralEnclosedFunctionTokenType = 109
public const SupportsFunctionTokenType = 110
public const ContainerFunctionTokenType = 111
public const RawNodeTokenType = 112
public const MediaQueryUnaryFeatureTokenType = 113
public const GridTemplateFuncTokenDefType = 114
public const ImageFunctionTokenDefType = 115
public const TimelineFunctionTokenDefType = 116
public const FunctionTokenDefType = 117
public const TimingFunctionTokenDefType = 118
public const ColorFunctionTokenDefType = 119
public const MathFunctionTokenDefType = 120
public const ContainerFunctionTokenDefType = 121
public const UrlFunctionTokenDefType = 122
public const PseudoClassFunctionTokenDefType = 123
public const TransformFunctionTokenDefType = 124
public const WhenElseFunctionTokenDefType = 125
public const GeneralEnclosedFunctionTokenDefType = 126
public const SupportsFunctionTokenDefType = 127
public const CustomFunctionTokenDefType = 128
public const CustomFunctionTokenType = 129
public const WildCardFunctionTokenDefType = 130
public const WildCardFunctionTokenType = 131
public const IfConditionTokenType = 132
public const IfElseConditionTokenType = 133
public const WrappedValuesTokenType = 134
public const ListTokenType = 135
public const NaNTokenType = 136
public const InfinityTokenType = 137
public const NegativeInfinityTokenType = 138
public const CssTypeTokenType = 139
public const UserDefinedDimensionTokenType = 140
public const UniCodeRange = 141
public const AttrFunctionTokenDefType = 142
public const AttrFunctionTokenType = 143
public const Time = 26
public const Iden = 8
public const EOF = 49
public const Hash = 29
public const Flex = 59
public const Angle = 25
public const Color = 51
public const Comma = 10
public const String = 21
public const Length = 24
public const Number = 13
public const Perc = 15
public const Literal = 7
public const Comment = 1
public const UrlFunc = 19
public const Dimension = 23
public const Frequency = 27
public const Resolution = 28
public const Whitespace = 37
public const IdenList = 72
public const DashedIden = 9
public const GridTemplateFunc = 73
public const ImageFunc = 20
public const CommentNodeType = 1
public const CDOCOMMNodeType = 2
public const TimingFunction = 18
public const TimelineFunction = 17
```

### MergeRulesEnum

```php
public const None = 0
public const Identical = 1
public const All = 2
```

### ModuleCaseTransformEnum

```php
public const IgnoreCase = 1
public const CamelCase = 2
public const CamelCaseOnly = 4
public const DashCase = 8
public const DashCaseOnly = 16
```

### ModuleScopeEnumOptions

```php
public const Global = 32
public const Local = 64
public const Pure = 128
public const ICSS = 256
public const Shortest = 512
```

### WalkerEvent

```php
public const Enter = 1
public const Leave = 2
```

### WalkerOptionEnum

```php
public const Ignore = 1
public const Stop = 2
public const Children = 4
public const IgnoreChildren = 8
```

### ValidationTokenEnum

```php
public const Root = 0
public const Keyword = 1
public const PropertyType = 2
public const DeclarationType = 3
public const AtRule = 4
public const FunctionDefinition = 5
public const OpenBracket = 6
public const CloseBracket = 7
public const OpenParenthesis = 8
public const CloseParenthesis = 9
public const Comma = 10
public const Pipe = 11
public const Column = 12
public const Star = 13
public const OpenCurlyBrace = 14
public const CloseCurlyBrace = 15
public const HashMark = 16
public const QuestionMark = 17
public const Function = 18
public const Number = 19
public const Whitespace = 20
public const Parenthesis = 21
public const Bracket = 22
public const Block = 23
public const Plus = 24
public const Separator = 25
public const Exclamation = 26
public const Ampersand = 27
public const PipeToken = 28
public const ColumnToken = 29
public const AmpersandToken = 30
public const Parens = 31
public const PseudoClassToken = 32
public const PseudoClassFunctionToken = 33
public const StringToken = 34
public const AtRuleDefinition = 35
public const DeclarationNameToken = 36
public const DeclarationDefinitionToken = 37
public const SemiColon = 38
public const Character = 39
public const InfinityToken = 40
public const LessThan = 41
public const GreaterThan = 42
public const EOF = 43
public const OptionalGroupToken = 44
public const Dimension = 45
public const DisallowWhitespace = 46
public const Colon = 47
```

### FeatureWalkMode

```php
public const Pre = 1
public const Post = 2
```

### ResponseType

```php
public const Text = 0
public const ReadableStream = 1
public const ArrayBuffer = 2
public const JSON = 3
```

### StringFlag

```php
public const Color = 0
public const SimpleSelector = 1
public const VendorPrefix = 2
public const CssWideKeyword = 3
```

### StringSource

```php
public const Pool = -1
public const Canonical = -2
public const Value = -3
```

### TokenField

```php
public const L = 0
public const R = 1
public const Op = 2
public const Op2 = 3
public const Val = 4
```

