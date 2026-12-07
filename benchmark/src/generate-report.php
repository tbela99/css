<?php
// the report: results/sizes.json and results/bench-results.json merged in results/benchmark.html, with the layout of the
// report of the benchmark of @tbela99/css-parser (one row per library, from the fastest; one column per file, from the
// largest, after the total)
//
//   php src/generate-report.php

declare(strict_types=1);

require_once __DIR__ . '/fixtures.php';
require_once __DIR__ . '/minifiers.php';

$results = dirname(__DIR__) . '/results';

foreach (['bench-results.json', 'sizes.json'] as $file) {
    if (!is_file("$results/$file")) {
        fwrite(STDERR, "results/$file is missing: run the benchmark first (npm run benchmark)\n");
        exit(1);
    }
}
$bench = json_decode(file_get_contents("$results/bench-results.json"), true, flags: JSON_THROW_ON_ERROR);
$sizes = json_decode(file_get_contents("$results/sizes.json"), true, flags: JSON_THROW_ON_ERROR);
$fixtures = fixtures();
$minifiers = minifiers();

// {fixture: {library: mean ms}}
$timings = [];

foreach ($bench['timings'] as $fixture => $libraries) {
    foreach ($libraries as $id => $timing) {
        $timings[$fixture][$id] = $timing['mean'] ?? null;
    }
}

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_HTML5);
}

function fmt_bytes(?int $n): string
{
    return $n === null ? 'n/a' : number_format($n) . ' bytes';
}

function fmt_ms(?float $n): string
{
    return $n === null ? 'n/a' : number_format($n, 2, '.', '') . ' ms';
}

function fmt_reduction(int $original, ?int $minified): string
{
    if ($minified === null) {
        return 'n/a';
    }

    $pct = (1 - $minified / $original) * 100;

    return ($pct >= 0 ? '-' : '+') . number_format(abs($pct), 1, '.', '') . '%';
}

/** one cell of the table: the final size, the reduction and the time */
function cell(int $original, ?int $size, ?float $ms, bool $partial = false, string $class = ''): string
{
    $final = $partial ? fmt_bytes($size) . ' (partial)' : fmt_bytes($size);
    $missing = $size === null || $partial ? ' missing' : '';
    $reduction = $partial ? 'n/a' : fmt_reduction($original, $size);

    return '<td' . ($class === '' ? '' : " class=\"$class\"") . '>
            <div class="metric"><span class="metric-label">final:</span> ' . $final . '</div>
            <div class="metric reduction' . $missing . '">' . $reduction . '</div>
            <div class="metric time"><span class="metric-label">time:</span> ' . fmt_ms($ms) . '</div>
        </td>';
}

$totalOriginal = array_sum(array_column($fixtures, 'size'));

// the files, from the largest to the smallest
$files = $fixtures;
usort($files, fn (array $a, array $b) => $b['size'] <=> $a['size']);

// the files in the header, the total first
$headerCells = '<th class="total-col">Total<br><span class="orig-size">original: ' . number_format($totalOriginal) . " bytes</span></th>\n"
    . implode("\n", array_map(fn (array $fixture) => '<th>' . e($fixture['name']) . '<br><span class="orig-size">original: ' . number_format($fixture['size']) . ' bytes</span></th>', $files));

/** the total time of a library, null when it has no timing */
$totalTime = function (array $minifier) use ($fixtures, $timings): ?float {
    $times = array_filter(array_map(fn (array $f) => $timings[$f['name']][$minifier['id']] ?? null, $fixtures), fn ($ms) => $ms !== null);

    return $times === [] ? null : array_sum($times);
};

// the libraries, from the fastest to the slowest (the libraries without timing last)
$ranked = $minifiers;
usort($ranked, fn (array $a, array $b) => ($totalTime($a) ?? INF) <=> ($totalTime($b) ?? INF));

// one row per library
$bodyRows = '';

foreach ($ranked as $minifier) {
    $label = '<a href="' . e($minifier['url']) . '" target="_top"' . (isset($minifier['title']) ? ' title="' . e($minifier['title']) . '"' : '') . '>' . e($minifier['label']) . '</a>';
    $totalSize = 0;
    $anyMissing = false;
    $totalMs = 0.0;

    foreach ($fixtures as $fixture) {
        $size = $sizes[$fixture['name']][$minifier['id']] ?? null;
        $totalSize += $size ?? 0;
        $anyMissing = $anyMissing || $size === null;
        $totalMs += $timings[$fixture['name']][$minifier['id']] ?? 0;
    }

    $bodyRows .= '<tr><th class="minifier-cell" scope="row">' . $label . '</th>';
    $bodyRows .= cell($totalOriginal, $totalSize, $totalMs, $anyMissing, 'total-col');

    foreach ($files as $fixture) {
        $bodyRows .= cell($fixture['size'], $sizes[$fixture['name']][$minifier['id']] ?? null, $timings[$fixture['name']][$minifier['id']] ?? null);
    }

    $bodyRows .= "</tr>\n";
}

$generated = gmdate('D, d M Y H:i:s') . ' GMT';
$meta = "Generated: $generated
Timed: {$bench['date']}
PHP: {$bench['php']}
Platform: {$bench['platform']}
Bench engine: src/bench.php (hrtime) -- time-boxed to " . (int) $bench['time'] . "ms per (file x library) with a {$bench['iterations']}-iteration floor, after a warm up run";

$html = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>CSS minification benchmark results</title>
<meta name="description" content="CSS minification benchmark results">
<meta name="keywords" content="tbela99/css, css_parser, php, css, minifier, benchmark">
<style>
  body {
    background: #0d1117;
    color: #c9d1d9;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
    margin: 0;
    padding: 2rem;
  }
  h1 { font-size: 1.4rem; margin-bottom: 0.25rem; }
  .subtitle { color: #8b949e; margin-bottom: 1.5rem; font-size: 0.9rem; }
  table {
    border-collapse: collapse;
    width: 100%;
    font-size: 0.82rem;
  }
  th, td {
    border: 1px solid #30363d;
    padding: 0.5rem 0.6rem;
    text-align: left;
    white-space: nowrap;
  }
  .table-wrapper { overflow-x: auto; max-height: calc(100vh - 8rem); }
  thead th {
    background: #161b22;
    position: sticky;
    top: 0;
    z-index: 1;
    font-weight: 600;
    vertical-align: top;
  }
  /* the minifiers stay visible when the files scroll */
  .minifier-cell {
    position: sticky;
    left: 0;
    z-index: 2;
    background: #11161c;
    font-weight: 600;
  }
  thead th.minifier-cell { z-index: 3; background: #161b22; }
  .orig-size { color: #8b949e; font-weight: 400; font-size: 0.78rem; }
  .metric { line-height: 1.5; }
  .metric-label { color: #8b949e; font-size: 0.75rem; }
  .metric.reduction { color: #7ee787; font-size: 0.78rem; font-weight: 600; }
  .metric.reduction.missing { color: #8c241a; }
  .metric.time { color: #58a6ff; font-size: 0.78rem; }
  td.total-col { background: #161b22; font-weight: 700; }
  td.total-col .metric.time { color: #79c0ff; }
  td.total-col .metric.reduction { color: #56d364; }
  td.total-col .metric.reduction.missing { color: #8c241a; }

  .meta {
    margin-top: 1.5rem;
    color: #8b949e;
    font-size: 0.8rem;
    white-space: pre-wrap;
    font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
  }
  a { color: #58a6ff; }

  /* the rows: hovered, pressed, and highlighted by a click to ease reading */
  tbody tr { cursor: pointer; }
  tbody tr:hover td, tbody tr:hover .minifier-cell { background: #1c2430; }
  tbody tr:active td, tbody tr:active .minifier-cell { background: #243042; }
  tbody tr.selected td, tbody tr.selected .minifier-cell {
    background: #1f3a5f;
    box-shadow: inset 0 1px 0 #388bfd, inset 0 -1px 0 #388bfd;
  }
  tbody tr.selected:hover td, tbody tr.selected:hover .minifier-cell { background: #24456f; }
</style>
</head>
<body>
<h1>CSS Minification Benchmark (PHP)</h1>
<div class="table-wrapper">
<table>
  <thead>
    <tr><th class="minifier-cell">Minifier</th>$headerCells</tr>
  </thead>
  <tbody>
    $bodyRows
  </tbody>
</table>
</div>
<script>
  // a click highlights the row (a second click removes the highlight). the links keep their behavior
  document.querySelector("tbody").addEventListener("click", (event) => {
    if (event.target.closest("a") == null) {
      event.target.closest("tr")?.classList.toggle("selected");
    }
  });
</script>
<div class="meta">$meta
</div>
</body>
</html>

HTML;

file_put_contents("$results/benchmark.html", $html);
echo "wrote results/benchmark.html\n";

// the markdown report: the totals, then the size and the time of every file, in results/benchmark.md. The totals are
// also in the README.md of the repository, between <!-- benchmark:start --> and <!-- benchmark:end -->
$markdown = "| Library | Total size | Reduction | Total time |\n|---------|-----------:|----------:|-----------:|\n";

foreach ($ranked as $minifier) {
    $totalSize = 0;
    $anyMissing = false;

    foreach ($fixtures as $fixture) {
        $size = $sizes[$fixture['name']][$minifier['id']] ?? null;
        $totalSize += $size ?? 0;
        $anyMissing = $anyMissing || $size === null;
    }

    $markdown .= "| [{$minifier['label']}]({$minifier['url']}) | " . ($anyMissing ? 'n/a' : fmt_bytes($totalSize))
        . ' | ' . ($anyMissing ? 'n/a' : fmt_reduction($totalOriginal, $totalSize)) . ' | ' . fmt_ms($totalTime($minifier)) . " |\n";
}

$totals = $markdown;
$markdown .= "\nThe size of the output and the mean time of every file (original size: " . number_format($totalOriginal) . " bytes):\n\n"
    . '| File | Original | ' . implode(' | ', array_map(fn (array $m) => $m['label'], $ranked)) . " |\n"
    . '|------|---------:|' . str_repeat('---------:|', count($ranked)) . "\n";

foreach ($files as $fixture) {
    $markdown .= "| {$fixture['name']} | " . number_format($fixture['size']);

    foreach ($ranked as $minifier) {
        $size = $sizes[$fixture['name']][$minifier['id']] ?? null;
        $markdown .= ' | ' . ($size === null ? 'n/a' : number_format($size) . ' (' . fmt_reduction($fixture['size'], $size) . ')')
            . '<br>' . fmt_ms($timings[$fixture['name']][$minifier['id']] ?? null);
    }

    $markdown .= " |\n";
}

$markdown .= "\nPHP {$bench['php']}, {$bench['platform']}, {$bench['date']}. Each (file x library) benchmark runs for "
    . (int) $bench['time'] . " ms and at least {$bench['iterations']} iterations, after a warm up run "
    . "([benchmark/](benchmark), [HTML report](benchmark/results/benchmark.html)).\n";

file_put_contents("$results/benchmark.md", str_replace('](benchmark/', '](../', str_replace('](benchmark)', '](..)', $markdown)));
echo "wrote results/benchmark.md\n";

$readme = dirname(__DIR__, 2) . '/README.md';
$content = file_get_contents($readme);
$updated = preg_replace('/(<!-- benchmark:start -->\n).*?(<!-- benchmark:end -->)/s', '${1}' . addcslashes($totals, '\\$') . '${2}', $content, 1, $count);

if ($count === 1 && $updated !== $content) {
    file_put_contents($readme, $updated);
    echo "updated the benchmark of README.md\n";
}
