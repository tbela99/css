<?php
// the API benchmark: parse/transform/render, walkers, visitors and object views, ported from the TypeScript benchmark.
// The time of a call to PHP or to the parser matters here, not the one of the minifier (bench.php)
//
//   php src/bench-api.php [time ms] [iterations] [--fixture=name.css] [--compare=/path/to/css_parser.so] [--wasm=/path/to/css-wasm] [--json=path]
//
// it prints markdown tables and optionally writes the report data as JSON. --compare adds another build of the extension,
// such as the previous version; --wasm is the folder of the WebAssembly package tbela/css-wasm: by default CSS_WASM_PACKAGE,
// or css-wasm next to the repository when it is installed, --wasm=none leaves it out. Each build runs in its own process,
// and multiple builds alternate to share the noise of the machine.

declare(strict_types=1);

use TBela\CSS\EnumToken;

use function TBela\CSS\parse;
use function TBela\CSS\parseSync;
use function TBela\CSS\render;
use function TBela\CSS\transform;

require_once __DIR__ . '/wasm.php';

ini_set('memory_limit', '-1');

$options = [];
$numbers = array_values(array_filter(array_slice($argv, 1), is_numeric(...)));

foreach (array_slice($argv, 1) as $argument) {
    if (preg_match('/^--(fixture|compare|wasm|run|json)=(.+)$/', $argument, $match)) {
        $options[$match[1]] = $match[2];
    } elseif (!is_numeric($argument)) {
        fwrite(STDERR, "unknown argument: $argument\n");
        exit(1);
    }
}

$time = (float) ($numbers[0] ?? 300);
$iterations = (int) ($numbers[1] ?? 5);
$fixture = dirname(__DIR__) . '/fixtures/' . basename($options['fixture'] ?? 'tailwind.css');

if (!is_file($fixture)) {
    fwrite(STDERR, "the fixture does not exist: $fixture\n");
    exit(1);
}

// ---- a process: --run=extension, or --run=the folder of the WebAssembly package. the samples as json

if (isset($options['run'])) {
    if ($options['run'] !== 'extension') {
        require $options['run'] . '/autoload.php';
    }

    $css = file_get_contents($fixture);
    $result = parse($css);
    $arena = $result->arena;
    $root = $result->ast;
    $nodes = iterator_to_array($arena->walk($root), false);
    $declarations = array_values(array_filter($nodes, fn (int $id): bool => $arena->getType($id) === EnumToken::DeclarationNodeType));
    $rules = array_values(array_filter($nodes, fn (int $id): bool => $arena->getType($id) === EnumToken::RuleNodeType));
    $count = fn (iterable $items): int => iterator_count($items);
    $walkValues = function (callable|array|null $filter = null) use ($arena, $declarations, $count): int {
        $tokens = 0;

        foreach ($declarations as $node) {
            $tokens += $count($arena->walkValues($node, $filter));
        }

        return $tokens;
    };
    $suiteCases = [
        'transform' => [
            'title' => 'Parse, transform and render',
            'cases' => [
                'parseSync()' => fn (): int => parseSync($css)->stats['nodesCount'],
                'transformSync()' => fn (): int => strlen(transform($css)->code),
                'transformSync(), fast mode' => fn (): int => strlen(transform($css, ['fastMode' => true])->code),
                'render()' => fn (): int => strlen(render($arena, $root, ['minify' => true])->code),
            ],
        ],
        'walkers' => [
            'title' => 'Walkers',
            'cases' => [
                'walk()' => fn (): int => $count($arena->walk($root)),
                'walk(), read the type of the nodes' => function () use ($arena, $root): int {
                    $rules = 0;

                    foreach ($arena->walk($root) as $node) {
                        $rules += $arena->getType($node) === EnumToken::RuleNodeType ? 1 : 0;
                    }

                    return $rules;
                },
                'walk({attributes: true})' => fn (): int => $count($arena->walk($root, ['attributes' => true])),
                'walk(), empty filter' => fn (): int => $count($arena->walk($root, fn () => null)),
                'walk(), filter that ignores the declarations' => fn (): int => $count($arena->walk(
                    $root,
                    fn ($arena, int $node) => $arena->getType($node) === EnumToken::DeclarationNodeType ? \TBela\CSS\WalkerOptionEnum::Ignore : null,
                )),
                'walkValues() of every declaration' => fn (): int => $walkValues(),
                'walkValues() of every declaration, empty filter' => fn (): int => $walkValues(fn () => null),
                'walkValues() of every declaration, type filter' => fn (): int => $walkValues([
                    'type' => EnumToken::ColorTokenType,
                    'fn' => fn () => null,
                ]),
            ],
        ],
        'visitors' => [
            'title' => 'Visitors (parseSync)',
            'cases' => [
                'no visitor' => function () use ($css): int {
                    parseSync($css, ['visitor' => null]);

                    return 0;
                },
                'Declaration, empty handler' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['Declaration' => function () use (&$calls): void { $calls++; }]]);

                    return $calls;
                },
                'Declaration, handler of one property' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['Declaration' => ['color' => function () use (&$calls): void { $calls++; }]]]);

                    return $calls;
                },
                'Declaration, read the name' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['Declaration' => function ($arena, int $node) use (&$calls): void {
                        $calls += $arena->getName($node) === 'color' ? 1 : 0;
                    }]]);

                    return $calls;
                },
                'Declaration, update the flags' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['Declaration' => function ($arena, int $node) use (&$calls): void {
                        $arena->setFlags($node, $arena->getFlags($node));
                        $calls++;
                    }]]);

                    return $calls;
                },
                'Declaration, return the node' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['Declaration' => function () use (&$calls): int {
                        $calls++;

                        return func_get_arg(1);
                    }]]);

                    return $calls;
                },
                'Rule, read the selector' => function () use ($css): int {
                    $length = 0;
                    parseSync($css, ['visitor' => ['Rule' => function ($arena, int $node) use (&$length): void {
                        $length += strlen($arena->getSelector($node));
                    }]]);

                    return $length;
                },
                'ColorTokenType, empty handler' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['ColorTokenType' => function () use (&$calls): void { $calls++; }]]);

                    return $calls;
                },
                'All, every node and token' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['All' => function () use (&$calls): void { $calls++; }]]);

                    return $calls;
                },
                'function visitor(), every node and token' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => function () use (&$calls): void { $calls++; }]);

                    return $calls;
                },
                'Value, every token of the values' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['Value' => function () use (&$calls): void { $calls++; }]]);

                    return $calls;
                },
                'AtRule, replace a node' => function () use ($css): int {
                    $calls = 0;
                    parseSync($css, ['visitor' => ['AtRule' => function ($arena, int $node) use (&$calls): ?array {
                        $calls++;

                        return $arena->getType($node) === EnumToken::AtRuleNodeType ? [$node] : null;
                    }]]);

                    return $calls;
                },
            ],
        ],
        'objects' => [
            'title' => 'Object views and plain objects',
            'cases' => [
                'toObject(), read the name of every declaration' => function () use ($arena, $declarations): int {
                    $length = 0;

                    foreach ($declarations as $node) {
                        $length += strlen($arena->toObject($node)->nam);
                    }

                    return $length;
                },
                'toObject(), read the selector of every rule' => function () use ($arena, $rules): int {
                    $length = 0;

                    foreach ($rules as $node) {
                        $length += strlen($arena->toObject($node)->sel);
                    }

                    return $length;
                },
                'toPlainObject() of every declaration' => function () use ($arena, $declarations): int {
                    $values = 0;

                    foreach ($declarations as $node) {
                        $values += count($arena->toPlainObject($node)['val']);
                    }

                    return $values;
                },
                'toPlainObject() of every rule' => function () use ($arena, $rules): int {
                    $children = 0;

                    foreach ($rules as $node) {
                        $children += count($arena->toPlainObject($node)['chi']);
                    }

                    return $children;
                },
                'toPlainObject() of the stylesheet' => fn (): int => count($arena->toPlainObject($root)['chi']),
            ],
        ],
    ];
    $results = [];

    foreach ($suiteCases as $suiteName => $suite) {
        $results[$suiteName] = [];

        foreach ($suite['cases'] as $name => $operation) {
            $value = $operation();
            $samples = [];
            $start = hrtime(true);

            do {
                $run = hrtime(true);
                $value = $operation();
                $samples[] = (hrtime(true) - $run) / 1e6;
            } while (count($samples) < $iterations || (hrtime(true) - $start) / 1e6 < $time);

            $results[$suiteName][$name] = ['value' => $value, 'samples' => $samples];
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

/** the output of php with options, the run stops when it fails */
function php(string $options, string $arguments): string
{
    exec(escapeshellarg(PHP_BINARY) . " $options $arguments", $output, $status);

    if ($status !== 0) {
        fwrite(STDERR, "failed: php $options $arguments\n" . implode("\n", $output) . "\n");
        exit(1);
    }

    return implode("\n", $output);
}

$builds = [];

foreach (array_filter([built_extension() ?? '', $options['compare'] ?? null], is_string(...)) as $extension) {
    // an empty path: the extension that php.ini loads
    $flags = $extension === '' ? '' : '-n -d extension=' . escapeshellarg(realpath($extension) ?: $extension);
    $version = php($flags, '-r ' . escapeshellarg('echo phpversion("css_parser") ?: "not loaded";'));
    $builds[] = ['label' => "css_parser $version", 'flags' => $flags, 'run' => 'extension'];
}

$package = match ($options['wasm'] ?? null) {
    null => wasm_package(),
    'none' => null,
    default => realpath($options['wasm']) ?: $options['wasm'],
};

if ($package !== null) {
    $flags = implode(' ', array_map(escapeshellarg(...), WASM_PHP_OPTIONS));
    $version = php($flags, '-r ' . escapeshellarg('require $argv[1]; echo TBela\\CSS\\VERSION;') . ' ' . escapeshellarg("$package/autoload.php"));
    $builds[] = ['label' => "tbela/css-wasm $version", 'flags' => $flags, 'run' => $package];
}

const ROUNDS = 3;
$rounds = count($builds) > 1 ? ROUNDS : 1;

$samples = [];
$calls = [];

for ($round = 1; $round <= $rounds; $round++) {
    foreach ($builds as $index => $build) {
        fwrite(STDERR, "round $round/$rounds: {$build['label']}\n");
        $arguments = array_map(escapeshellarg(...), [__FILE__, (string) ($time / $rounds), (string) $iterations, '--fixture=' . basename($fixture), "--run={$build['run']}"]);

        foreach (json_decode(php($build['flags'], implode(' ', $arguments)), true, flags: JSON_THROW_ON_ERROR) as $suite => $cases) {
            foreach ($cases as $name => $result) {
                $samples[$suite][$name][$index] = [...$samples[$suite][$name][$index] ?? [], ...$result['samples']];
                $calls[$suite][$name][$index] = $result['value'];
            }
        }
    }
}

$median = function (array $values): float {
    sort($values);
    $middle = intdiv(count($values), 2);

    return count($values) % 2 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
};

echo basename($fixture) . ', ' . number_format(filesize($fixture)) . ' bytes, PHP ' . PHP_VERSION . ', ' . PHP_OS_FAMILY . ' ' . php_uname('m') . "\n\n";
$apiSuites = [];
$apiDuration = (int) ($time / $rounds);
$suiteTitles = [
    'transform' => 'Parse, transform and render',
    'walkers' => 'Walkers',
    'visitors' => 'Visitors (parseSync)',
    'objects' => 'Object views and plain objects',
];
$exitCode = 0;

foreach ($samples as $suite => $suiteSamples) {
    echo "### {$suiteTitles[$suite]}\n\n";
    echo '| Case | Value |' . implode('', array_map(fn (array $b, int $i): string => " {$b['label']} |" . ($i > 0 ? ' Ratio |' : ''), $builds, array_keys($builds))) . "\n";
    echo '|------|------:|' . implode('', array_map(fn (int $i): string => '------:|' . ($i > 0 ? '------:|' : ''), array_keys($builds))) . "\n";
    $apiCases = [];

    foreach ($suiteSamples as $name => $results) {
        $reference = $median($results[0]);
        $referenceValue = $calls[$suite][$name][0];
        echo "| $name | " . number_format($referenceValue) . ' |';
        $times = [];

        foreach ($results as $index => $values) {
            if ($calls[$suite][$name][$index] !== $referenceValue) {
                fwrite(STDERR, "$name: {$builds[$index]['label']} returned {$calls[$suite][$name][$index]}, {$builds[0]['label']} returned $referenceValue\n");
                $exitCode = 1;
            }

            $time = $median($values);
            $times[$builds[$index]['label']] = $time;
            printf(' %.2f ms |', $time);

            if ($index > 0) {
                printf(' ×%.2f |', $time / $reference);
            }
        }

        echo "\n";
        $apiCases[] = ['label' => $name, 'times' => $times];
    }

    echo "\n";
    $apiSuites[] = ['title' => $suiteTitles[$suite], 'cases' => $apiCases];
}

if (isset($options['json'])) {
    $json = str_starts_with($options['json'], '/') ? $options['json'] : getcwd() . '/' . $options['json'];
    $directory = dirname($json);

    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        fwrite(STDERR, "could not create JSON output directory: $directory\n");
        exit(1);
    }

    $written = file_put_contents($json, json_encode([
        'builds' => array_column($builds, 'label'),
        'file' => basename($fixture),
        'size' => filesize($fixture),
        'date' => gmdate('Y-m-d\TH:i:s\Z'),
        'php' => PHP_VERSION,
        'platform' => PHP_OS_FAMILY . ' ' . php_uname('m'),
        'duration' => $apiDuration,
        'suites' => $apiSuites,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

    if ($written === false) {
        fwrite(STDERR, "could not write API benchmark JSON: $json\n");
        exit(1);
    }

    echo "\nwrote {$options['json']}\n";
}

exit($exitCode);
