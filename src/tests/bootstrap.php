<?php
// The tests of the extension: the extension must be loaded
//   php -d extension=/path/to/css_parser.so vendor/bin/phpunit

declare(strict_types=1);

if (!extension_loaded('css_parser')) {
    fwrite(STDERR, "the css_parser extension is not loaded: php -d extension=/path/to/css_parser.so vendor/bin/phpunit\n");
    exit(1);
}

// the base of the test suite of rust-css-parser (specs/)
require_once __DIR__ . '/SpecTestCase.php';
