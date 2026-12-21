<?php
// The callables given to the extension (visitors, loaders) and the files

declare(strict_types=1);

namespace TBela\CSS\Tests;

use RangeException;
use TBela\CSS\AstArena;
use TBela\CSS\CssException;
use TBela\CSS\EnumToken;

use function TBela\CSS\load;
use function TBela\CSS\transform;

final class CallbackTest extends TestCase
{
    /** the temporary directories of the tests */
    private array $directories = [];

    protected function tearDown(): void
    {
        foreach ($this->directories as $directory) {
            array_map('unlink', glob("$directory/*"));
            rmdir($directory);
        }
    }

    /** a temporary directory with files */
    private function fixtures(array $files): string
    {
        $directory = sys_get_temp_dir() . '/css-parser-php-' . bin2hex(random_bytes(6));
        mkdir($directory);

        foreach ($files as $name => $content) {
            file_put_contents("$directory/$name", $content);
        }

        return $this->directories[] = $directory;
    }

    public function testVisitors(): void
    {
        $result = transform('.a { color: red; width: 10px }', [
            'visitor' => [
                'Declaration' => [
                    'color' => fn (AstArena $arena, int $node) => [
                        $node,
                        $arena->createDeclaration(EnumToken::DeclarationNodeType, 'height', [$arena->createToken(EnumToken::LengthTokenType, 3, 'px')], null, null),
                    ],
                ],
                'LengthTokenType' => function (AstArena $arena, int $node) {
                    $arena->setNumericValue($node, $arena->getNumericValue($node) * 2);

                    return $node;
                },
            ],
        ]);

        $this->assertSame('.a{color:red;height:6px;width:20px}', $result->code);
    }

    public function testACallableVisitorVisitsEveryNode(): void
    {
        // the javascript visitor {visitor: (arena, node) => {}} is named `visitor`: it visits the nodes and the tokens
        $count = 0;
        $visitor = function (AstArena $arena, int $node) use (&$count) {
            $count++;
        };

        $result = transform('.a { width: calc(1px + 2px) }', ['visitor' => $visitor]);

        $this->assertSame(7, $count);
        $this->assertSame([], $result->errors);

        $count = 0;
        transform('.a { width: calc(1px + 2px) }', ['visitor' => [$visitor, ['LengthTokenType' => fn () => null]]]);

        $this->assertSame(7, $count);
    }

    public function testTheExceptionsOfTheCallbacksAreThrownAgain(): void
    {
        try {
            transform('.a{color:red}', ['visitor' => ['Declaration' => function () {
                throw new RangeException('boom');
            }]]);
            $this->fail('no exception');
        } catch (RangeException $e) {
            $this->assertSame('boom', $e->getMessage());
        }
    }

    public function testFilesAndImports(): void
    {
        $directory = $this->fixtures(['a.css' => "@import \"b.css\";\n.a { color: #ff0000 }\n", 'b.css' => ".b { margin: 0px 0px }\n"]);

        $this->assertSame(".b { margin: 0px 0px }\n", load("$directory/b.css"));
        $this->assertSame(".b { margin: 0px 0px }\n", load('b.css', $directory));
        $this->assertSame('.c{color:blue}', transform(['file' => "$directory/a.css", 'load' => fn ($url, $currentDirectory, $type) => '.c{color:blue}'])->code);

        // the @import rules are resolved from the current directory
        $cwd = getcwd();
        chdir($directory);

        try {
            $this->assertSame('.b{margin:0}.a{color:red}', transform(['file' => 'a.css', 'resolveImport' => true])->code);
        } finally {
            chdir($cwd);
        }

        try {
            transform(['file' => "$directory/missing.css"]);
            $this->fail('no exception');
        } catch (CssException $e) {
            // the path is normalized: no windows drive, forward slashes
            $this->assertStringStartsWith('File not found: ', $e->getMessage());
            $this->assertStringEndsWith("/missing.css'", $e->getMessage());
        }

        // an imported file that is missing: a parse error with the message of the exception of the loader
        $errors = array_column(transform(['input' => '@import "missing.css"; .a{color:red}', 'cwd' => $directory, 'resolveImport' => true])->errors, 'message');

        $this->assertCount(1, $errors);
        $this->assertStringContainsString('File not found: ', $errors[0]);
        $this->assertStringContainsString("/missing.css'", $errors[0]);
    }

    public function testCssModules(): void
    {
        $result = transform(['file' => __DIR__ . '/fixtures/css-modules/button.css', 'module' => true]);
        // the hash of the class names depends on the path of the file
        $name = $result->mapping['button'];

        $this->assertMatchesRegularExpression('/^button_[a-z0-9]{5}_button$/', $name);
        $this->assertStringStartsWith(".$name{background-color:#007bff;color:#fff;padding:10px 20px;border:0;cursor:pointer;border-radius:4px}", $result->code);
    }
}
