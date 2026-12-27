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

    // the values that sort the rows (sort buttons, headers): the time as it is displayed, the missing values last
    $data = ' data-size="' . ($size === null || $partial ? 'Infinity' : $size) . '" data-time="' . ($ms === null ? 'Infinity' : round($ms, 2)) . '"';

    return '<td' . ($class === '' ? '' : " class=\"$class\"") . $data . '>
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

// the files in the header, the total first: each one sorts the rows by its size or its time
const SORTERS = '<br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button>'
    . '<button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span>';
$headerCells = '<th class="total-col">Total<br><span class="orig-size">original: ' . number_format($totalOriginal) . ' bytes</span>' . SORTERS . "</th>\n"
    . implode("\n", array_map(fn (array $fixture) => '<th>' . e($fixture['name']) . '<br><span class="orig-size">original: ' . number_format($fixture['size']) . ' bytes</span>' . SORTERS . '</th>', $files));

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

// the total time as it is displayed (fmt_ms): the libraries with the same displayed time are sorted by size
$shownTime = fn (array $minifier): ?float => ($time = $totalTime($minifier)) === null ? null : round($time, 2);

// the libraries, from the fastest to the slowest, the smallest output first when the time is equal (the libraries
// without timing or size last)
$ranked = $minifiers;
usort($ranked, fn (array $a, array $b) => [$shownTime($a) ?? INF, $librarySize($a) ?? INF] <=> [$shownTime($b) ?? INF, $librarySize($b) ?? INF]);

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

    foreach ($fixtures as $fixture) {
        $size = $sizes[$fixture['name']][$minifier['id']] ?? null;
        $totalSize += $size ?? 0;
        $anyMissing = $anyMissing || $size === null;
    }

    $bodyRows .= '<tr>'
        . '<th class="minifier-cell" scope="row">' . $label . '</th>';
    $ratios = '<span class="metric-label">vs ' . e($referenceMinifier['label']) . ':</span> size '
        . fmt_ratio($librarySize($minifier), $referenceSize) . ', time ' . fmt_ratio($totalTime($minifier), $referenceTime);
    $bodyRows .= cell($totalOriginal, $totalSize, $totalTime($minifier), $anyMissing, 'total-col', $ratios);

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

// the colors of the table: dark (the report, and the documentation in dark mode) and light (the documentation in light
// mode)
const DARK_COLORS = '--bm-page: #0d1117; --bm-text: #c9d1d9; --bm-border: #30363d; --bm-head: #161b22; --bm-sticky: #11161c; --bm-muted: #8b949e; --bm-reduction: #7ee787; --bm-missing: #8c241a; --bm-accent: #58a6ff; --bm-ratio: #d2a8ff; --bm-total-time: #79c0ff; --bm-total-reduction: #56d364; --bm-hover: #1c2430; --bm-active: #243042; --bm-selected: #1f3a5f; --bm-selected-border: #388bfd; --bm-selected-hover: #24456f; --bm-pressed-text: #fff;';
const LIGHT_COLORS = '--bm-page: #ffffff; --bm-text: #1f2328; --bm-border: #d1d9e0; --bm-head: #f6f8fa; --bm-sticky: #ffffff; --bm-muted: #59636e; --bm-reduction: #1a7f37; --bm-missing: #cf222e; --bm-accent: #0969da; --bm-ratio: #8250df; --bm-total-time: #0550ae; --bm-total-reduction: #116329; --bm-hover: #eef3f9; --bm-active: #dde8f5; --bm-selected: #ddf4ff; --bm-selected-border: #0969da; --bm-selected-hover: #cce8fb; --bm-pressed-text: #0a3069;';

// the styles of the table: the report, and the performance page of the documentation (below .benchmark)
const TABLE_STYLE = <<<'CSS'
table {
  border-collapse: collapse;
  width: 100%;
  font-size: 0.82rem;
}
th, td {
  border: 1px solid var(--bm-border);
  padding: 0.5rem 0.6rem;
  text-align: left;
  white-space: nowrap;
}
.table-wrapper { overflow-x: auto; max-height: calc(100vh - 8rem); }
thead th {
  background: var(--bm-head);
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
  background: var(--bm-sticky);
  font-weight: 600;
}
thead th.minifier-cell { z-index: 3; background: var(--bm-head); }
.orig-size { color: var(--bm-muted); font-weight: 400; font-size: 0.78rem; }
.metric { line-height: 1.5; }
.metric-label { color: var(--bm-muted); font-size: 0.75rem; }
.metric.reduction { color: var(--bm-reduction); font-size: 0.78rem; font-weight: 600; }
.metric.reduction.missing { color: var(--bm-missing); }
.metric.time { color: var(--bm-accent); font-size: 0.78rem; }
.metric.ratio { color: var(--bm-ratio); font-size: 0.78rem; }
td.total-col { background: var(--bm-head); font-weight: 700; }
td.total-col .metric.time { color: var(--bm-total-time); }
td.total-col .metric.reduction { color: var(--bm-total-reduction); }
td.total-col .metric.reduction.missing { color: var(--bm-missing); }
a { color: var(--bm-accent); }
/* the rows: hovered, pressed, and highlighted by a click to ease reading */
tbody tr { cursor: pointer; }
tbody tr:hover td, tbody tr:hover .minifier-cell { background: var(--bm-hover); }
tbody tr:active td, tbody tr:active .minifier-cell { background: var(--bm-active); }
tbody tr.selected td, tbody tr.selected .minifier-cell {
  background: var(--bm-selected);
  box-shadow: inset 0 1px 0 var(--bm-selected-border), inset 0 -1px 0 var(--bm-selected-border);
}
tbody tr.selected:hover td, tbody tr.selected:hover .minifier-cell { background: var(--bm-selected-hover); }
/* the order of the rows: by the total time or the total size */
.sort { display: flex; align-items: center; gap: 0.4rem; margin: 0 0 0.75rem; font-size: 0.82rem; color: var(--bm-muted); }
.sort button { padding: 0.25rem 0.7rem; border: 1px solid var(--bm-border); border-radius: 6px; background: var(--bm-head); color: var(--bm-text); font: inherit; cursor: pointer; }
.sort button:hover { background: var(--bm-hover); }
.sort button[aria-pressed="true"] { background: var(--bm-selected); border-color: var(--bm-selected-border); color: var(--bm-pressed-text); }
/* the headers sort the rows: by library, and by the size or the time of a file. the arrow of the order */
.sorters { display: inline-flex; gap: 0.6rem; margin-top: 0.3rem; }
.sorter { padding: 0; border: 0; background: none; color: var(--bm-muted); font: inherit; font-size: 0.75rem; font-weight: 600; cursor: pointer; }
th.minifier-cell .sorter { color: inherit; font-size: inherit; }
.sorter:hover, .sorter[data-order="ascending"], .sorter[data-order="descending"] { color: var(--bm-accent); }
.sorter::after { content: " ↕"; opacity: 0.5; }
.sorter[data-order="ascending"]::after { content: " ↑"; opacity: 1; }
.sorter[data-order="descending"]::after { content: " ↓"; opacity: 1; }
CSS;

// a click highlights the row (a second click removes the highlight), the links keep their behavior. the buttons of the
// headers sort the rows by library, or by the size or the time of a file (or of the total), a second click reverses the
// order. the buttons above the table sort the rows by the time (speed) or the size (compression) of the column, the best
// first. the rows with the same size are sorted by time, the fastest first in both orders, the ones with the same time
// by size
const ROW_SCRIPT = <<<'JS'
for (const sort of document.querySelectorAll(".benchmark .sort, #parsers .sort, #large .sort, body > .sort")) {
  const table = sort.nextElementSibling.querySelector("table");
  const body = table.tBodies[0];
  const sorters = [...table.tHead.querySelectorAll(".sorter")];
  let key = "time";
  let column = 1;
  let direction = 1;

  body.addEventListener("click", (event) => {
    if (event.target.closest("a") == null) {
      event.target.closest("tr")?.classList.toggle("selected");
    }
  });

  const compare = (a, b, name) => {
    const x = Number(a.cells[column].dataset[name]);
    const y = Number(b.cells[column].dataset[name]);

    return x === y ? 0 : x < y ? -1 : 1;
  };
  const sorted = (a, b) => {
    if (key === "name") {
      return direction * a.cells[0].textContent.trim().localeCompare(b.cells[0].textContent.trim(), undefined, {numeric: true, sensitivity: "base"});
    }

    // the time, when it breaks a tie of size, is always ascending (the fastest first)
    return key === "time"
      ? direction * (compare(a, b, "time") || compare(a, b, "size"))
      : direction * compare(a, b, "size") || compare(a, b, "time");
  };
  const order = () => {
    body.append(...[...body.rows].sort(sorted));
    sort.querySelectorAll("button").forEach((b) => b.setAttribute("aria-pressed", String(key !== "name" && b.dataset.sort === key)));

    for (const sorter of sorters) {
      const active = sorter.dataset.key === key && (key === "name" || sorter.closest("th").cellIndex === column);

      sorter.dataset.order = active ? (direction === 1 ? "ascending" : "descending") : "none";
    }

    for (const header of table.tHead.rows[0].cells) {
      header.setAttribute("aria-sort", header.querySelector('.sorter:not([data-order="none"])')?.dataset.order ?? "none");
    }
  };

  sort.addEventListener("click", (event) => {
    const button = event.target.closest("button[data-sort]");

    if (button != null) {
      key = button.dataset.sort;
      direction = 1;
      order();
    }
  });

  for (const sorter of sorters) {
    sorter.addEventListener("click", () => {
      const index = sorter.dataset.key === "name" ? 0 : sorter.closest("th").cellIndex;

      direction = sorter.dataset.key === key && (key === "name" || index === column) ? -direction : 1;
      key = sorter.dataset.key;
      column = key === "name" ? column : index;
      order();
    });
  }

  order();
}
JS;

// the tables of the visitors: a click highlights the row (a second click removes the highlight). the headers sort the
// rows by the name of the case, or by the time of a build, the fastest first, a second click reverses the order. the
// rows without a time stay last
const API_SCRIPT = <<<'JS'
for (const table of document.querySelectorAll("#api table")) {
  const body = table.tBodies[0];
  const sorters = [...table.tHead.querySelectorAll(".sorter")];
  let column = -1;
  let direction = 1;

  body.addEventListener("click", (event) => {
    event.target.closest("tr")?.classList.toggle("selected");
  });

  const time = (row) => Number(row.cells[column].dataset.time);
  const sorted = (a, b) => {
    if (column === 0) {
      return direction * a.cells[0].textContent.trim().localeCompare(b.cells[0].textContent.trim(), undefined, {numeric: true, sensitivity: "base"});
    }

    const x = time(a);
    const y = time(b);

    // the rows without a time stay last in both orders
    return x === y ? 0 : x === Infinity ? 1 : y === Infinity ? -1 : direction * (x - y);
  };

  for (const sorter of sorters) {
    sorter.addEventListener("click", () => {
      const index = sorter.closest("th").cellIndex;

      direction = index === column ? -direction : 1;
      column = index;
      body.append(...[...body.rows].sort(sorted));

      for (const other of sorters) {
        const header = other.closest("th");

        other.dataset.order = header.cellIndex === column ? (direction === 1 ? "ascending" : "descending") : "none";
        header.setAttribute("aria-sort", other.dataset.order);
      }
    });
  }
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
    <tr><th class="minifier-cell"><button type="button" class="sorter" data-key="name" aria-label="Sort by library">Minifier</button></th>$headerCells</tr>
  </thead>
  <tbody>
    $bodyRows
  </tbody>
</table>
</div>
HTML;

$apiFile = "$results/api-results.json";
$api = null;

if (is_file($apiFile)) {
    $apiReport = json_decode(file_get_contents($apiFile), true, flags: JSON_THROW_ON_ERROR);
    $apiBuilds = $apiReport['builds'];
    $apiReference = $apiBuilds[0];
    $apiTables = '';

    foreach ($apiReport['suites'] as $suite) {
        $apiTables .= '<h2>' . e($suite['title']) . "</h2>\n<div class=\"table-wrapper\">\n<table>\n";
        // the headers sort the rows: by the name of the case, or by the time of a build
        $apiTables .= '  <thead><tr><th scope="col"><button type="button" class="sorter" data-key="name" aria-label="Sort by case">Case</button></th>'
            . implode('', array_map(fn (string $build): string => '<th scope="col">' . e($build) . '<br><span class="sorters"><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>', $apiBuilds)) . "</tr></thead>\n";
        $apiTables .= "  <tbody>\n";

        foreach ($suite['cases'] as $case) {
            $apiTables .= '    <tr><th scope="row">' . e($case['label']) . '</th>';
            $max = max(array_values($case['times']));

            foreach ($apiBuilds as $build) {
                $time = $case['times'][$build] ?? null;

                if ($time === null) {
                    $apiTables .= '<td data-time="Infinity"><span class="time">n/a</span></td>';
                    continue;
                }

                $width = $max > 0 ? $time / $max * 100 : 0;
                $referenceTime = $case['times'][$apiReference] ?? null;
                $ratio = $referenceTime && $time ? $referenceTime / $time : null;
                $speed = $build === $apiReference || $ratio === null
                    ? ''
                    : ' <span class="' . ($ratio >= 1 ? 'faster' : 'slower') . '">' . ($ratio >= 1 ? number_format($ratio, 2) . 'x faster' : number_format(1 / $ratio, 2) . 'x slower') . '</span>';
                $apiTables .= '<td data-time="' . round($time, 4) . '"><span class="time">' . number_format($time, 2) . ' ms</span>' . $speed
                    . '<div class="bar" style="width:' . number_format($width, 1) . '%"></div></td>';
            }

            $apiTables .= "</tr>\n";
        }

        $apiTables .= "  </tbody>\n</table>\n</div>\n";
    }

    $api = '<div class="subtitle">' . e(implode(' vs ', $apiBuilds)) . ': ' . e($apiReport['file']) . ' (' . number_format($apiReport['size']) . " bytes). Median time, lower is better.</div>\n"
        . $apiTables
        . '<div class="meta">Generated: ' . e($apiReport['date']) . "\n"
        . 'PHP: ' . e($apiReport['php']) . "\n"
        . 'Platform: ' . e($apiReport['platform']) . "\n"
        . 'Bench engine: ' . (int) $apiReport['duration'] . " ms per case, one process per build</div>";
}

// the large files (bench-large.php): the minifiers, the builds with the default settings and in fast mode, the total then the files
$largeFile = "$results/large-results.json";
$large = null;

if (is_file($largeFile)) {
    $largeReport = json_decode(file_get_contents($largeFile), true, flags: JSON_THROW_ON_ERROR);
    $largeFiles = $largeReport['files'];
    $largeOriginal = array_sum(array_column($largeFiles, 'size'));
    $largeHeader = '<th class="total-col">Total<br><span class="orig-size">original: ' . number_format($largeOriginal) . ' bytes</span>' . SORTERS . "</th>\n"
        . implode("\n", array_map(fn (array $file) => '<th>' . e($file['file']) . '<br><span class="orig-size">original: ' . number_format($file['size']) . ' bytes</span>' . SORTERS . '</th>', $largeFiles));
    $largeRows = '';

    foreach ($largeReport['rows'] as $row) {
        $fileResults = array_map(fn (int $index): ?array => $row['results'][$index] ?? null, array_keys($largeFiles));
        $complete = !in_array(null, $fileResults, true);
        $largeRows .= '<tr><th class="minifier-cell" scope="row">' . e("{$row['label']} ({$row['variant']})") . '</th>'
            . cell($largeOriginal, $complete ? array_sum(array_column($fileResults, 'size')) : null, $complete ? array_sum(array_column($fileResults, 'time')) : null, false, 'total-col');

        foreach ($fileResults as $index => $result) {
            $largeRows .= cell($largeFiles[$index]['size'], $result['size'] ?? null, $result['time'] ?? null);
        }

        $largeRows .= "</tr>\n";
    }

    $large = <<<HTML
<h2>Transform output</h2>
<div class="subtitle">Final CSS size, reduction and median time. The ratios compare final output size with each original file.</div>
<div class="sort" role="group" aria-label="Sort the minifiers">Sort by
<button type="button" data-sort="time" aria-pressed="true">speed</button>
<button type="button" data-sort="size" aria-pressed="false">compression</button>
</div>
<div class="table-wrapper">
<table>
  <thead>
    <tr><th class="minifier-cell"><button type="button" class="sorter" data-key="name" aria-label="Sort by minifier">Minifier</button></th>$largeHeader</tr>
  </thead>
  <tbody>
    $largeRows
  </tbody>
</table>
</div>
HTML
        . '<div class="meta">Generated: ' . e($largeReport['date']) . "\n"
        . 'PHP: ' . e($largeReport['php']) . "\n"
        . 'Platform: ' . e($largeReport['platform']) . "\n"
        . 'Bench engine: src/bench-large.php, ' . (int) $largeReport['duration'] . " ms per case, one process per minifier</div>";
}

$apiStyle = <<<'CSS'
#api h2, #large h2 { font-size: 1.05rem; margin: 2rem 0 0.6rem; }
#api .table-wrapper { max-height: none; }
#api table { table-layout: fixed; min-width: 60rem; }
#api th:first-child { width: 28%; }
#api tbody th { background: var(--bm-head); font-weight: 600; white-space: normal; }
#api thead th:first-child .sorter { color: inherit; font-size: inherit; }
/* the headers of the rows follow the highlight of their row */
#api tbody tr:hover th { background: var(--bm-hover); }
#api tbody tr:active th { background: var(--bm-active); }
#api tbody tr.selected th { background: var(--bm-selected); box-shadow: inset 0 1px 0 var(--bm-selected-border), inset 0 -1px 0 var(--bm-selected-border); }
#api tbody tr.selected:hover th { background: var(--bm-selected-hover); }
#api .time { font-variant-numeric: tabular-nums; }
#api .faster, #api .slower { font-size: 0.75rem; margin-left: 0.4rem; }
#api .faster { color: var(--bm-reduction); }
#api .slower { color: #f0883e; }
#api .bar { background: var(--bm-accent); border-radius: 2px; height: 4px; margin-top: 0.4rem; min-width: 1px; }
.tabs { display: flex; gap: 0.3rem; margin: 1rem 0; border-bottom: 1px solid var(--bm-border); }
.tabs button { background: none; color: var(--bm-muted); border: 0; border-bottom: 2px solid transparent; padding: 0.5rem 0.9rem; font: inherit; font-size: 0.9rem; cursor: pointer; }
.tabs button:hover { color: var(--bm-text); }
.tabs button:focus-visible { outline: 2px solid var(--bm-accent); outline-offset: -2px; }
.tabs button[aria-selected="true"] { color: var(--bm-text); border-bottom-color: var(--bm-accent); font-weight: 600; }
[role="tabpanel"][hidden] { display: none; }
CSS;

$tableStyle = ':root { ' . DARK_COLORS . " }\n" . TABLE_STYLE . "\n" . $apiStyle;
$rowScript = ROW_SCRIPT . ($api === null ? '' : "\n" . API_SCRIPT);
$tabs = $api === null && $large === null ? '' : '<div class="tabs" role="tablist" aria-label="Benchmarks">
  <button type="button" role="tab" id="tab-parsers" aria-controls="parsers" aria-selected="true">Minifiers</button>'
    . ($api === null ? '' : '
  <button type="button" role="tab" id="tab-api" aria-controls="api" aria-selected="false" tabindex="-1">Visitors</button>')
    . ($large === null ? '' : '
  <button type="button" role="tab" id="tab-large" aria-controls="large" aria-selected="false" tabindex="-1">Large files</button>') . '
</div>';
$apiPanel = $api === null ? '' : '<div id="api" role="tabpanel" aria-labelledby="tab-api" hidden>' . "\n" . $api . "\n</div>";
$largePanel = $large === null ? '' : '<div id="large" role="tabpanel" aria-labelledby="tab-large" hidden>' . "\n" . $large . "\n</div>";
$parserPanelAttributes = $tabs === '' ? '' : ' role="tabpanel" aria-labelledby="tab-parsers"';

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
  background: var(--bm-page);
  color: var(--bm-text);
  font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Helvetica, Arial, sans-serif;
  margin: 0;
  padding: 2rem;
}
h1 { font-size: 1.4rem; margin-bottom: 0.25rem; }
.meta {
  margin-top: 1.5rem;
  color: var(--bm-muted);
  font-size: 0.8rem;
  white-space: pre-wrap;
  font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
}
$tableStyle
</style>
</head>
<body>
<h1>CSS Benchmark (PHP)</h1>
$tabs
<div id="parsers"$parserPanelAttributes>
$table
<div class="meta">$meta
</div>
</div>
$apiPanel
$largePanel
<script>
$rowScript
const tabs = [...document.querySelectorAll('[role="tab"]')];
const select = (id) => {
  for (const tab of tabs) {
    const selected = tab.getAttribute("aria-controls") === id;
    tab.setAttribute("aria-selected", String(selected));
    tab.tabIndex = selected ? 0 : -1;
    document.getElementById(tab.getAttribute("aria-controls")).hidden = !selected;
  }
};
const selectFragment = () => {
  const id = location.hash.slice(1);
  select(tabs.some((tab) => tab.getAttribute("aria-controls") === id) ? id : "parsers");
};
for (const tab of tabs) {
  tab.addEventListener("click", () => {
    const id = tab.getAttribute("aria-controls");
    select(id);
    history.replaceState(null, "", "#" + id);
  });
  tab.addEventListener("keydown", (event) => {
    const step = event.key === "ArrowRight" ? 1 : event.key === "ArrowLeft" ? -1 : 0;
    if (step !== 0) {
      const next = tabs[(tabs.indexOf(tab) + step + tabs.length) % tabs.length];
      next.focus();
      next.click();
    }
  });
}
addEventListener("hashchange", selectFragment);
selectFragment();
</script>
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
// report below .benchmark. its colors follow the theme of the page: the system one, or the one of the toggle (data-theme)
$section = "<div class=\"benchmark\">\n<style>\n.benchmark { " . LIGHT_COLORS . " background: var(--bm-page); color: var(--bm-text); border: 1px solid var(--bm-border); padding: 1rem; border-radius: 8px; margin: 0 0 1rem; }\n"
    . "@media (prefers-color-scheme: dark) { :root:not([data-theme]) .benchmark { " . DARK_COLORS . " } }\n"
    . ':root[data-theme="dark"] .benchmark { ' . DARK_COLORS . ' }'
    . preg_replace('/\n+/', "\n", scope_style(TABLE_STYLE, '.benchmark')) . "\n</style>\n"
    . $table . "\n<script>\n" . ROW_SCRIPT . "\n</script>\n</div>\n";
// a blank line ends the html block in the markdown converter of the documentation
$section = preg_replace('/\n\s*\n/', "\n", $section);
update_sections('files/performance.md', ['benchmark' => $totals, 'benchmark:files' => $section]);

// the large files (large-results.json, bench-large.php): on the performance page, the time and the output of the builds,
// then the other libraries, between <!-- benchmark:large:start --> and <!-- benchmark:large:end -->. On the page of the
// WebAssembly package, the time of the builds. The ratios compare with the extension (the first build)
if ($large !== null) {
    $largeMs = fn (?array $result): string => $result === null ? 'n/a' : number_format($result['time']) . ' ms';
    // the builds have a fast mode, the other libraries their default minification only
    $variants = [];

    foreach ($largeReport['rows'] as $row) {
        $variants[$row['label']][$row['variant']] = $row['results'];
    }

    $builds = array_keys(array_filter($variants, fn (array $results): bool => isset($results['fast mode'])));
    $libraries = array_keys(array_diff_key($variants, array_flip($builds)));
    $reference = $variants[$builds[0]];

    // the time of the builds
    $largeTimes = '| File | ' . implode(' | ', $builds) . " |\n|------|" . str_repeat('-----:|', count($builds)) . "\n";

    foreach ($largeFiles as $index => $file) {
        foreach (['default' => '', 'fast mode' => ', `fastMode`'] as $variant => $suffix) {
            $largeTimes .= "| {$file['file']}$suffix";

            foreach ($builds as $position => $build) {
                $result = $variants[$build][$variant][$index] ?? null;
                $largeTimes .= ' | ' . $largeMs($result)
                    . ($position === 0 || $result === null ? '' : ' (' . fmt_ratio($result['time'], $reference[$variant][$index]['time'] ?? null) . ')');
            }

            $largeTimes .= " |\n";
        }
    }

    // the output of the builds: the one of the extension, and whether the other builds return the same
    $same = true;
    $largeSizes = "| File | Size | Default settings | `fastMode` |\n|------|-----:|-----------------:|-----------:|\n";

    foreach ($largeFiles as $index => $file) {
        $largeSizes .= "| {$file['file']} | " . fmt_bytes($file['size']);

        foreach (['default', 'fast mode'] as $variant) {
            $size = $reference[$variant][$index]['size'] ?? null;
            $largeSizes .= ' | ' . fmt_bytes($size) . ($size === null ? '' : ' (' . fmt_reduction($file['size'], $size) . ')');

            foreach ($builds as $build) {
                $same = $same && ($variants[$build][$variant][$index]['size'] ?? null) === $size;
            }
        }

        $largeSizes .= " |\n";
    }

    // the other libraries: the size, the reduction, the time and its ratio to the extension with the default settings
    $largeLibraries = '';

    if ($libraries !== []) {
        $largeLibraries = '| Library | ' . implode(' | ', array_column($largeFiles, 'file')) . " |\n|---------|" . str_repeat('-----:|', count($largeFiles)) . "\n";

        foreach ($libraries as $library) {
            $largeLibraries .= "| $library";

            foreach ($largeFiles as $index => $file) {
                $result = $variants[$library]['default'][$index] ?? null;
                $largeLibraries .= ' | ' . ($result === null ? 'n/a' : number_format($result['size']) . ' (' . fmt_reduction($file['size'], $result['size']) . ')<br>'
                    . $largeMs($result) . ' (' . fmt_ratio($result['time'], $reference['default'][$index]['time'] ?? null) . ')');
            }

            $largeLibraries .= " |\n";
        }
    }

    $largeMeta = "PHP {$largeReport['php']}, {$largeReport['platform']}, {$largeReport['date']}. The median time of at least 5 runs and "
        . (int) $largeReport['duration'] . " ms, after 3 warm up runs, each library in its own process (`npm run large`).\n";

    update_sections('files/performance.md', ['benchmark:large' => $largeTimes . "\n"
        . ($same ? 'The output of the builds is identical:' : 'The output of the extension (the builds differ):') . "\n\n" . $largeSizes
        . ($largeLibraries === '' ? '' : "\nThe other libraries, with their default settings: the size of the output, its reduction, the median time and its ratio to the extension:\n\n" . $largeLibraries)
        . "\n" . $largeMeta]);
    update_sections('files/wasm.md', ['benchmark:large' => $largeTimes . "\n" . $largeMeta]);
}
