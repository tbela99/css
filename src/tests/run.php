<?php
// The test runner of the extension, with no dependency: it runs on every version of PHP that the extension supports.
//
//   php -d extension=/path/to/css_parser.so src/tests/run.php [--part=i/n] [filter]
//
// It runs the tests of the classes *Test of src/tests (TestCase.php), with the tests of rust-css-parser (specs/). With a
// filter, only the tests whose name (Class::method) contains it. --part=i/n runs one test of n (1 <= i <= n): n processes
// run the suite. A warning, a notice or a deprecation fails the test.
// A test that calls markTestSkipped() is reported as skipped, with its reason: it does not fail the run.
// The exit code is 0 when every test passes.

declare(strict_types=1);

namespace TBela\CSS\Tests;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use Throwable;

// CSS_PARSER_WASM=1: the tests run the WebAssembly package (tbela/css-wasm: CSS_WASM_PACKAGE, or ../css-wasm next to
// this repository) instead of the extension
if (getenv('CSS_PARSER_WASM')) {
    if (extension_loaded('css_parser')) {
        fwrite(STDERR, "CSS_PARSER_WASM: the css_parser extension is loaded, it would replace the package: php -n src/tests/run.php\n");
        exit(1);
    }

    require (getenv('CSS_WASM_PACKAGE') ?: dirname(__DIR__, 3) . '/css-wasm') . '/autoload.php';
}

if (!extension_loaded('css_parser') && !function_exists('TBela\\CSS\\transform')) {
    fwrite(STDERR, "the css_parser extension is not loaded: php -d extension=/path/to/css_parser.so src/tests/run.php\n");
    exit(1);
}

error_reporting(E_ALL);
ini_set('display_errors', 'stderr');
ini_set('memory_limit', '-1');

// the warnings, the notices and the deprecations fail the tests
set_error_handler(function (int $level, string $message, string $file, int $line): bool {
    if ((error_reporting() & $level) === 0) {
        return false;
    }

    throw new \ErrorException($message, 0, $level, $file, $line);
});

require_once __DIR__ . '/TestCase.php';
require_once __DIR__ . '/SpecTestCase.php';

$arguments = array_slice($argv, 1);
$part = [1, 1];

foreach ($arguments as $i => $argument) {
    if (preg_match('/^--part=(\d+)\/(\d+)$/', $argument, $match) && $match[1] >= 1 && $match[1] <= $match[2]) {
        $part = [(int) $match[1], (int) $match[2]];
        unset($arguments[$i]);
    } elseif (str_starts_with($argument, '--')) {
        fwrite(STDERR, "unknown option: $argument\n");
        exit(1);
    }
}

$filter = array_values($arguments)[0] ?? null;
$files = [];

foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
    // the fixtures are not tests
    if (str_ends_with($file->getFilename(), 'Test.php') && !str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'files' . DIRECTORY_SEPARATOR) && !str_contains($file->getPathname(), DIRECTORY_SEPARATOR . 'fixtures' . DIRECTORY_SEPARATOR)) {
        $files[] = $file->getPathname();
    }
}

sort($files);

foreach ($files as $file) {
    require_once $file;
}

$tests = [];

foreach (get_declared_classes() as $class) {
    $reflection = new ReflectionClass($class);

    if (!$reflection->isSubclassOf(TestCase::class) || $reflection->isAbstract() || !str_ends_with($class, 'Test')) {
        continue;
    }

    foreach ($reflection->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
        if ($method->getDeclaringClass()->getName() === $class && str_starts_with($method->getName(), 'test')) {
            $name = "$class::{$method->getName()}";

            if ($filter === null || str_contains($name, $filter)) {
                $dox = $method->getAttributes(TestDox::class)[0] ?? null;
                $tests[] = [$class, $method->getName(), $dox === null ? $name : $name . ' (' . $dox->newInstance()->text . ')'];
            }
        }
    }
}

$tests = array_values(array_filter($tests, fn (int $i): bool => $i % $part[1] === $part[0] - 1, ARRAY_FILTER_USE_KEY));
$failures = [];
$skipped = [];
$start = microtime(true);
$count = 0;

foreach ($tests as [$class, $method, $name]) {
    try {
        (new $class())->run($method);
        echo '.';
    } catch (Skipped $e) {
        echo 'S';
        $skipped[] = [$name, $e->getMessage()];
    } catch (AssertionFailed $e) {
        echo 'F';
        $failures[] = [$name, 'failure', $e];
    } catch (Throwable $e) {
        echo 'E';
        $failures[] = [$name, 'error', $e];
    }

    if (++$count % 80 === 0) {
        printf(" %d / %d\n", $count, count($tests));
    }
}

printf("\n\nTime: %.2f s, Memory: %.2f MB\n", microtime(true) - $start, memory_get_peak_usage(true) / 1048576);

foreach ($failures as $i => [$name, $kind, $e]) {
    printf("\n%d) %s: %s\n", $i + 1, $kind, $name);

    if ($kind === 'failure') {
        // the line of the test that failed
        foreach ($e->getTrace() as $frame) {
            if (isset($frame['file']) && $frame['file'] !== __DIR__ . DIRECTORY_SEPARATOR . 'TestCase.php' && $frame['file'] !== __DIR__ . DIRECTORY_SEPARATOR . 'SpecTestCase.php') {
                printf("%s:%d\n", $frame['file'], $frame['line']);
                break;
            }
        }

        echo $e->getMessage(), "\n";
    } else {
        echo $e::class, ': ', $e->getMessage(), "\n", $e->getFile(), ':', $e->getLine(), "\n", $e->getTraceAsString(), "\n";
    }
}

foreach ($skipped as [$name, $reason]) {
    printf("\nskipped: %s\n%s\n", $name, $reason);
}

if (count($tests) === 0) {
    echo "\nno test\n";
    exit(1);
}

printf(
    "\n%s (%d tests, %d assertions%s%s)\n",
    $failures === [] ? 'OK' : 'FAILURES!',
    count($tests),
    TestCase::$assertions,
    $failures === [] ? '' : ', ' . count($failures) . ' failed',
    $skipped === [] ? '' : ', ' . count($skipped) . ' skipped'
);
exit($failures === [] ? 0 : 1);
