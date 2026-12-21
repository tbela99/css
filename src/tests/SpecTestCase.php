<?php
// The base of the test suite of rust-css-parser, ported by scripts/record-specs.js (specs/*Test.php): the tests run in
// specs/files/, which has the layout of the rust-css-parser checkout, and compare the results of the PHP API with the
// results of the javascript bindings.

declare(strict_types=1);

namespace TBela\CSS\Tests;

// the directory of the files with slashes, as the paths of the results (windows: D:/a/..., not D:\a\...)
\define(__NAMESPACE__ . '\SPEC_FILES', str_replace('\\', '/', __DIR__) . '/specs/files');

abstract class SpecTestCase extends TestCase
{
    /** the files of the rust-css-parser checkout that the tests read */
    protected const FILES = SPEC_FILES;

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;

    private ?string $cwd = null;

    /**
     * the tests that are skipped on windows, with the reason. this list is not in the generated test classes
     * (scripts/record-specs.js): it is kept when the suite is ported again
     */
    private const SKIPPED_ON_WINDOWS = [
        // the math library of windows returns the same value for sin(45deg) and cos(45deg): the second
        // `left: .707107` is a duplicate of the first one and is removed. the other platforms, and the javascript
        // bindings the expected output comes from, return values that differ in the last bit (0.7071067811865475 and
        // 0.7071067811865476): both declarations are kept. comparing the values with the precision they are printed
        // with, or computing them with libm, makes the minification slower
        Specs\CalcTest::class . '::testCalcExpressionHypth41' => 'sin(45deg) and cos(45deg) are equal with the math library of windows: one of the two declarations is removed',
    ];

    protected function setUp(): void
    {
        $reason = self::SKIPPED_ON_WINDOWS[static::class . '::' . $this->name] ?? null;

        if ($reason !== null && PHP_OS_FAMILY === 'Windows') {
            self::markTestSkipped($reason);
        }

        $this->cwd = getcwd();
        chdir(self::FILES);
    }

    protected function tearDown(): void
    {
        chdir($this->cwd);
    }

    /** the content of a file of the checkout */
    protected static function file(string $path): string
    {
        return file_get_contents(self::FILES . '/' . $path);
    }

    /**
     * the errors of a result, as the javascript tests see them: the action (drop, ignore) and the message
     *
     * @return list<array{action: ?string, message: ?string}>
     */
    protected static function errors(object $result): array
    {
        return array_map(fn (array $error) => ['action' => $error['action'] ?? null, 'message' => $error['message'] ?? null], $result->errors);
    }

    /** the source map of a result, decoded */
    protected static function map(object $result): ?array
    {
        $map = $result->map;

        return $map === null ? null : json_decode((string) $map, true, flags: JSON_THROW_ON_ERROR);
    }

    /**
     * the length of a javascript string (UTF-16 code units) of UTF-8 text, without mbstring (not in every PHP build):
     * one per character (the bytes that are not continuation bytes), two for the characters of 4 bytes (a surrogate
     * pair)
     */
    private static function utf16Length(string $text): int
    {
        return strlen($text) - preg_match_all('/[\x80-\xBF]/', $text) + preg_match_all('/[\xF0-\xF7]/', $text);
    }

    /**
     * the value that the javascript bindings returned. A large value is its hash (['$sha256' => ..., 'length' => ...],
     * 'json' => true for a value that is not a string: the hash of its JSON), the length is the one of a javascript
     * string (UTF-16 code units)
     */
    protected static function assertOutput(mixed $expected, mixed $actual): void
    {
        if (is_array($expected) && isset($expected['$sha256'])) {
            $text = !empty($expected['json']) || !is_string($actual) ? json_encode($actual, self::JSON) : $actual;

            self::assertSame(
                [$expected['$sha256'], $expected['length']],
                [hash('sha256', $text), self::utf16Length($text)],
                'the hash of the output: ' . substr($text, 0, 300) . '…'
            );

            return;
        }

        self::assertSame($expected, $actual);
    }
}
