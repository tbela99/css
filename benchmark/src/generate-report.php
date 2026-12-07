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

/** the library the ratios compare with: the extension, with its default settings */
const REFERENCE = 'css-parser';

/** a value divided by the value of the reference: x1.17 */
function fmt_ratio(int|float|null $value, int|float|null $reference): string
{
    return $value === null || !$reference ? 'n/a' : '×' . number_format($value / $reference, 2, '.', '');
}

/** one cell of the table: the final size, the reduction and the time */
function cell(int $original, ?int $size, ?float $ms, bool $partial = false, string $class = '', ?string $ratios = null): string
{
    $final = $partial ? fmt_bytes($size) . ' (partial)' : fmt_bytes($size);
    $missing = $size === null || $partial ? ' missing' : '';
    $reduction = $partial ? 'n/a' : fmt_reduction($original, $size);

    return '<td' . ($class === '' ? '' : " class=\"$class\"") . '>
            <div class="metric"><span class="metric-label">final:</span> ' . $final . '</div>
            <div class="metric reduction' . $missing . '">' . $reduction . '</div>
            <div class="metric time"><span class="metric-label">time:</span> ' . fmt_ms($ms) . '</div>'
        . ($ratios === null ? '' : '
            <div class="metric ratio">' . $ratios . '</div>') . '
        </td>';
}

$totalOriginal = array_sum(array_column($fixtures, 'size'));

// the files, from the largest to the smallest
$files = $fixtures;
usort($files, fn (array $a, array $b) => $b['size'] <=> $a['size']);

// the files in the header, the total first
$headerCells = '<th class="total-col">Total<br><span class="orig-size">original: ' . number_format($totalOriginal) . " bytes</span></th>\n"
    . implode("\n", array_map(fn (array $fixture) => '<th>' . e($fixture['name']) . '<br><span class="orig-size">original: ' . number_format($fixture['size']) . ' bytes</span></th>', $files));

/** the total size of the output of a library, null when it failed on a file */
$librarySize = function (array $minifier) use ($fixtures, $sizes): ?int {
    $total = 0;

    foreach ($fixtures as $fixture) {
        $size = $sizes[$fixture['name']][$minifier['id']] ?? null;

        if ($size === null) {
            return null;
        }

        $total += $size;
    }

    return $total;
};

/** the total time of a library, null when it has no timing */
$totalTime = function (array $minifier) use ($fixtures, $timings): ?float {
    $times = array_filter(array_map(fn (array $f) => $timings[$f['name']][$minifier['id']] ?? null, $fixtures), fn ($ms) => $ms !== null);

    return $times === [] ? null : array_sum($times);
};

// the libraries, from the fastest to the slowest (the libraries without timing last)
$ranked = $minifiers;
usort($ranked, fn (array $a, array $b) => ($totalTime($a) ?? INF) <=> ($totalTime($b) ?? INF));

// the ratios: the total size and the total time of every library divided by the ones of the reference, the extension with
// its default settings (x2.00: twice as large, twice as slow)
$referenceMinifier = array_values(array_filter($minifiers, fn (array $m) => $m['id'] === REFERENCE))[0];
$referenceSize = $librarySize($referenceMinifier);
$referenceTime = $totalTime($referenceMinifier);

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

    // the totals, to sort the rows (the libraries without a total last)
    $bodyRows .= '<tr data-time="' . ($totalTime($minifier) ?? 'Infinity') . '" data-size="' . ($librarySize($minifier) ?? 'Infinity') . '">'
        . '<th class="minifier-cell" scope="row">' . $label . '</th>';
    $ratios = '<span class="metric-label">vs ' . e($referenceMinifier['label']) . ':</span> size '
        . fmt_ratio($librarySize($minifier), $referenceSize) . ', time ' . fmt_ratio($totalTime($minifier), $referenceTime);
    $bodyRows .= cell($totalOriginal, $totalSize, $totalMs, $anyMissing, 'total-col', $ratios);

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

// the styles of the table: the report, and the performance page of the documentation (below .benchmark)
const TABLE_STYLE = <<<'CSS'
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
.metric.ratio { color: #d2a8ff; font-size: 0.78rem; }
td.total-col { background: #161b22; font-weight: 700; }
td.total-col .metric.time { color: #79c0ff; }
td.total-col .metric.reduction { color: #56d364; }
td.total-col .metric.reduction.missing { color: #8c241a; }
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
/* the order of the rows: by the total time or the total size */
.sort { display: flex; align-items: center; gap: 0.4rem; margin: 0 0 0.75rem; font-size: 0.82rem; color: #8b949e; }
.sort button { padding: 0.25rem 0.7rem; border: 1px solid #30363d; border-radius: 6px; background: #161b22; color: #c9d1d9; font: inherit; cursor: pointer; }
.sort button:hover { background: #1c2430; }
.sort button[aria-pressed="true"] { background: #1f3a5f; border-color: #388bfd; color: #fff; }
CSS;

// a click highlights the row (a second click removes the highlight), the links keep their behavior. the buttons above
// the table sort the rows by the total time (speed) or the total size (compression), the best first
const ROW_SCRIPT = <<<'JS'
for (const sort of document.querySelectorAll(".benchmark .sort, body > .sort")) {
  const body = sort.nextElementSibling.querySelector("tbody");

  body.addEventListener("click", (event) => {
    if (event.target.closest("a") == null) {
      event.target.closest("tr")?.classList.toggle("selected");
    }
  });

  sort.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-sort]");

    if (button == null) {
      return;
    }

    const key = button.dataset.sort;
    const rows = [...body.rows].sort((a, b) => Number(a.dataset[key]) - Number(b.dataset[key]));

    body.append(...rows);
    sort.querySelectorAll("button").forEach((b) => b.setAttribute("aria-pressed", String(b === button)));
  });
}
JS;

/** the rules of a style sheet below a selector: .benchmark th, .benchmark td {...} */
function scope_style(string $css, string $scope): string
{
    $css = preg_replace('#/\*.*?\*/\n?#s', '', $css);

    return preg_replace_callback('/(^|})\s*([^{}]+?)\s*\{/', fn (array $m) => $m[1] . "\n" . implode(', ', array_map(fn (string $selector) => "$scope " . trim($selector), explode(',', $m[2]))) . ' {', $css);
}

// the table: the libraries, from the fastest to the slowest, the total then the files, from the largest
$table = <<<HTML
<div class="sort" role="group" aria-label="Sort the libraries">Sort by
<button type="button" data-sort="time" aria-pressed="true">speed</button>
<button type="button" data-sort="size" aria-pressed="false">compression</button>
</div>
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
HTML;

$tableStyle = TABLE_STYLE;
$rowScript = ROW_SCRIPT;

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
.meta {
  margin-top: 1.5rem;
  color: #8b949e;
  font-size: 0.8rem;
  white-space: pre-wrap;
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}
$tableStyle
</style>
</head>
<body>
<h1>CSS Minification Benchmark (PHP)</h1>
$table
<script>
$rowScript
</script>
<div class="meta">$meta
</div>
</body>
</html>

HTML;

file_put_contents("$results/benchmark.html", $html);
echo "wrote results/benchmark.html\n";

// the markdown report: the totals, then the size and the time of every file, in results/benchmark.md. The totals are
// also in the README.md of the repository, between <!-- benchmark:start --> and <!-- benchmark:end -->, and with every
// file in files/performance.md (the performance page of the documentation)
$markdown = "| Library | Total size | Reduction | Size ratio | Total time | Time ratio |\n|---------|-----------:|----------:|-----------:|-----------:|-----------:|\n";

foreach ($ranked as $minifier) {
    $size = $librarySize($minifier);
    $time = $totalTime($minifier);

    $markdown .= "| [{$minifier['label']}]({$minifier['url']}) | " . fmt_bytes($size)
        . ' | ' . ($size === null ? 'n/a' : fmt_reduction($totalOriginal, $size))
        . ' | ' . fmt_ratio($size, $referenceSize)
        . ' | ' . fmt_ms($time)
        . ' | ' . fmt_ratio($time, $referenceTime) . " |\n";
}

$totals = $markdown;

// every file: its size and time with every library (also on the performance page of the documentation)
$files_table = '| File | Original | ' . implode(' | ', array_map(fn (array $m) => $m['label'], $ranked)) . " |\n"
    . '|------|---------:|' . str_repeat('---------:|', count($ranked)) . "\n";

foreach ($files as $fixture) {
    $files_table .= "| {$fixture['name']} | " . number_format($fixture['size']);

    foreach ($ranked as $minifier) {
        $size = $sizes[$fixture['name']][$minifier['id']] ?? null;
        $files_table .= ' | ' . ($size === null ? 'n/a' : number_format($size) . ' (' . fmt_reduction($fixture['size'], $size) . ')')
            . '<br>' . fmt_ms($timings[$fixture['name']][$minifier['id']] ?? null);
    }

    $files_table .= " |\n";
}

$markdown .= "\nThe size of the output and the mean time of every file (original size: " . number_format($totalOriginal) . " bytes):\n\n"
    . $files_table;

$markdown .= "\nPHP {$bench['php']}, {$bench['platform']}, {$bench['date']}. Each (file x library) benchmark runs for "
    . (int) $bench['time'] . " ms and at least {$bench['iterations']} iterations, after a warm up run "
    . "([benchmark/](benchmark), [HTML report](benchmark/results/benchmark.html)).\n";

file_put_contents("$results/benchmark.md", str_replace('](benchmark/', '](../', str_replace('](benchmark)', '](..)', $markdown)));
echo "wrote results/benchmark.md\n";

/**
 * replace the text between <!-- $marker:start --> and <!-- $marker:end --> of a file of the repository (the generated
 * sections of the README and of the documentation)
 *
 * @param array<string, string> $sections marker => markdown
 */
function update_sections(string $file, array $sections): void
{
    $path = dirname(__DIR__, 2) . "/$file";
    $content = file_get_contents($path);
    $updated = $content;

    foreach ($sections as $marker => $markdown) {
        $updated = preg_replace("/(<!-- $marker:start -->\\n).*?(<!-- $marker:end -->)/s", '${1}' . addcslashes($markdown, '\\$') . '${2}', $updated, 1, $count);

        if ($count !== 1) {
            fwrite(STDERR, "warning: $file has no <!-- $marker:start --> <!-- $marker:end -->\n");
        }
    }

    if ($updated !== $content) {
        file_put_contents($path, $updated);
        echo "updated the benchmark of $file\n";
    }
}

// the README: the totals. the performance page of the documentation: the totals and every file (the documentation is
// generated from it: composer docs:html, at the root of the repository)
update_sections('README.md', ['benchmark' => $totals]);
// the table of the report on the performance page: a html block (no blank line), with the styles and the script of the
// report below .benchmark
$section = "<div class=\"benchmark\">\n<style>\n.benchmark { background: #0d1117; color: #c9d1d9; padding: 1rem; border-radius: 8px; margin: 0 0 1rem; }"
    . preg_replace('/\n+/', "\n", scope_style(TABLE_STYLE, '.benchmark')) . "\n</style>\n"
    . $table . "\n<script>\n" . ROW_SCRIPT . "\n</script>\n</div>\n";
// a blank line ends the html block in the markdown converter of the documentation
$section = preg_replace('/\n\s*\n/', "\n", $section);
update_sections('files/performance.md', ['benchmark' => $totals, 'benchmark:files' => $section]);
