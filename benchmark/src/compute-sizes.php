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

/** the size of the output of a library on a fixture, null when it fails */
function size(array $fixture, array $minifier, Progress $progress): ?int
{
    $progress->start($fixture['name'], $minifier['label']);

    try {
        $size = strlen($minifier['minify']($fixture['css']));
        $result = sprintf('%s bytes (%+.1f%%)', number_format($size), $fixture['size'] > 0 ? ($size - $fixture['size']) / $fixture['size'] * 100 : 0);
    } catch (Throwable $error) {
        // a library that fails on a file: n/a in the report
        $size = null;
        $result = "failed: {$error->getMessage()}";
    }

    $progress->step($fixture['name'], $minifier['label'], $result);

    return $size;
}

$sizes = [];
$fixtures = fixtures();
$minifiers = minifiers();

// the process of an entry with a worker: its sizes as json on stdout
if (WASM_WORKER) {
    $progress = new Progress('sizes', count($fixtures));

    foreach ($fixtures as $fixture) {
        $sizes[$fixture['name']] = size($fixture, $minifiers[0], $progress);
    }

    $progress->end();
    echo json_encode($sizes);
    exit(0);
}

$workers = array_filter($minifiers, fn (array $minifier): bool => isset($minifier['worker']));
$progress = new Progress('sizes', count($fixtures) * (count($minifiers) - count($workers)));

foreach ($fixtures as $fixture) {
    foreach ($minifiers as $minifier) {
        // the slot of the library, in the order of the list
        $sizes[$fixture['name']][$minifier['id']] = isset($minifier['worker']) ? null : size($fixture, $minifier, $progress);
    }
}

$progress->end();

foreach ($workers as $minifier) {
    try {
        foreach (run_worker($minifier, __FILE__) as $name => $size) {
            $sizes[$name][$minifier['id']] = $size;
        }
    } catch (Throwable $error) {
        fwrite(STDERR, "{$minifier['label']}: {$error->getMessage()}\n");
    }
}

file_put_contents("$results/sizes.json", json_encode($sizes, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "wrote results/sizes.json\n";
