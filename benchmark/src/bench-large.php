<?php
// Compare the minifiers on large css files, like `npm run large` in the TypeScript repository (benchmark/api/larger.js):
//
//   php src/bench-large.php                                       larger.css.txt and full.css.txt
//   php src/bench-large.php --files=my.css,other.css              other css files (fixtures/ or a path)
//   php src/bench-large.php --duration=2000                       milliseconds per case (default 1000)
//   php src/bench-large.php --minifiers=extension,wasm,css-tidy   some minifiers
//   php src/bench-large.php --wasm=/path/to/css-wasm --json=results/large-results.json
//
// The minifiers: the two builds of the library, with the default settings and in fast mode: the extension (extension)
// and the WebAssembly package tbela/css-wasm (wasm: --wasm is its folder, by default CSS_WASM_PACKAGE, or css-wasm next
// to the repository when it is installed, --wasm=none leaves it out), and the other libraries of the benchmark
// (minifiers.php), by their id. The time is the median time of the minification of the css text, the size is the size
// of the result in bytes. --json writes the results for the "Large files" tab of the report (generate-report.php).
//
// Each minifier runs in its own process. A minifier that fails on a file is n/a in the report. The builds of the
// library must return the same size, the exit code is 1 otherwise.

declare(strict_types=1);

use function TBela\CSS\transform;

require_once __DIR__ . '/wasm.php';

ini_set('memory_limit', '-1');

/**
 * the minifiers that run by default: the builds, and the libraries that minify tailwind in less than a second (the
 * Sass and Less compilers and sabberworm/php-css-parser take minutes on larger.css.txt: --minifiers adds them)
 */
const DEFAULT_MINIFIERS = ['extension', 'wasm', 'css-tidy', 'matthiasmullie-minify', 'tubalmartin-cssmin', 'wikimedia-minify'];
/** the builds of the library */
const BUILDS = ['extension', 'wasm'];
/** the entries of minifiers.php that are the builds */
const BUILD_ENTRIES = ['css-parser', 'css-parser-fast', 'css-wasm'];

$options = [];
$numbers = array_values(array_filter(array_slice($argv, 1), is_numeric(...)));

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(files|duration|minifiers|wasm|run|json)=(.+)$/', $argument, $match)) {
        // --files can be repeated
        $options[$match[1]] = $match[1] === 'files' && isset($options['files']) ? "{$options['files']},{$match[2]}" : $match[2];
    } elseif (!is_numeric($argument)) {
        fwrite(STDERR, "unknown argument: $argument\n");
        exit(1);
    }
}

// the duration: --duration, or the first number (the former usage)
$time = (float) ($options['duration'] ?? $numbers[0] ?? 1000);
$fixtures = array_map(
    fn (string $name): string => is_file($name) ? (realpath($name) ?: $name) : dirname(__DIR__) . '/fixtures/' . basename($name),
    explode(',', $options['files'] ?? 'larger.css.txt,full.css.txt'),
);

foreach ($fixtures as $fixture) {
    if (!is_file($fixture)) {
        fwrite(STDERR, "the fixture does not exist: $fixture\n");
        exit(1);
    }
}

/**
 * run a function repeatedly: 3 warm up calls, then at least 5 calls and until the duration is over (measure.js)
 *
 * @param callable(): int $minify returns the size of the result: the builds must return the same size
 * @return array{time: float, size: int} the median time in milliseconds, and the size
 */
function measure(callable $minify, float $duration): array
{
    $times = [];
    $size = 0;

    // warm up
    for ($i = 0; $i < 3; $i++) {
        $size = $minify();
    }

    $end = hrtime(true) + $duration * 1e6;

    while (count($times) < 5 || hrtime(true) < $end) {
        $start = hrtime(true);
        $size = $minify();
        $times[] = (hrtime(true) - $start) / 1e6;
    }

    sort($times);

    return ['time' => $times[intdiv(count($times), 2)], 'size' => $size];
}

// ---- a process: --run=<minifier>, with --wasm for the WebAssembly package. one file, the results of its variants as json
if (isset($options['run'])) {
    $css = file_get_contents($fixtures[0]);
    $name = $options['run'];

    if ($name === 'wasm') {
        require $options['wasm'] . '/autoload.php';
    }

    if (in_array($name, BUILDS, true)) {
        $run = fn (array $settings): Closure => fn (): int => strlen(transform($css, $settings)->code);
        $cases = ['default' => $run([]), 'fast mode' => $run(['fastMode' => true])];
    } else {
        // the libraries of the benchmark: their default minification
        require_once __DIR__ . '/minifiers.php';

        $entry = array_values(array_filter(minifiers(), fn (array $minifier): bool => $minifier['id'] === $name))[0];
        $cases = ['default' => function () use ($entry, $css): int {
            $code = $entry['minify']($css);

            // a library that fails without an error (tubalmartin/cssmin: the backtracking limit of PCRE) returns nothing
            if ($code === '' && trim($css) !== '') {
                throw new RuntimeException('the result is empty' . (preg_last_error() === PREG_NO_ERROR ? '' : ': ' . preg_last_error_msg()));
            }

            return strlen($code);
        }];
    }

    $results = [];

    foreach ($cases as $variant => $minify) {
        try {
            $results[$variant] = measure($minify, $time);
        } catch (Throwable $e) {
            // the minifier fails on this file: n/a in the report
            fwrite(STDERR, "$name $variant: {$e->getMessage()}\n");
            $results[$variant] = null;
        }
    }

    echo json_encode($results);
    exit(0);
}

// ---- the driver

/** the extension built in the repository, null when it is not built */
function built_extension(): ?string
{
    foreach (['so', 'dylib'] as $suffix) {
        if (is_file($file = dirname(__DIR__, 2) . "/src/target/release/libcss_parser.$suffix")) {
            return $file;
        }
    }

    return null;
}

/** run php with options: its output, null when it fails (the output of the errors is printed) */
function php(string $options, string $arguments): ?string
{
    exec(escapeshellarg(PHP_BINARY) . " $options $arguments", $output, $status);

    if ($status !== 0) {
        fwrite(STDERR, "failed: php $options $arguments\n" . implode("\n", $output) . "\n");

        return null;
    }

    return implode("\n", $output);
}

// an empty path: the extension that php.ini loads
$extension = built_extension() ?? '';
$extensionFlags = $extension === '' ? '' : '-n -d extension=' . escapeshellarg(realpath($extension) ?: $extension);
$version = php($extensionFlags, '-r ' . escapeshellarg('echo phpversion("css_parser") ?: "not loaded";')) ?? 'not loaded';
$package = match ($options['wasm'] ?? null) {
    null => wasm_package(),
    'none' => null,
    default => realpath($options['wasm']) ?: $options['wasm'],
};

// the libraries of the benchmark: their id and their label, from minifiers.php with the extension (the dependencies of
// composer.json, installed by run.sh)
$script = 'require $argv[1]; echo json_encode(array_column(minifiers(), "label", "id"));';
$libraries = json_decode(php($extensionFlags, '-r ' . escapeshellarg($script) . ' ' . escapeshellarg(__DIR__ . '/minifiers.php') . ' 2>/dev/null') ?? '{}', true) ?? [];
$minifiers = ['extension' => ['label' => "css_parser $version", 'flags' => $extensionFlags, 'variants' => ['default', 'fast mode']]];

if ($package !== null) {
    $flags = implode(' ', array_map(escapeshellarg(...), WASM_PHP_OPTIONS));
    $wasmVersion = php($flags, '-r ' . escapeshellarg('require $argv[1]; echo TBela\\CSS\\VERSION;') . ' ' . escapeshellarg("$package/autoload.php"));

    if ($wasmVersion !== null) {
        $minifiers['wasm'] = ['label' => "tbela/css-wasm $wasmVersion", 'flags' => $flags, 'arguments' => ["--wasm=$package"], 'variants' => ['default', 'fast mode']];
    }
}

foreach ($libraries as $id => $label) {
    if (!in_array($id, BUILD_ENTRIES, true)) {
        $minifiers[$id] = ['label' => $label, 'flags' => $extensionFlags, 'variants' => ['default']];
    }
}

$names = isset($options['minifiers']) ? explode(',', $options['minifiers']) : DEFAULT_MINIFIERS;
$known = [...BUILDS, ...array_keys(array_diff_key($libraries, array_flip(BUILD_ENTRIES)))];
$unknown = array_diff($names, $known);

if ($unknown !== []) {
    fwrite(STDERR, 'unknown minifier: ' . implode(', ', $unknown) . "\nminifiers: " . implode(', ', $known) . "\n");
    exit(2);
}

// the ones that can run: the WebAssembly package is installed
$ran = array_values(array_filter($names, function (string $name) use ($minifiers): bool {
    if (!isset($minifiers[$name])) {
        fwrite(STDERR, "$name: not installed, it is skipped\n");

        return false;
    }

    return true;
}));

if ($ran === []) {
    exit(1);
}

$files = array_map(fn (string $fixture): array => ['file' => basename($fixture), 'size' => filesize($fixture)], $fixtures);
// one row per minifier and variant, one result per file
$rows = [];
$exitCode = 0;

echo 'PHP ' . PHP_VERSION . ', ' . PHP_OS_FAMILY . ' ' . php_uname('m') . ". median time\n";

foreach ($fixtures as $index => $fixture) {
    echo "\n### " . basename($fixture) . ' (' . number_format(filesize($fixture)) . " bytes)\n\n| Minifier | Time | Size |\n|----------|-----:|-----:|\n";

    foreach ($ran as $name) {
        $minifier = $minifiers[$name];
        fwrite(STDERR, basename($fixture) . ": {$minifier['label']}\n");
        // one at a time: the processes do not share the cpu
        $arguments = array_map(escapeshellarg(...), [__FILE__, "--duration=$time", "--files=$fixture", "--run=$name", ...$minifier['arguments'] ?? []]);
        $output = php($minifier['flags'], implode(' ', $arguments));
        // a process that fails (a fatal error, the memory): n/a
        $results = $output === null ? [] : (json_decode((string) strrchr("\n$output", "\n"), true) ?? []);

        foreach ($minifier['variants'] as $variant) {
            $result = $results[$variant] ?? null;
            $id = "$name $variant";
            $rows[$id] ??= ['minifier' => $name, 'label' => $minifier['label'], 'variant' => $variant, 'results' => []];
            $rows[$id]['results'][$index] = $result;
            printf("| %s (%s) | %s | %s |\n", $minifier['label'], $variant, $result === null ? 'n/a' : sprintf('%.2f ms', $result['time']), $result === null ? 'n/a' : number_format($result['size']));
        }
    }

    // the builds of the library return the same size
    foreach (['default', 'fast mode'] as $variant) {
        $sizes = [];

        foreach ($rows as $row) {
            if (in_array($row['minifier'], BUILDS, true) && $row['variant'] === $variant && isset($row['results'][$index])) {
                $sizes[] = [$row['label'], $row['results'][$index]['size']];
            }
        }

        foreach (array_slice($sizes, 1) as [$label, $size]) {
            if ($size !== $sizes[0][1]) {
                fwrite(STDERR, basename($fixture) . " $variant: $label returned $size bytes, {$sizes[0][0]} returned {$sizes[0][1]}\n");
                $exitCode = 1;
            }
        }
    }
}

if (isset($options['json'])) {
    $json = str_starts_with($options['json'], '/') ? $options['json'] : getcwd() . '/' . $options['json'];
    $directory = dirname($json);

    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        fwrite(STDERR, "could not create JSON output directory: $directory\n");
        exit(1);
    }

    $written = file_put_contents($json, json_encode([
        'date' => gmdate('Y-m-d\TH:i:s\Z'),
        'php' => PHP_VERSION,
        'platform' => PHP_OS_FAMILY . ' ' . php_uname('m'),
        'duration' => (int) $time,
        'files' => $files,
        'rows' => array_map(fn (array $row): array => ['label' => $row['label'], 'variant' => $row['variant'], 'results' => $row['results']], array_values($rows)),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    if ($written === false) {
        fwrite(STDERR, "could not write the JSON file: $json\n");
        exit(1);
    }

    echo "\nwrote {$options['json']}\n";
}

exit($exitCode);
