<?php
// the size of the output is deterministic per (file, library): it is computed once here, not in the timing pass, and
// merged with the timings by generate-report.php
//
//   php src/compute-sizes.php -> results/sizes.json: {fixture: {library: bytes|null}}

declare(strict_types=1);

require_once __DIR__ . '/fixtures.php';
require_once __DIR__ . '/minifiers.php';
require_once __DIR__ . '/progress.php';

ini_set('memory_limit', '-1');

$results = dirname(__DIR__) . '/results';
@mkdir($results, 0777, true);

$sizes = [];
$fixtures = fixtures();
$minifiers = minifiers();
$progress = new Progress('sizes', count($fixtures) * count($minifiers));

foreach ($fixtures as $fixture) {
    foreach ($minifiers as $minifier) {
        $progress->start($fixture['name'], $minifier['label']);

        try {
            $size = strlen($minifier['minify']($fixture['css']));
            $result = sprintf('%s bytes (%+.1f%%)', number_format($size), $fixture['size'] > 0 ? ($size - $fixture['size']) / $fixture['size'] * 100 : 0);
        } catch (Throwable $error) {
            // a library that fails on a file: n/a in the report
            $size = null;
            $result = "failed: {$error->getMessage()}";
        }

        $sizes[$fixture['name']][$minifier['id']] = $size;
        $progress->step($fixture['name'], $minifier['label'], $result);
    }
}

$progress->end();

file_put_contents("$results/sizes.json", json_encode($sizes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "wrote results/sizes.json\n";
