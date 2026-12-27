<?php
// The inputs: the lists of css and of files, bundle(), appendText() and appendFile(), the files of the input source maps

declare(strict_types=1);

namespace TBela\CSS\Tests;

use RangeException;
use TBela\CSS\AstArena;
use TBela\CSS\CircularImportException;
use TBela\CSS\CssException;
use TBela\CSS\EnumToken;
use TBela\CSS\Features;
use TBela\CSS\ParseResult;
use TBela\CSS\ResponseType;
use TBela\CSS\WalkerEvent;
use TBela\CSS\WalkerOptionEnum;

use function TBela\CSS\bundle;
use function TBela\CSS\parse;
use function TBela\CSS\parseString;
use function TBela\CSS\render;
use function TBela\CSS\renderValue;
use function TBela\CSS\transform;

final class InputTest extends TestCase
{
    private ?string $directory = null;

    protected function tearDown(): void
    {
        if ($this->directory !== null) {
            array_map('unlink', [...glob("$this->directory/sub/*"), ...array_filter(glob("$this->directory/*"), 'is_file')]);
            @rmdir("$this->directory/sub");
            rmdir($this->directory);
        }
    }

    /** a temporary directory with files */
    private function fixtures(array $files): string
    {
        $this->directory = sys_get_temp_dir() . '/css-parser-php-' . bin2hex(random_bytes(6));
        mkdir("$this->directory/sub", recursive: true);

        foreach ($files as $name => $content) {
            file_put_contents("$this->directory/$name", $content);
        }

        return $this->directory;
    }

    /** run a function with a log file: its result and the log */
    private function logged(callable $function): array
    {
        $log = tempnam(sys_get_temp_dir(), 'css');
        $previous = ini_set('error_log', $log);

        try {
            return [$function(), file_get_contents($log)];
        } finally {
            ini_set('error_log', (string) $previous);
            unlink($log);
        }
    }

    public function testTheInputsOfAListAreMerged(): void
    {
        $inputs = ['.a{color:red}', '.b{color:blue}', '.a{width:1px}'];
        $result = transform(['input' => $inputs, 'features' => Features::DEFAULT & ~Features::MINIFY_AST]);

        $this->assertSame('.a{color:red}.b{color:blue}.a{width:1px}', $result->code);
        $this->assertSame([], $result->errors);
        $this->assertCount(2, $result->stats['inputs']);
        $this->assertSame(array_sum(array_map('strlen', $inputs)), $result->stats['bytesIn']);

        $result = parse(['input' => $inputs]);
        $this->assertSame(3, $result->arena->childCount($result->ast));
        $this->assertSame('', transform(['input' => []])->code);
        $this->assertSame('.a{color:red}', transform(['input' => ['.a{color:red}']])->code);
    }

    public function testTheFilesOfAListAreMerged(): void
    {
        $directory = $this->fixtures(['a.css' => '.a{background:url(a.png)}', 'sub/b.css' => '@import "c.css";.b{color:blue}', 'sub/c.css' => '.c{color:red}']);
        $files = ["$directory/a.css", "$directory/sub/b.css"];

        $this->assertSame('.a{background:url(a.png)}.c{color:red}.b{color:blue}', transform(['file' => $files, 'resolveImport' => true, 'output' => "$directory/out.css"])->code);

        // the loader is called with every file
        $loaded = [];
        $result = parse(['file' => ['x.css', 'y.css'], 'load' => function (string $file) use (&$loaded): string {
            $loaded[] = $file;

            return '.' . basename($file, '.css') . '{color:red}';
        }]);

        $this->assertSame(['x.css', 'y.css'], $loaded);
        $this->assertSame('.x,.y{color:red}', render($result->arena, $result->ast)->code);
    }

    public function testBundle(): void
    {
        $directory = $this->fixtures(['a.css' => '@import "sub/c.css";.a{color:green}', 'sub/b.css' => '@import "c.css";.b{color:blue}', 'sub/c.css' => '.c{color:red}']);

        $this->assertSame('.c{color:red}.a{color:green}', bundle("$directory/a.css")->code);
        $this->assertSame('.c{color:red}.b{color:blue}', bundle(['file' => "$directory/sub/b.css"])->code);
        $this->assertSame(".c {\n color: red\n}\n.a {\n color: green\n}", bundle(["$directory/a.css"], ['beautify' => true])->code);
        $this->assertStringContainsString('@import', bundle("$directory/a.css", ['resolveImport' => false])->code);
        $this->assertSame('.x{color:red}', bundle(['input' => '.x { color: red }'])->code);
        // the second argument has the last word
        $this->assertStringContainsString('@import', bundle(['file' => "$directory/a.css", 'resolveImport' => true], ['resolveImport' => false])->code);

        // a list is a list of files, never css
        try {
            bundle('.a{color:red}');
            $this->fail('no exception');
        } catch (CssException $e) {
            $this->assertStringStartsWith('File not found: ', $e->getMessage());
        }
    }

    public function testACircularImport(): void
    {
        $directory = $this->fixtures(['a.css' => '@import "b.css";.a{color:red}', 'b.css' => '@import "a.css";.b{color:red}']);

        try {
            bundle("$directory/a.css");
            $this->fail('no exception');
        } catch (CircularImportException $e) {
            $this->assertInstanceOf(CssException::class, $e);
            $this->assertStringStartsWith('circular @import: ', $e->getMessage());
            $this->assertSame(['a.css', 'b.css', 'a.css'], array_map('basename', $e->getFiles()));
        }
    }

    public function testAppendText(): void
    {
        $result = parse('.a { color: red }', ['beautify' => true]);
        $appended = $result->arena->appendText('.b { color: blue } @foo bar;');

        $this->assertInstanceOf(ParseResult::class, $appended);
        $this->assertSame($result->arena, $appended->arena);
        $this->assertSame($result->ast, $appended->ast);
        $this->assertSame(2, $result->arena->childCount($result->ast) - 1);
        // the errors of the css, not of the stylesheet
        $this->assertCount(1, $appended->errors);
        $this->assertStringStartsWith('.a{color:red}.b{color:blue}', render($result->arena, $result->ast)->code);
        $this->assertSame([], $result->errors);

        // the options of the stylesheet: the visitor, and the deprecated options without their warnings again
        $count = 0;
        $result = transform('.a{color:red}', ['removePrefix' => true, 'visitor' => ['Declaration' => function () use (&$count) {
            $count++;
        }]]);
        $this->assertCount(1, $result->errors);
        $this->assertSame([], $result->arena->appendText('.b{-webkit-border-radius:1px}')->errors);
        $this->assertSame(2, $count);
        $this->assertSame('.a{color:red}.b{border-radius:1px}', render($result->arena, $result->ast)->code);

        // an arena that the parser did not create
        try {
            (new AstArena())->appendText('.a{color:red}');
            $this->fail('no exception');
        } catch (CssException $e) {
            $this->assertSame('appendText(): the arena was not created by the parser', $e->getMessage());
        }
    }

    public function testAppendFile(): void
    {
        $directory = $this->fixtures(['a.css' => '.a{color:red}', 'sub/b.css' => '@import "c.css";.b{color:blue}', 'sub/c.css' => '.c{color:green}']);
        $result = parse(['file' => "$directory/a.css", 'resolveImport' => true]);
        $result->arena->appendFile("$directory/sub/b.css");

        $this->assertSame('.a{color:red}.c{color:green}.b{color:blue}', render($result->arena, $result->ast)->code);

        $this->expectMessage(CssException::class, 'File not found: ', fn () => $result->arena->appendFile("$directory/missing.css"));
        $this->expectMessage(CssException::class, 'appendFile(): ', fn () => (new AstArena())->appendFile('a.css'));
    }

    private function expectMessage(string $class, string $message, callable $function): void
    {
        try {
            $function();
        } catch (\Throwable $e) {
            $this->assertInstanceOf($class, $e);
            $this->assertStringStartsWith($message, $e->getMessage());

            return;
        }

        $this->fail('no exception');
    }

    public function testTheFileOfTheInputSourceMap(): void
    {
        $map = ['version' => 3, 'sources' => ['a.scss'], 'sourcesContent' => [null], 'names' => [], 'mappings' => 'AAAA'];
        $directory = $this->fixtures(['a.css' => ".a{color:red}\n/*# sourceMappingURL=a.css.map */", 'a.css.map' => json_encode($map), 'bad.css' => ".a{color:red}\n/*# sourceMappingURL=missing.css.map */"]);
        $sources = fn (object $result): array => array_map('basename', array_filter($result->map->toJson()['sources']));

        // the comment of the css
        $this->assertSame(['a.scss'], $sources(transform(['file' => "$directory/a.css", 'sourcemap' => true])));
        // the option: a path relative to the working directory
        $this->assertSame(['a.scss'], $sources(transform('.a{color:red}', ['sourcemap' => true, 'inputSourceMap' => 'a.css.map', 'cwd' => $directory])));

        // a loader returns the array of the map, or its json
        foreach ([$map, json_encode($map)] as $content) {
            $loaded = [];
            $result = transform(".a{color:red}\n/*# sourceMappingURL=x.css.map */", ['sourcemap' => true, 'load' => function (string $url, string $directory, mixed $type) use (&$loaded, $content) {
                $loaded[] = [basename($url), $directory, $type];

                return $content;
            }]);
            $this->assertSame([['x.css.map', '.', ResponseType::JSON]], $loaded);
            $this->assertSame(['a.scss'], $sources($result));
        }

        // a file that cannot be loaded: the error is logged, the css is rendered
        [$result, $log] = $this->logged(fn () => transform(['file' => "$directory/bad.css", 'sourcemap' => true]));
        $this->assertStringStartsWith('.a{color:red}', $result->code);
        $this->assertStringContainsString('missing.css.map', $log);

        [$result, $log] = $this->logged(fn () => transform('.a{color:red}/*# sourceMappingURL=x.map */', ['sourcemap' => true, 'load' => fn () => throw new RangeException('boom')]));
        $this->assertStringStartsWith('.a{color:red}', $result->code);
        $this->assertStringContainsString('boom', $log);

        // no source map: the file is not read
        [, $log] = $this->logged(fn () => transform(['file' => "$directory/bad.css"]));
        $this->assertSame('', $log);
    }

    public function testTheCustomMediaQueries(): void
    {
        $css = '@custom-media --small (width < 400px);@media (--small){.a{color:red}}';

        // inlined by default (Features::DEFAULT has INLINE_CUSTOM_MEDIA), kept without the feature
        $this->assertStringContainsString('@media (width<400px)', transform($css)->code);
        $this->assertStringContainsString('@media (--small)', transform($css, ['features' => Features::DEFAULT & ~Features::INLINE_CUSTOM_MEDIA])->code);
    }

    public function testTheErrorsOfTheNodes(): void
    {
        $result = parse('.a{color:red}.b{color:blue}');
        $arena = $result->arena;
        [$a, $b] = $arena->children($result->ast);

        $this->assertSame(null, $arena->getErrors($b));
        $arena->setErrors($b, [['action' => 'drop', 'message' => 'invalid', 'node' => $b]]);
        $this->assertSame('invalid', $arena->getErrors($b)[0]['message']);

        // the nodes are renumbered: the nodes of the errors too
        $errors = [['message' => 'first', 'node' => $a], ['message' => 'second', 'node' => $b], ['message' => 'no node']];
        $arena->detach($a);
        $mapping = $arena->compact($errors);
        $b = $mapping[$b];

        $this->assertSame([$b], $arena->children($result->ast));
        $this->assertSame([['message' => 'first', 'node' => null], ['message' => 'second', 'node' => $b], ['message' => 'no node']], $errors);
        $this->assertSame('invalid', $arena->getErrors($b)[0]['message']);
        $this->assertIsArray($arena->trim());
        $this->assertIsArray($arena->compact());

        $arena->setErrors($arena->children($result->ast)[0], null);
        $this->assertSame(null, $arena->getErrors($arena->children($result->ast)[0]));
    }

    public function testTheOptionsOfTheWalks(): void
    {
        $result = parse('.a{width:calc(1px + 2px)}.b{color:red}');
        $arena = $result->arena;
        $types = fn (iterable $walk): array => array_map($arena->getType(...), iterator_to_array($walk));

        // the value tokens are nodes of the walk
        $this->assertCount(5, $types($arena->walk($result->ast)));
        $this->assertTrue(in_array(EnumToken::ColorTokenType, $types($arena->walk($result->ast, ['attributes' => true])), true));
        $this->assertSame([EnumToken::StyleSheetNodeType], $types($arena->walk($result->ast, ['children' => false])));

        // the last rule first
        [$a, $b] = $arena->children($result->ast);
        $this->assertSame([$b, $a], array_values(array_intersect(iterator_to_array($arena->walk($result->ast, ['reverse' => true])), [$a, $b])));
        $this->assertSame([$b, $a], array_values(array_intersect(iterator_to_array($arena->walk($result->ast, null, true)), [$a, $b])));

        // Children: the node is not returned, its children are. Stop: the end
        $filter = fn (AstArena $arena, int $node): ?int => $arena->getType($node) === EnumToken::RuleNodeType ? WalkerOptionEnum::Children : null;
        $this->assertFalse(in_array(EnumToken::RuleNodeType, $types($arena->walk($result->ast, ['filter' => $filter])), true));
        $this->assertSame([], $types($arena->walk($result->ast, fn (): int => WalkerOptionEnum::Stop)));
        $this->assertSame([], $types($arena->walk($result->ast, [$this, 'stop'])));

        // the tokens of a type, the enter and leave events
        $declaration = $arena->children($a)[0];
        $events = [];
        $seen = iterator_to_array($arena->walkValues($declaration, [
            'type' => EnumToken::LengthTokenType,
            'event' => WalkerEvent::Enter | WalkerEvent::Leave,
            'fn' => function (AstArena $arena, int $token, int $event) use (&$events): void {
                $events[] = [renderValue($arena, $token), $event];
            },
        ]));

        $this->assertSame([], array_filter($events, fn (array $event): bool => !str_ends_with($event[0], 'px')));
        $this->assertSame([WalkerEvent::Enter, WalkerEvent::Leave], array_values(array_unique(array_column($events, 1))));

        $calls = 0;
        $count = function () use (&$calls): void {
            $calls++;
        };
        iterator_to_array($arena->walkValues($declaration, ['type' => fn (AstArena $arena, int $token): bool => false, 'fn' => $count]));
        $this->assertSame(0, $calls);
        iterator_to_array($arena->walkValues($declaration, ['type' => [EnumToken::ColorTokenType, EnumToken::LengthTokenType], 'fn' => $count]));
        $this->assertTrue($calls > 0);
        $this->assertTrue(count($seen) > 0);

        // a list of tokens, from the last one
        ['arena' => $arena, 'tokens' => $tokens] = parseString(null, 'red blue');
        $this->assertSame($tokens, iterator_to_array($arena->walkValues($tokens)));
        $this->assertSame(array_reverse($tokens), iterator_to_array($arena->walkValues($tokens, null, true)));
    }

    public function stop(): int
    {
        return WalkerOptionEnum::Stop;
    }

    public function testTheExceptionOfAFilterEndsTheWalk(): void
    {
        $result = parse('.a{color:red}.b{color:blue}');
        $arena = $result->arena;
        $calls = 0;
        $throw = function () use (&$calls): void {
            $calls++;

            throw new RangeException('boom');
        };

        foreach ([$arena->walk($result->ast, $throw), $arena->walkValues($arena->children($arena->children($result->ast)[0])[0], $throw)] as $i => $walker) {
            $this->expectMessage(RangeException::class, 'boom', fn () => $walker->current());
            $this->assertSame($i + 1, $calls);
            $this->assertFalse($walker->valid());
        }

        // in a visitor, the exception is thrown by transform()
        $this->expectMessage(RangeException::class, 'boom', fn () => transform('.a{color:red}', ['visitor' => ['Rule' => function (AstArena $arena, int $node) use ($throw): void {
            iterator_to_array($arena->walk($node, $throw));
        }]]));
    }

    public function testNestedWalks(): void
    {
        $result = parse('.a{color:red}.b{color:blue}');
        $arena = $result->arena;
        $inner = $arena->walk($result->ast);
        $seen = [$inner->current()];

        // a walk that goes on in the filter of another walk, then after it
        $outer = iterator_to_array($arena->walk($result->ast, function () use ($inner, &$seen): void {
            if (count($seen) < 3) {
                $inner->next();
                $seen[] = $inner->current();
            }
        }));

        for ($inner->next(); $inner->valid(); $inner->next()) {
            $seen[] = $inner->current();
        }

        $this->assertSame($outer, $seen);
        $this->assertSame(iterator_to_array($arena->walk($result->ast)), $seen);

        // the walk keeps its arena
        $walker = parse('.a{color:red}')->arena->walk(1);
        $this->assertCount(3, iterator_to_array($walker));
    }
}
