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

$timings = [];
$fixtures = fixtures();
$minifiers = minifiers();
$progress = new Progress('bench', count($fixtures) * count($minifiers));

foreach ($fixtures as $fixture) {
    foreach ($minifiers as $minifier) {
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
            $timings[$fixture['name']][$minifier['id']] = null;
            $progress->step($fixture['name'], $minifier['label'], "failed: {$error->getMessage()}");
            continue;
        }

        sort($samples);
        $count = count($samples);
        $mean = array_sum($samples) / $count;
        $sd = $count > 1 ? sqrt(array_sum(array_map(fn (float $s) => ($s - $mean) ** 2, $samples)) / ($count - 1)) : 0.0;

        $timings[$fixture['name']][$minifier['id']] = [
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
        $timing = $timings[$fixture['name']][$minifier['id']];
        $progress->step($fixture['name'], $minifier['label'], sprintf('%.2f ms ±%.1f%% (%d samples)', $timing['mean'], $timing['rme'], $count));
    }
}

$progress->end();

file_put_contents("$results/bench-results.json", json_encode([
    'php' => PHP_VERSION,
    'platform' => PHP_OS_FAMILY . ' ' . php_uname('m'),
    'time' => $time,
    'iterations' => $iterations,
    'date' => gmdate('D, d M Y H:i:s') . ' GMT',
    'timings' => $timings,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
echo "wrote results/bench-results.json\n";
