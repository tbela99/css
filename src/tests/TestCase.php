<?php
// The base of the tests (run.php): the assertions that the tests use, with the names of PHPUnit. A test class is a
// class *Test that extends TestCase, a test is one of its public methods test*(): it runs on a new instance, between
// setUp() and tearDown().

declare(strict_types=1);

namespace TBela\CSS\Tests;

use Attribute;
use Exception;

/** a failed assertion */
final class AssertionFailed extends Exception
{
}

/** a skipped test: the message is the reason */
final class Skipped extends Exception
{
}

/** the name of a test in the report */
#[Attribute(Attribute::TARGET_METHOD)]
final class TestDox
{
    public function __construct(public string $text)
    {
    }
}

abstract class TestCase
{
    /** the number of assertions made by the tests */
    public static int $assertions = 0;

    /** the name of the test that runs: the name of its method */
    protected string $name = '';

    protected function setUp(): void
    {
    }

    protected function tearDown(): void
    {
    }

    /** run a test: setUp(), the test, then tearDown(), even when the test fails */
    final public function run(string $method): void
    {
        $this->name = $method;
        $this->setUp();

        try {
            $this->$method();
        } finally {
            $this->tearDown();
        }
    }

    /** skip the test that runs: it is reported as skipped, with the reason */
    public static function markTestSkipped(string $reason): never
    {
        throw new Skipped($reason);
    }

    public static function fail(string $message = ''): never
    {
        throw new AssertionFailed($message === '' ? 'failed' : $message);
    }

    /** an assertion: fail with the message when $condition is false */
    private static function check(bool $condition, string $failure, string $message): void
    {
        self::$assertions++;

        if (!$condition) {
            self::fail($message === '' ? $failure : "$message\n$failure");
        }
    }

    /** a value in a failure message */
    public static function export(mixed $value): string
    {
        if (is_object($value)) {
            return $value::class . ' object';
        }

        $text = var_export($value, true);

        return strlen($text) > 2000 ? substr($text, 0, 2000) . '…' : $text;
    }

    public static function assertSame(mixed $expected, mixed $actual, string $message = ''): void
    {
        self::check($expected === $actual, sprintf("expected: %s\nactual:   %s", self::export($expected), self::export($actual)), $message);
    }

    public static function assertTrue(mixed $actual, string $message = ''): void
    {
        self::check($actual === true, 'expected true, got ' . self::export($actual), $message);
    }

    public static function assertFalse(mixed $actual, string $message = ''): void
    {
        self::check($actual === false, 'expected false, got ' . self::export($actual), $message);
    }

    public static function assertInstanceOf(string $class, mixed $actual, string $message = ''): void
    {
        self::check($actual instanceof $class, "expected an instance of $class, got " . get_debug_type($actual), $message);
    }

    public static function assertCount(int $count, \Countable|array $actual, string $message = ''): void
    {
        self::check(count($actual) === $count, "expected $count elements, got " . count($actual), $message);
    }

    public static function assertIsArray(mixed $actual, string $message = ''): void
    {
        self::check(is_array($actual), 'expected an array, got ' . get_debug_type($actual), $message);
    }

    public static function assertIsString(mixed $actual, string $message = ''): void
    {
        self::check(is_string($actual), 'expected a string, got ' . get_debug_type($actual), $message);
    }

    public static function assertIsInt(mixed $actual, string $message = ''): void
    {
        self::check(is_int($actual), 'expected an int, got ' . get_debug_type($actual), $message);
    }

    public static function assertIsFloat(mixed $actual, string $message = ''): void
    {
        self::check(is_float($actual), 'expected a float, got ' . get_debug_type($actual), $message);
    }

    /** $actual < $expected */
    public static function assertLessThan(mixed $expected, mixed $actual, string $message = ''): void
    {
        self::check($actual < $expected, sprintf('expected a value less than %s, got %s', self::export($expected), self::export($actual)), $message);
    }

    public static function assertStringContainsString(string $needle, string $haystack, string $message = ''): void
    {
        self::check(str_contains($haystack, $needle), sprintf('expected %s to contain %s', self::export($haystack), self::export($needle)), $message);
    }

    public static function assertStringStartsWith(string $prefix, string $string, string $message = ''): void
    {
        self::check(str_starts_with($string, $prefix), sprintf('expected %s to start with %s', self::export($string), self::export($prefix)), $message);
    }

    public static function assertStringEndsWith(string $suffix, string $string, string $message = ''): void
    {
        self::check(str_ends_with($string, $suffix), sprintf('expected %s to end with %s', self::export($string), self::export($suffix)), $message);
    }

    public static function assertMatchesRegularExpression(string $pattern, string $string, string $message = ''): void
    {
        self::check(preg_match($pattern, $string) === 1, sprintf('expected %s to match %s', self::export($string), $pattern), $message);
    }
}
