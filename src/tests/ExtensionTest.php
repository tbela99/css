<?php
// The extension: its memory and its stubs

declare(strict_types=1);

namespace TBela\CSS\Tests;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionExtension;

use function TBela\CSS\transform;

final class ExtensionTest extends TestCase
{
    public function testTheArenasAreReleased(): void
    {
        $css = str_repeat('.a{color:red;width:calc(1px + 2px)} ', 200);
        $before = null;

        for ($i = 0; $i < 300; $i++) {
            $result = transform($css, ['visitor' => ['Declaration' => fn ($arena, $node) => $node]]);

            foreach ($result->arena->walk($result->ast, fn () => null) as $k => $id) {
                if ($k > 5) {
                    break;
                }
            }

            unset($result);

            if ($i === 50) {
                $before = getrusage()['ru_maxrss'];
            }
        }

        $growth = getrusage()['ru_maxrss'] - $before;

        // ru_maxrss: bytes on macOS, kilobytes on linux
        $this->assertLessThan(PHP_OS_FAMILY === 'Darwin' ? 16 * 1024 * 1024 : 16 * 1024, $growth, "memory growth $growth");
    }

    public function testTheStubsListTheApiOfTheExtension(): void
    {
        $extension = new ReflectionExtension('css_parser');
        $stubs = file_get_contents(__DIR__ . '/../stubs/css_parser.stub.php') . file_get_contents(__DIR__ . '/../stubs/enums.stub.php');

        preg_match_all('/^function (\w+)\(/m', $stubs, $functions);
        preg_match_all('/^(?:final )?class (\w+)/m', $stubs, $classes);

        $expected = array_map(fn ($name) => strtolower("TBela\\CSS\\$name"), $functions[1]);
        $actual = array_map('strtolower', array_keys($extension->getFunctions()));
        sort($expected);
        sort($actual);
        $this->assertSame($actual, $expected, 'functions');

        $expected = array_map(fn ($name) => "TBela\\CSS\\$name", $classes[1]);
        $actual = $extension->getClassNames();
        sort($expected);
        sort($actual);
        $this->assertSame($actual, $expected, 'classes');

        // the methods and the constants of the classes. the methods of \Exception are not listed
        foreach (array_diff($classes[1], ['CssException']) as $class) {
            preg_match('/^(?:final )?class ' . $class . '\b.*?^}/ms', $stubs, $body);
            preg_match_all('/public (?:static )?function (\w+)\(/', $body[0], $methods);

            $reflection = new ReflectionClass("TBela\\CSS\\$class");
            $expected = array_map('strtolower', $methods[1]);
            // __debugInfo() is not part of the API, the classes created by the extension have a constructor that throws
            $ignored = in_array('__construct', $expected, true) ? ['__debuginfo'] : ['__debuginfo', '__construct'];
            $actual = array_values(array_diff(array_map(fn ($method) => strtolower($method->getName()), $reflection->getMethods()), $ignored));
            sort($expected);
            sort($actual);
            $this->assertSame($actual, $expected, "methods of $class");

            foreach ($reflection->getReflectionConstants() as $constant) {
                $this->assertStringContainsString("const {$constant->getName()} = {$constant->getValue()};", $body[0], "constant $class::{$constant->getName()}");
            }
        }
    }
}
