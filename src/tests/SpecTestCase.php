<?php
// The base of the test suite of rust-css-parser, ported by scripts/record-specs.js (specs/*Test.php): the tests run in
// specs/files/, which has the layout of the rust-css-parser checkout, and compare the results of the PHP API with the
// results of the javascript bindings.

declare(strict_types=1);

namespace TBela\CSS\Tests;

use PHPUnit\Framework\TestCase;

abstract class SpecTestCase extends TestCase
{
    /** the files of the rust-css-parser checkout that the tests read */
    protected const FILES = __DIR__ . '/specs/files';

    private const JSON = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_LINE_TERMINATORS;

    private ?string $cwd = null;

    protected function setUp(): void
    {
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
                [hash('sha256', $text), intdiv(strlen(mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2)],
                'the hash of the output: ' . substr($text, 0, 300) . '…'
            );

            return;
        }

        self::assertSame($expected, $actual);
    }
}
