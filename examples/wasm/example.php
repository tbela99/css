<?php
/**
 * The WebAssembly module of the parser in PHP, without the css_parser extension.
 *
 *     npm install @tbela99/rust-css-parser-wasm
 *     php -d ffi.enable=1 examples/wasm/example.php /path/to/libwasmtime.dylib node_modules/@tbela99/rust-css-parser-wasm/dist/css_parser.wasm
 */

declare(strict_types=1);

require __DIR__ . '/CssParserWasm.php';

[, $library, $wasm] = $argv + [null, null, null];

if ($library === null || $wasm === null) {
    fwrite(STDERR, "usage: php -d ffi.enable=1 {$argv[0]} <libwasmtime> <css_parser.wasm>\n");
    exit(1);
}

$parser = new CssParserWasm($library, $wasm);

$css = <<<'CSS'
.card { color: #ff0000; width: calc(1px + max(2px, 3px)); }
.card { margin: 0 0 0 0; }
.empty {}
CSS;

$result = $parser->transform($css, ['beautify' => true]);

echo $result['code'], PHP_EOL;

// the same output as the extension, when it is installed
if (function_exists('TBela\CSS\transform')) {
    echo $result['code'] === TBela\CSS\transform($css, ['beautify' => true])->code ? 'same output as the extension' : 'the output differs from the extension', PHP_EOL;
}
