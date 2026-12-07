<?php
/**
 * The extension and the WebAssembly module in PHP (CssParserWasm.php): the mean time of transform() (minify) of the
 * stylesheets of the benchmark of the javascript packages (benchmark/fixtures, without foundation.css and fotorama.css), and whether the outputs are the same, then the time to load the
 * module, compiled or from a cache file. Prints markdown tables.
 *
 *     php -d ffi.enable=1 examples/wasm/benchmark.php /path/to/libwasmtime.dylib node_modules/@tbela99/rust-css-parser-wasm/dist/css_parser.wasm [time per file in ms]
 */

declare(strict_types=1);

require __DIR__ . '/CssParserWasm.php';

[, $library, $wasm, $budget] = $argv + [null, null, null, 1000];

if ($library === null || $wasm === null || !function_exists('TBela\CSS\transform')) {
    fwrite(STDERR, "usage: php -d ffi.enable=1 {$argv[0]} <libwasmtime> <css_parser.wasm> [time per file in ms] (the extension must be loaded)\n");
    exit(1);
}

$parser = new CssParserWasm($library, $wasm);

/** the mean time of a function, in ms: run for $budget ms, at least 5 times, after a warm up run */
$measure = function (callable $fn) use ($budget): float {
    $fn();
    $runs = 0;
    $start = hrtime(true);

    do {
        $fn();
        $runs++;
        $elapsed = (hrtime(true) - $start) / 1e6;
    } while ($elapsed < $budget || $runs < 5);

    return $elapsed / $runs;
};

// the files of the benchmark of the javascript packages (https://tbela99.github.io/css-parser/benchmark/), N-API and
// WebAssembly: the fixtures, without foundation.css and fotorama.css (they crash esbuild and lightningcss, see
// benchmark/src/fixtures.js of @tbela99/css-parser)
$files = array_values(array_filter(
    glob(dirname(__DIR__, 2) . '/benchmark/fixtures/*.css'),
    fn (string $file) => !in_array(basename($file), ['foundation.css', 'fotorama.css'], true)
));
usort($files, fn (string $a, string $b) => filesize($b) <=> filesize($a));

$totals = ['size' => 0, 'extension' => 0.0, 'wasm' => 0.0];
$rows = [];

foreach ($files as $file) {
    $css = file_get_contents($file);
    $same = $parser->transform($css)['code'] === TBela\CSS\transform($css)->code;
    $extension = $measure(fn () => TBela\CSS\transform($css));
    $module = $measure(fn () => $parser->transform($css));

    $totals['size'] += strlen($css);
    $totals['extension'] += $extension;
    $totals['wasm'] += $module;
    $rows[] = sprintf('| %s | %s | %.2f ms | %.2f ms | ×%.2f | %s |', basename($file), number_format(strlen($css)), $extension, $module, $module / $extension, $same ? 'yes' : 'no');
    fwrite(STDERR, basename($file) . "\n");
}

echo "| File | Size (bytes) | Extension | WebAssembly | Ratio | Same output |\n";
echo "|------|-------------:|----------:|------------:|------:|:-----------:|\n";
echo implode("\n", $rows), "\n";
printf("| **Total** | **%s** | **%.2f ms** | **%.2f ms** | **×%.2f** | |\n", number_format($totals['size']), $totals['extension'], $totals['wasm'], $totals['wasm'] / $totals['extension']);

// the load of the module: compiled, then from a cache file (the compiled module)
$cache = sys_get_temp_dir() . '/css_parser-benchmark-' . getmypid() . '.cwasm';
$load = function (?string $cache) use ($library, $wasm): float {
    $start = hrtime(true);
    new CssParserWasm($library, $wasm, $cache);

    return (hrtime(true) - $start) / 1e6;
};
$compiled = min($load(null), $load(null), $load(null));
$load($cache);
$cached = min($load($cache), $load($cache), $load($cache));
@unlink($cache);

echo "\n| Load of the module | Time |\n|--------------------|-----:|\n";
printf("| compiled (`new CssParserWasm(\$library, \$wasm)`) | %.0f ms |\n", $compiled);
printf("| from the cache file (`new CssParserWasm(\$library, \$wasm, \$cache)`) | %.1f ms |\n", $cached);

printf("\nPHP %s, %s %s, css_parser %s\n", PHP_VERSION, PHP_OS_FAMILY, php_uname('m'), phpversion('css_parser'));
