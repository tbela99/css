<?php
// the size of the output is deterministic per (file, library): it is computed once here, not in the timing pass, and
// merged with the timings by generate-report.php
//
//   php src/compute-sizes.php -> results/sizes.json: {fixture: {library: bytes|null}}

declare(strict_types=1);

require_once __DIR__ . '/fixtures.php';
require_once __DIR__ . '/minifiers.php';

ini_set('memory_limit', '-1');

$results = dirname(__DIR__) . '/results';
@mkdir($results, 0777, true);

$sizes = [];

foreach (fixtures() as $fixture) {
    foreach (minifiers() as $minifier) {
        try {
            $sizes[$fixture['name']][$minifier['id']] = strlen($minifier['minify']($fixture['css']));
        } catch (Throwable $error) {
            // a library that fails on a file: n/a in the report
            fwrite(STDERR, "[compute-sizes] {$minifier['id']} failed on {$fixture['name']}: {$error->getMessage()}\n");
            $sizes[$fixture['name']][$minifier['id']] = null;
        }
    }

    echo "sizes computed for {$fixture['name']}\n";
}

file_put_contents("$results/sizes.json", json_encode($sizes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "wrote results/sizes.json\n";
