<?php

// The API of the css_parser extension, for the IDEs and the static analysers: the extension provides these functions
// and classes. The enum classes are in enums.stub.php.

namespace TBela\CSS;

/**
 * the version of the package
 */
const VERSION = '';

/**
 * Parse css. The `@import` rules (`resolveImport`) and the css modules are loaded by `load()` (the `load` option).
 *
 * @param string|array $css the css, or the options with the css (`input`) or the file to parse (`file`). the css or the
 * files of a list (`input`, `file`) are merged into one stylesheet
 * @param array $options the options of the parser
 * @throws CssException
 */
function parse(string|array $css, ?array $options = null): ParseResult {}

/**
 * Transform css: parse it, then render it. The `@import` rules and the css modules are loaded by `load()`.
 *
 * @param string|array $css the css, or the options with the css (`input`) or the file to transform (`file`). the css or
 * the files of a list (`input`, `file`) are merged into one stylesheet
 * @param array $options the options of the parser and of the renderer
 * @throws CssException
 */
function transform(string|array $css, ?array $options = null): TransformResult {}

/**
 * Bundle css files: the files are merged into one stylesheet and their `@import` rules are resolved (`resolveImport` is
 * true by default), then the stylesheet is transformed, see `transform()`.
 *
 * @param string|string[]|array $input a file, a list of files, or the options of `transform()` with the files (`file`)
 * or the css (`input`). a string is a file, never css
 * @param array $options the options of the parser and of the renderer
 * @throws CircularImportException when a file imports a file that is being imported
 * @throws CssException
 */
function bundle(string|array $input, ?array $options = null): TransformResult {}

/**
 * Alias of `parse()`.
 *
 * @param string|array $css the css, or the options with the css (`input`) or the file to parse (`file`). the css or the
 * files of a list (`input`, `file`) are merged into one stylesheet
 * @param array $options the options of the parser
 * @throws CssException
 */
function parseSync(string|array $css, ?array $options = null): ParseResult {}

/**
 * Alias of `transform()`.
 *
 * @param string|array $css the css, or the options with the css (`input`) or the file to transform (`file`). the css or
 * the files of a list (`input`, `file`) are merged into one stylesheet
 * @param array $options the options of the parser and of the renderer
 * @throws CssException
 */
function transformSync(string|array $css, ?array $options = null): TransformResult {}

/**
 * Render a node.
 *
 * @param int|AstArenaNode $data the node
 * @param array $options the options of the renderer
 * @param array|null $mapping the mapping of the css modules: `['mapping' => [...], 'importMapping' => [...]]`
 */
function render(AstArena $arena, int|AstArenaNode $data, ?array $options = null, ?array $mapping = null): RenderResult {}

/**
 * Render a token.
 *
 * @param array $options the options of the renderer
 */
function renderValue(AstArena $arena, int|AstArenaNode $token, ?array $options = null): string {}

/**
 * Parse a css value: the arena, the ids of its tokens and the parse errors. The tokens are allocated in the arena, or in
 * a new arena when it is `null`.
 *
 * @param array|null $options `['src' => ..., 'parseColor' => true]`
 * @return array{arena: AstArena, tokens: int[], errors: array}
 */
function parseString(?AstArena $arena, string $src, ?array $options = ['parseColor' => true]): array {}

/**
 * Parse declarations: `['arena' => AstArena, 'nodes' => int[]]`. `parseDeclarations($arena, $declaration)` allocates
 * the nodes in the arena, `parseDeclarations($declaration)` in a new arena. The order of the 2.4 versions,
 * `parseDeclarations($declaration, $arena)`, is accepted.
 *
 * @param AstArena|string $arena the arena of the nodes, or the declarations
 * @param AstArena|string|null $declaration the declarations, or the arena
 * @return array{arena: AstArena, nodes: int[]}
 */
function parseDeclarations(AstArena|string $arena, AstArena|string|null $declaration = null): array {}

/**
 * Minify a node in place: `['ast' => id, 'errors' => [...]]`, the id of the minified node and the errors.
 */
function minify(AstArena $arena, int|AstArenaNode $ast, ?array $options = null, ?bool $recursive = false, ?array $errors = null, ?bool $nestingContent = false): array {}

/**
 * Convert a color: the id of the converted token, null when the color cannot be converted.
 *
 * @param int $to a `ColorType`
 */
function convertColor(AstArena $arena, int|AstArenaNode $token, int $to): ?int {}

/**
 * The distance between two colors in the okLab space, null when a token is not a color.
 */
function okLabDistance(AstArena $arena, int|AstArenaNode $color1, int|AstArenaNode $color2): ?float {}

/**
 * Whether two colors are close in the okLab space.
 */
function isOkLabClose(AstArena $arena, int|AstArenaNode $color1, int|AstArenaNode $color2, ?float $threshold = null): bool {}

/**
 * The deltaE ITP distance between two colors (CSS Color HDR 1), null when a token is not a color.
 */
function hdr1ColorDistance(AstArena $arena, int|AstArenaNode $color1, int|AstArenaNode $color2): ?float {}

/**
 * Whether two colors are close with the deltaE ITP distance (CSS Color HDR 1), the threshold is 1 by default.
 */
function isHDR1ColorClose(AstArena $arena, int|AstArenaNode $color1, int|AstArenaNode $color2, ?float $threshold = null): bool {}

/**
 * Parse a css value definition syntax (webref).
 */
function parseSyntax(string $syntax): array {}

/**
 * The directory of a path.
 */
function dirname(string $path): string {}

/**
 * Resolve a path.
 *
 * @param string $url the url or the path to resolve
 * @param string $currentDirectory the directory of the url
 * @param string|null $cwd the directory the relative path is relative to
 * @return array{absolute: string, relative: string}
 */
function resolve(string $url, string $currentDirectory, ?string $cwd = null): array {}

/**
 * Load a file or a url: the default loader of `parse()` and `transform()`.
 *
 * @param string|array{absolute: string, relative: string} $url the url or the path
 * @param string $currentDirectory the directory of the url
 * @param bool|int|null $responseType a `ResponseType`: `ResponseType::JSON` decodes the json, the content otherwise
 * @throws CssException when the file does not exist
 */
function load(string|array $url, ?string $currentDirectory = '.', bool|int|null $responseType = false): string|array {}

/**
 * The error of a function of the parser.
 */
class CssException extends \Exception {}

/**
 * A file imports a file that is being imported: `a.css` imports `b.css` that imports `a.css`.
 */
class CircularImportException extends CssException
{
    /**
     * The files being imported, from the stylesheet to the file imported again.
     *
     * @return string[]
     */
    public function getFiles(): array {}
}

/**
 * An arena of nodes: the AST of the parser. A node is an id of its arena, see `toObject()` for an object view.
 *
 * The columns: `getType()`, `getParent()`, ... and the properties `dataTypes`, `parents`, ... (copies).
 * The other methods are the methods of the `AstArena` of the javascript bindings.
 *
 * @property-read int $root the root stylesheet
 * @property-read int $current the last allocated node
 * @property-read bool $transferred
 * @property-read array{cache: mixed, count: int} $stringTable
 * @property-read int $stringEpoch
 * @property-read array<int, array> $errors the validation errors by node id
 * @property-read array<int, int> $inputLengths
 * @property-read int[] $dataTypes
 * @property-read int[] $parents
 * @property-read int[] $nextSibling
 * @property-read int[] $previousSibling
 * @property-read int[] $firstToken
 * @property-read int[] $lastToken
 * @property-read int[] $firstChild
 * @property-read int[] $lastChild
 * @property-read int[] $name
 * @property-read int[] $stringValue
 * @property-read float[] $numericValue
 * @property-read int[] $unit
 * @property-read int[] $flags
 * @property-read int[] $colorType
 * @property-read int[] $spans
 *
 * @method int allocate()
 * @method mixed recycle(mixed ...$args)
 * @method int internString(string $str)
 * @method int stringId(string $str)
 * @method int stringLength(int $id)
 * @method int stringCodeAt(int $id, int $index)
 * @method int stringIndexOf(int $id, int $code)
 * @method bool stringEquals(int $id, string $str)
 * @method bool stringEqualsIgnoreCase(int $id, string $str)
 * @method bool stringStartsWith(int $id, string $str)
 * @method int lowerStringId(int $id)
 * @method int normalizeNameId(int $id)
 * @method int atRuleNameId(int $id)
 * @method mixed stringFlag(mixed ...$args)
 * @method string stringText(int $id)
 * @method mixed releaseSourceCodes(mixed ...$args)
 * @method int getStringCount()
 * @method void setFirstChild(int $id, int $child)
 * @method void setLastChild(int $id, int $child)
 * @method void setNextSibling(int $id, int $sibling)
 * @method void setPreviousSibling(int $id, int $sibling)
 * @method void setFirstToken(int $id, int $token)
 * @method int|null getChildAt(int|AstArenaNode $id, int $index)
 * @method int|null getTokenAt(int|AstArenaNode $id, int $index)
 * @method mixed setChildAt(int|AstArenaNode $id, int $index, int $child)
 * @method int fieldList(int $id, int $field)
 * @method bool hasField(int $id, int $field)
 * @method int field(int $id, int $field)
 * @method int[] fieldTokens(int $id, int $field)
 * @method mixed setField(int $id, int $field, mixed $value)
 * @method mixed appendField(int $id, int $field, mixed $value)
 * @method mixed setLeft(int $id, mixed $value)
 * @method mixed getLeft(int $id)
 * @method mixed setRight(int $id, mixed $value)
 * @method mixed getRight(int $id)
 * @method mixed setOp(int $id, mixed $value)
 * @method mixed getOp(int $id)
 * @method mixed setOp2(int $id, mixed $value)
 * @method mixed getOp2(int $id)
 * @method mixed setSpan(mixed ...$args)
 * @method mixed copySpan(mixed ...$args)
 * @method int getSourceId(int $id)
 * @method int getSpanStart(int $id)
 * @method int getSpanEnd(int $id)
 * @method mixed setSpandStart(mixed ...$args)
 * @method mixed setSpanEnd(mixed ...$args)
 * @method string resolveString(int $id)
 * @method mixed detach(int|AstArenaNode $id)
 * @method int getValueParent(int $id)
 * @method int getValueOwner(int $id)
 * @method int|null find(int|AstArenaNode $id, callable $predicate)
 * @method int[] findAll(int|AstArenaNode $id, callable $predicate)
 * @method int|null findLast(int|AstArenaNode $id, callable $predicate)
 * @method mixed findByValue(int|AstArenaNode $id, callable $predicate)
 * @method int|null findValue(int|AstArenaNode $id, callable $predicate)
 * @method int[] subTokens(int|AstArenaNode $id)
 * @method int|null findChild(int|AstArenaNode $id, callable $predicate)
 * @method int|null findToken(int|AstArenaNode $id, callable $predicate)
 * @method int[] siblings(int|AstArenaNode $id)
 * @method int[] children(int|AstArenaNode $id)
 * @method int[] tokens(int|AstArenaNode $id)
 * @method int tokenCount(int|AstArenaNode $id)
 * @method mixed setChildren(int|AstArenaNode $id, int[] $children)
 * @method mixed setChildList(int|AstArenaNode $id, int[] $children)
 * @method mixed setTokens(int|AstArenaNode $id, int[] $tokens)
 * @method mixed setTokenList(int|AstArenaNode $id, int[] $tokens)
 * @method mixed moveChildren(mixed ...$args)
 * @method mixed appendChildren(int|AstArenaNode $id, int[] $children)
 * @method mixed appendChildList(int|AstArenaNode $id, int[] $children)
 * @method mixed appendTokens(int|AstArenaNode $id, int[] $tokens)
 * @method mixed appendTokenList(int|AstArenaNode $id, int[] $tokens)
 * @method mixed appendChild(int|AstArenaNode $id, int $child)
 * @method mixed appendToken(int|AstArenaNode $id, int $token)
 * @method mixed prependTokens(int|AstArenaNode $id, int[] $tokens)
 * @method bool equalsIgnoreCase(mixed ...$args)
 * @method bool startsWith(mixed ...$args)
 * @method mixed resize(int $size)
 * @method mixed compactStrings()
 * @method mixed mark(int $id)
 * @method bool isMarked(int $id)
 * @method mixed release(int $id)
 * @method array|null getErrors(int $id)
 * @method void setErrors(int $id, array|null $errors)
 * @method int childCount(int|AstArenaNode $id)
 * @method int[] walkIds(int|AstArenaNode $id)
 * @method int internRange(string $codes, int $start, int $end, int $source)
 * @method mixed setSourceText(int $source, string $text)
 * @method int getCapacity()
 * @method int getLastId()
 * @method int getState(int $id)
 * @method mixed setState(int $id, int $state)
 * @method bool isInvalid(int $id)
 * @method int sourceIndex(mixed ...$args)
 * @method mixed setLocation(mixed ...$args)
 * @method mixed setTokenLocation(mixed ...$args)
 * @method mixed copyLocation(int $from, int $to)
 * @method mixed spanLocation(mixed ...$args)
 * @method bool hasLocation(int $id)
 * @method array|null getLocation(int $id)
 * @method mixed getSource(int $id)
 * @method int createStyleSheet()
 * @method int createRule(string $selector, ?array $children = null, mixed ...$args)
 * @method int createAtRule(string $name, ?string $value = null, ?array $children = null, mixed ...$args)
 * @method int createDeclaration(int $type, string $name, array $values, mixed ...$args)
 * @method int createComment(mixed ...$args)
 * @method int createToken(int $type, mixed ...$args)
 * @method int createColor(mixed ...$args)
 * @method int createFunction(mixed ...$args)
 * @method int createList(mixed ...$args)
 * @method int createBinaryExpression(mixed ...$args)
 * @method int createFraction(mixed ...$args)
 * @method bool hasFraction(int $id)
 * @method mixed getFraction(int $id)
 * @method mixed setFraction(int $id, mixed ...$args)
 * @method mixed numerator(int $id)
 * @method mixed denominator(int $id)
 * @method mixed setStr(int $id, string $value)
 * @method mixed setUnitString(int $id, string $unit)
 * @method bool isNumeric(int $id)
 * @method mixed replaceToken(mixed ...$args)
 * @method mixed take(mixed ...$args)
 * @method int copyToken(mixed ...$args)
 * @method mixed resetToken(mixed ...$args)
 * @method int fromObject(array $node, mixed ...$args)
 * @method array toPlainObject(int|AstArenaNode $id, mixed ...$args)
 * @method array tokenToObject(int|AstArenaNode $id)
 * @method int cloneNode(int|AstArenaNode $id, mixed ...$args)
 * @method int clone(int|AstArenaNode $id, bool $deep = true)
 * @method int indexOf(mixed ...$args)
 * @method mixed insertBefore(mixed ...$args)
 * @method mixed insertAfter(mixed ...$args)
 * @method mixed prependChildren(int|AstArenaNode $id, int[] $children)
 * @method mixed replaceChild(mixed ...$args)
 * @method bool hasChildren(int|AstArenaNode $id)
 * @method mixed setSelector(int|AstArenaNode $id, string $selector)
 * @method mixed setNameString(int|AstArenaNode $id, string $name)
 * @method mixed setValueString(int|AstArenaNode $id, string $value)
 * @method mixed expand(mixed ...$args)
 * @method mixed replaceCompound(mixed ...$args)
 * @method int import(AstArena $source, int|AstArenaNode $id, bool $deep = true)
 */
final class AstArena
{
    /**
     * @param int|null $size the initial capacity (nodes)
     */
    public function __construct(?int $size = 4096) {}

    /**
     * the names of the columns, by index
     *
     * @return string[]
     */
    public static function columns(): array {}

    /**
     * an object view of a node
     */
    public function toObject(int|AstArenaNode $id): AstArenaNode {}

    /**
     * Parse css with the options of the stylesheet of the arena, and append its nodes to the stylesheet: it acts as
     * calling `parse()` with the css. The stylesheet is the one of the last `parse()` or `transform()` of the arena.
     *
     * @return ParseResult the stylesheet (`ast`), with the errors and the stats of the css
     * @throws CssException when the arena was not created by the parser
     */
    public function appendText(string $input): ParseResult {}

    /**
     * Load a file, parse it with the options of the stylesheet of the arena, and append its nodes to the stylesheet. The
     * urls and the imports of the file are resolved against the file.
     *
     * @param string $file the path or the url of the file
     * @return ParseResult the stylesheet (`ast`), with the errors and the stats of the file
     * @throws CssException when the arena was not created by the parser, or the file does not exist
     */
    public function appendFile(string $file): ParseResult {}

    /**
     * Renumber the nodes in document order.
     *
     * @param array|null $errors the errors of a result: their nodes are updated
     * @return int[] the new id of the nodes, by old id
     */
    public function compact(?array &$errors = null): array {}

    /**
     * Renumber the nodes in document order, then release the unused memory.
     *
     * @param array|null $errors the errors of a result: their nodes are updated
     * @return int[] the new id of the nodes, by old id
     */
    public function trim(?array &$errors = null): array {}

    /**
     * The nodes of a tree: an iterator of node ids. An exception thrown by the filter ends the walk and is thrown again.
     *
     * @param int|AstArenaNode $node the root of the walk
     * @param callable|array|null $filter `fn (AstArena $arena, int $node): ?int`, it returns a `WalkerOptionEnum` or
     * null. Or the options: `['filter' => ..., 'reverse' => false, 'children' => true, 'attributes' => false]`,
     * `attributes` also returns the value tokens
     * @param bool $reverse walk the children from the last one
     */
    public function walk(int|AstArenaNode $node, callable|array|null $filter = null, ?bool $reverse = false): Walker {}

    /**
     * The tokens of a value, the arguments of the functions included: an iterator of token ids. An exception thrown by
     * the filter ends the walk and is thrown again.
     *
     * @param int|AstArenaNode|array $tokens a node, or a list of tokens
     * @param callable|array|null $filter `fn (AstArena $arena, int $token, int $event): int|array|null`, it returns a
     * `WalkerOptionEnum`, the tokens to walk next, or null. Or the options: `['fn' => ..., 'type' => ..., 'event' =>
     * WalkerEvent::Enter]`, `type` is the type of the tokens given to the filter, a list of types or a callable
     * @param bool $reverse walk the tokens from the last one
     */
    public function walkValues(int|AstArenaNode|array $tokens, callable|array|null $filter = null, ?bool $reverse = false): Walker {}

    public function getType(int $id): int {}

    public function typeOf(?int $id): ?int {}

    public function setType(int $id, int $typ): void {}

    public function setName(int $id, int $nameId): void {}

    public function setValue(int $id, int $valueId): void {}

    public function setNumericValue(int $id, float $value): void {}

    public function getNumericValue(int $id): int|float {}

    public function setUnit(int $id, int $unit): void {}

    public function setParent(int $id, int $parentId): void {}

    public function getParent(int $id): int {}

    public function getFirstChild(int $id): int {}

    public function getLastChild(int $id): int {}

    public function getNextSibling(int $id): int {}

    public function getPreviousSibling(int $id): int {}

    public function getFirstToken(int $id): int {}

    public function getLastToken(int $id): int {}

    public function setColorType(int $id, int $colorType): void {}

    public function getColorType(int $id): int {}

    public function setFlags(int $id, int $flags): void {}

    public function getFlags(int $id): int {}

    public function hasFlags(int $id, int $flag): bool {}

    /** the name of a node or a token */
    public function getName(int|AstArenaNode $id): string {}

    /** the selector of a rule: its name */
    public function getSelector(int|AstArenaNode $id): string {}

    /** the string value of a token */
    public function getValue(int|AstArenaNode $id): string {}

    /** the unit of a dimension */
    public function getUnit(int|AstArenaNode $id): string {}

    /** the string value of a token */
    public function str(int|AstArenaNode $id): string {}

    public function __call(string $name, array $args): mixed {}

    public function __get(string $name): mixed {}

    public function __isset(string $name): bool {}
}

/**
 * An object view of a node: its properties are read from and written to the arena.
 *
 * @property int $typ
 * @property mixed $nam
 * @property mixed $sel
 * @property mixed $val
 * @property AstArenaNode[]|null $chi
 * @property AstArenaNode[]|null $tokens
 * @property mixed $unit
 * @property mixed $cal
 * @property mixed $attr
 * @property mixed $kin
 * @property mixed $sign
 * @property mixed $op
 * @property mixed $op1
 * @property mixed $op2
 * @property mixed $l
 * @property mixed $r
 * @property array{sta: int, end: int, srcId: int}|null $loc
 * @property int|null $state
 * @property array|null $errors
 * @property AstArenaNode|null $parent
 */
final class AstArenaNode implements \JsonSerializable
{
    public function __construct(AstArena $arena, int $id) {}

    /**
     * the arena of the node
     */
    public function getArena(): AstArena {}

    /**
     * the id of the node in its arena
     */
    public function getId(): int {}

    /**
     * the plain object of the node
     */
    public function toJson(): array {}

    public function jsonSerialize(): mixed {}

    public function __get(string $name): mixed {}

    public function __set(string $name, mixed $value): void {}

    public function __isset(string $name): bool {}
}

/**
 * The iterator of a walk. A walk cannot be restarted.
 */
final class Walker implements \Iterator
{
    public function current(): mixed {}

    public function key(): int {}

    public function next(): void {}

    public function rewind(): void {}

    public function valid(): bool {}
}

/**
 * The result of `parse()` (read-only).
 *
 * @property-read int $ast the stylesheet
 * @property-read AstArena $arena the arena of the stylesheet
 * @property-read array $errors
 * @property-read array $stats
 * @property-read array<string, string>|null $mapping the css modules: the names by local name
 * @property-read array<string, int>|null $cssModuleVariables
 * @property-read array<string, array<string, string>>|null $importMapping
 */
final class ParseResult implements \JsonSerializable
{
    public function toArray(): array {}

    public function jsonSerialize(): mixed {}

    public function __get(string $name): mixed {}

    public function __isset(string $name): bool {}

    /**
     * @throws \Error the result is read-only
     */
    public function __set(string $name, mixed $value): void {}
}

/**
 * The result of `render()` (read-only).
 *
 * @property-read string $code the css
 * @property-read array $errors
 * @property-read array $stats
 * @property-read SourceMap|null $map the source map, when it is enabled (the `sourcemap` option)
 */
final class RenderResult implements \JsonSerializable
{
    public function toArray(): array {}

    public function jsonSerialize(): mixed {}

    public function __get(string $name): mixed {}

    public function __isset(string $name): bool {}

    /**
     * @throws \Error the result is read-only
     */
    public function __set(string $name, mixed $value): void {}
}

/**
 * The result of `transform()` (read-only).
 *
 * @property-read string $code the css
 * @property-read array $errors the errors of the parser, then the errors of the renderer
 * @property-read array $stats
 * @property-read SourceMap|null $map the source map, when it is enabled (the `sourcemap` option)
 * @property-read int $ast the stylesheet
 * @property-read AstArena $arena the arena of the stylesheet
 * @property-read array<string, string>|null $mapping the css modules: the names by local name
 * @property-read array<string, int>|null $cssModuleVariables
 * @property-read array<string, array<string, string>>|null $importMapping
 * @property-read array<string, string>|null $revMapping
 */
final class TransformResult implements \JsonSerializable
{
    public function toArray(): array {}

    public function jsonSerialize(): mixed {}

    public function __get(string $name): mixed {}

    public function __isset(string $name): bool {}

    /**
     * @throws \Error the result is read-only
     */
    public function __set(string $name, mixed $value): void {}
}

/**
 * A source map (version 3).
 */
final class SourceMap implements \JsonSerializable, \Stringable
{
    /**
     * @param string|array|null $sourcemaps a source map: its json or its array
     */
    public function __construct(string|array|null $sourcemaps = null) {}

    /**
     * kept for compatibility: the positions are computed by `find()`
     */
    public function computePositions(): void {}

    /**
     * the original position of a position of the generated css
     */
    public function find(int $line, int $column): mixed {}

    /**
     * the source map as a data url
     */
    public function toUrl(): string {}

    /**
     * the source map as an array
     */
    public function toJson(): array {}

    public function jsonSerialize(): mixed {}

    /**
     * the source map as json
     */
    public function __toString(): string {}
}

/**
 * The declarations of a rule, the duplicates removed and the shorthands computed: an iterator of declaration nodes.
 */
final class PropertyList implements \Iterator
{
    public function __construct(AstArena $arena, ?array $options = null) {}

    public function addDeclaration(int|AstArenaNode $declaration): static {}

    /**
     * the declarations
     *
     * @return int[]
     */
    public function toArray(): array {}

    public function current(): mixed {}

    public function key(): int {}

    public function next(): void {}

    public function rewind(): void {}

    public function valid(): bool {}
}
