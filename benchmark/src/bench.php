<?php
// the timing pass: every (file x library) benchmark runs for at least TIME ms and ITERATIONS iterations, after a warm up
// run, like the benchmark of @tbela99/css-parser (Vitest bench, tinybench)
//
//   php src/bench.php [time ms] [iterations] -> results/bench-results.json:
//   {fixture: {library: {mean, min, max, p50, p75, p99, sd, rme, samples}}} (milliseconds)

declare(strict_types=1);

require_once __DIR__ . '/fixtures.php';
require_once __DIR__ . '/minifiers.php';
require_once __DIR__ . '/progress.php';

ini_set('memory_limit', '-1');

$time = (float) ($argv[1] ?? 300);
$iterations = (int) ($argv[2] ?? 5);
$results = dirname(__DIR__) . '/results';
@mkdir($results, 0777, true);

/** the percentile of sorted samples */
function percentile(array $sorted, float $p): float
{
    $index = ($p / 100) * (count($sorted) - 1);
    $low = (int) floor($index);
    $high = (int) ceil($index);

    return $sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($index - $low);
}

/** the timing of a library on a fixture, null when it fails */
function measure(array $fixture, array $minifier, float $time, int $iterations, Progress $progress): ?array
{
    $minify = $minifier['minify'];
    $progress->start($fixture['name'], $minifier['label']);

    try {
        // warm up: autoloading, caches
        $minify($fixture['css']);
        $samples = [];
        $start = hrtime(true);

        do {
            $run = hrtime(true);
            $minify($fixture['css']);
            $samples[] = (hrtime(true) - $run) / 1e6;
        } while (count($samples) < $iterations || (hrtime(true) - $start) / 1e6 < $time);
    } catch (Throwable $error) {
        $progress->step($fixture['name'], $minifier['label'], "failed: {$error->getMessage()}");

        return null;
    }

    sort($samples);
    $count = count($samples);
    $mean = array_sum($samples) / $count;
    $sd = $count > 1 ? sqrt(array_sum(array_map(fn (float $s) => ($s - $mean) ** 2, $samples)) / ($count - 1)) : 0.0;
    $timing = [
        'mean' => $mean,
        'min' => $samples[0],
        'max' => $samples[$count - 1],
        'p50' => percentile($samples, 50),
        'p75' => percentile($samples, 75),
        'p99' => percentile($samples, 99),
        'sd' => $sd,
        // the relative margin of error (95%), in percent
        'rme' => $mean > 0 ? 1.96 * $sd / sqrt($count) / $mean * 100 : 0.0,
        'samples' => $count,
    ];
    $progress->step($fixture['name'], $minifier['label'], sprintf('%.2f ms ±%.1f%% (%d samples)', $timing['mean'], $timing['rme'], $count));

    return $timing;
}

$timings = [];
$fixtures = fixtures();
$minifiers = minifiers();

// the process of an entry with a worker: its timings as json on stdout
if (WASM_WORKER) {
    $progress = new Progress('bench', count($fixtures));

    foreach ($fixtures as $fixture) {
        $timings[$fixture['name']] = measure($fixture, $minifiers[0], $time, $iterations, $progress);
    }

    $progress->end();
    echo json_encode($timings);
    exit(0);
}

$workers = array_filter($minifiers, fn (array $minifier): bool => isset($minifier['worker']));
$progress = new Progress('bench', count($fixtures) * (count($minifiers) - count($workers)));

foreach ($fixtures as $fixture) {
    foreach ($minifiers as $minifier) {
        // the slot of the library, in the order of the list
        $timings[$fixture['name']][$minifier['id']] = isset($minifier['worker']) ? null : measure($fixture, $minifier, $time, $iterations, $progress);
    }
}

$progress->end();

foreach ($workers as $minifier) {
    try {
        foreach (run_worker($minifier, __FILE__, [(string) $time, (string) $iterations]) as $name => $timing) {
            $timings[$name][$minifier['id']] = $timing;
        }
    } catch (Throwable $error) {
        fwrite(STDERR, "{$minifier['label']}: {$error->getMessage()}\n");
    }
}

file_put_contents("$results/bench-results.json", json_encode([
    'php' => PHP_VERSION,
    'platform' => PHP_OS_FAMILY . ' ' . php_uname('m'),
    'time' => $time,
    'iterations' => $iterations,
    'date' => gmdate('D, d M Y H:i:s') . ' GMT',
    'timings' => $timings,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "wrote results/bench-results.json\n";
