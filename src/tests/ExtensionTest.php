<?php
// The extension: its memory and its stubs

declare(strict_types=1);

namespace TBela\CSS\Tests;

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

    /**
     * the API of the extension is the API of the stubs. Without the extension, the API of the WebAssembly package
     * (tbela/css-wasm): the same functions and the same classes, but PropertyList
     */
    public function testTheStubsListTheApiOfTheExtension(): void
    {
        $stubs = file_get_contents(__DIR__ . '/../stubs/css_parser.stub.php') . file_get_contents(__DIR__ . '/../stubs/enums.stub.php');

        preg_match_all('/^function (\w+)\(/m', $stubs, $functions);
        preg_match_all('/^(?:final )?class (\w+)/m', $stubs, $classes);

        if (extension_loaded('css_parser')) {
            $extension = new ReflectionExtension('css_parser');
            $actualFunctions = array_keys($extension->getFunctions());
            $actualClasses = $extension->getClassNames();
            // the methods that are not part of the API
            $ignored = ['__debuginfo'];
        } else {
            $classes[1] = array_values(array_diff($classes[1], ['PropertyList']));
            // the functions and the classes of the namespace, not the ones of TBela\CSS\Wasm
            $actualFunctions = array_filter(get_defined_functions()['user'], fn ($name) => preg_match('/^tbela\\\\css\\\\\w+$/i', $name) === 1);
            $actualClasses = array_values(array_filter(array_map(fn ($name) => "TBela\\CSS\\$name", $classes[1]), 'class_exists'));
            // the destructors release the handles of the module
            $ignored = ['__debuginfo', '__destruct'];
        }

        $expected = array_map(fn ($name) => strtolower("TBela\\CSS\\$name"), $functions[1]);
        $actual = array_map('strtolower', $actualFunctions);
        sort($expected);
        sort($actual);
        $this->assertSame($actual, $expected, 'functions');

        $expected = array_map(fn ($name) => "TBela\\CSS\\$name", $classes[1]);
        $actual = $actualClasses;
        sort($expected);
        sort($actual);
        $this->assertSame($actual, $expected, 'classes');

        // the methods and the constants of the classes. the methods of \Exception are not listed
        $own = fn (\ReflectionMethod $method): bool => $method->getDeclaringClass()->getName() !== 'Exception';

        foreach (array_diff($classes[1], ['CssException']) as $class) {
            preg_match('/^(?:final )?class ' . $class . '\b.*?^}/ms', $stubs, $body);
            preg_match_all('/public (?:static )?function (\w+)\(/', $body[0], $methods);

            $reflection = new ReflectionClass("TBela\\CSS\\$class");
            $expected = array_map('strtolower', $methods[1]);
            // __debugInfo() is not part of the API, the classes created by the extension have a constructor that throws
            $skipped = in_array('__construct', $expected, true) ? $ignored : [...$ignored, '__construct'];
            $actual = array_values(array_diff(array_map(fn ($method) => strtolower($method->getName()), array_filter($reflection->getMethods(\ReflectionMethod::IS_PUBLIC), $own)), $skipped));
            sort($expected);
            sort($actual);
            $this->assertSame($actual, $expected, "methods of $class");

            foreach ($reflection->getReflectionConstants(\ReflectionClassConstant::IS_PUBLIC) as $constant) {
                $this->assertStringContainsString("const {$constant->getName()} = {$constant->getValue()};", $body[0], "constant $class::{$constant->getName()}");
            }
        }
    }
}
