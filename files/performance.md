---
title: Performance
---

# Performance

The minification of real-world stylesheets with the extension and with the other CSS parsers and minifiers written
in PHP. The benchmark lives in the [benchmark/](https://github.com/tbela99/css/tree/master/benchmark) directory of the
repository, and its interactive report is [here](./benchmark.html).

The benchmark uses the checked-in fixtures and default PHP benchmark setup, including the package versions shown in
the results below. Run `npm run benchmark` to repeat it in the current environment and `npm run report` to regenerate
the reports from the latest JSON results.

## The libraries

| Library | Kind | Settings |
|---------|------|----------|
| [tbela99/css](https://github.com/tbela99/css) | parser (native extension, Rust) | `transform($css)`: the default minification |
| [tbela99/css (fast)](https://github.com/tbela99/css) | parser (native extension, Rust) | `transform($css, ['fastMode' => true])`: the inexpensive minifications only |
| [tbela/css-wasm](https://github.com/tbela99/css-wasm) | parser (WebAssembly, wasmtime through FFI) | `transform($css)`: the default minification, in a process without the extension |
| [sabberworm/php-css-parser](https://github.com/MyIntervals/PHP-CSS-Parser) | parser | `(new Parser($css))->parse()->render(OutputFormat::createCompact())` |
| [cerdic/css-tidy](https://github.com/Cerdic/CSSTidy) | parser | CSSTidy with the `highest` template |
| [scssphp/scssphp](https://github.com/scssphp/scssphp) | parser (Sass compiler) | plain CSS syntax, compressed output |
| [wikimedia/less.php](https://github.com/wikimedia/less.php) | parser (Less compiler) | `['compress' => true]` |
| [matthiasmullie/minify](https://github.com/matthiasmullie/minify) | minifier (regular expressions) | `(new CSS($css))->minify()` |
| [tubalmartin/cssmin](https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port) | minifier (port of the YUI compressor) | `(new Minifier())->run($css)` |
| [wikimedia/minify](https://github.com/wikimedia/minify) | minifier (MediaWiki) | `CSSMin::minify($css)` |

The parsers build a tree of the stylesheet and print it, the minifiers rewrite its text without a tree. Every
library runs with its default settings: some keep the license comments (`/*! ... */`), the extension removes them.

[natxet/cssmin](https://github.com/natxet/CssMin) is not included: it removes the declarations it does not understand,
like the values with `var()` (`.text-white{--text-opacity:1;color:#fff;color:rgba(255,255,255,var(--text-opacity))}`
becomes `.text-white{--text-opacity:1;color:#fff;}`), its output is smaller but not the same stylesheet.

## The files

The files are the ones of the [benchmark of the JavaScript packages](https://tbela99.github.io/css-parser/benchmark/index.html):
the output sizes of the extension and of the JavaScript packages can be compared. foundation.css and fotorama.css are
skipped, as in that benchmark: they crash esbuild and lightningcss.

## Results

The total of the files, from the fastest to the slowest. The ratios compare every library with the extension (its
default settings): the size ratio is its total output size divided by the one of the extension, the time ratio its
total time divided by the one of the extension (×2.00: twice as large, twice as slow). A click on a column header
sorts the table by the column, a second click reverses the order. The libraries with the same size are sorted by time,
the ones with the same time by size, the fastest and the smallest first in both orders.

<!-- benchmark:start -->
| Library | Total size | Reduction | Size ratio | Total time | Time ratio |
|---------|-----------:|----------:|-----------:|-----------:|-----------:|
| [wikimedia/minify - 2.13.0](https://github.com/wikimedia/minify) | 2,538,612 bytes | -20.1% | ×1.18 | 21.53 ms | ×0.15 |
| [tbela99/css (fast) - 2.7.0](https://github.com/tbela99/css) | 2,324,372 bytes | -26.8% | ×1.08 | 53.73 ms | ×0.37 |
| [matthiasmullie/minify - 1.3.76](https://github.com/matthiasmullie/minify) | 2,543,054 bytes | -20.0% | ×1.18 | 124.98 ms | ×0.86 |
| [tbela99/css - 2.7.0](https://github.com/tbela99/css) | 2,153,473 bytes | -32.2% | ×1.00 | 130.79 ms | ×0.90 |
| [tbela/css-wasm - 2.7.0](https://github.com/tbela99/css-wasm) | 2,153,473 bytes | -32.2% | ×1.00 | 183.17 ms | ×1.26 |
| [tubalmartin/cssmin - 4.1.1](https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port) | 2,526,249 bytes | -20.5% | ×1.17 | 357.59 ms | ×2.47 |
| [cerdic/css-tidy - 3.1.1](https://github.com/Cerdic/CSSTidy) | 2,499,217 bytes | -21.3% | ×1.16 | 998.78 ms | ×6.89 |
| [wikimedia/less.php - 5.5.2](https://github.com/wikimedia/less.php) | 2,562,943 bytes | -19.3% | ×1.19 | 2083.04 ms | ×14.37 |
| [sabberworm/php-css-parser - 9.5.0](https://github.com/MyIntervals/PHP-CSS-Parser) | 2,516,244 bytes | -20.8% | ×1.17 | 2574.95 ms | ×17.77 |
| [scssphp/scssphp - 2.1.0](https://github.com/scssphp/scssphp) | 2,581,674 bytes | -18.8% | ×1.20 | 6220.10 ms | ×42.92 |
<!-- benchmark:end -->

Every library, from the fastest to the slowest: the total, then the size of the output and the mean time of every
file, from the largest. The size and time of every header sort the libraries by the file (or the total), a second click
reverses the order, and Minifier sorts them by name. The buttons sort them by speed (the time) or compression (the size)
of the column. The libraries with the same time are sorted by size, the ones with the same size by time, always the
fastest first. A click on a row highlights it:

<!-- benchmark:files:start -->
<div class="benchmark">
<style>
.benchmark { --bm-page: #ffffff; --bm-text: #1f2328; --bm-border: #d1d9e0; --bm-head: #f6f8fa; --bm-sticky: #ffffff; --bm-muted: #59636e; --bm-reduction: #1a7f37; --bm-missing: #cf222e; --bm-accent: #0969da; --bm-ratio: #8250df; --bm-total-time: #0550ae; --bm-total-reduction: #116329; --bm-hover: #eef3f9; --bm-active: #dde8f5; --bm-selected: #ddf4ff; --bm-selected-border: #0969da; --bm-selected-hover: #cce8fb; --bm-pressed-text: #0a3069; background: var(--bm-page); color: var(--bm-text); border: 1px solid var(--bm-border); padding: 1rem; border-radius: 8px; margin: 0 0 1rem; }
@media (prefers-color-scheme: dark) { :root:not([data-theme]) .benchmark { --bm-page: #0d1117; --bm-text: #c9d1d9; --bm-border: #30363d; --bm-head: #161b22; --bm-sticky: #11161c; --bm-muted: #8b949e; --bm-reduction: #7ee787; --bm-missing: #8c241a; --bm-accent: #58a6ff; --bm-ratio: #d2a8ff; --bm-total-time: #79c0ff; --bm-total-reduction: #56d364; --bm-hover: #1c2430; --bm-active: #243042; --bm-selected: #1f3a5f; --bm-selected-border: #388bfd; --bm-selected-hover: #24456f; --bm-pressed-text: #fff; } }
:root[data-theme="dark"] .benchmark { --bm-page: #0d1117; --bm-text: #c9d1d9; --bm-border: #30363d; --bm-head: #161b22; --bm-sticky: #11161c; --bm-muted: #8b949e; --bm-reduction: #7ee787; --bm-missing: #8c241a; --bm-accent: #58a6ff; --bm-ratio: #d2a8ff; --bm-total-time: #79c0ff; --bm-total-reduction: #56d364; --bm-hover: #1c2430; --bm-active: #243042; --bm-selected: #1f3a5f; --bm-selected-border: #388bfd; --bm-selected-hover: #24456f; --bm-pressed-text: #fff; }
.benchmark table {
  border-collapse: collapse;
  width: 100%;
  font-size: 0.82rem;
}
.benchmark th, .benchmark td {
  border: 1px solid var(--bm-border);
  padding: 0.5rem 0.6rem;
  text-align: left;
  white-space: nowrap;
}
.benchmark .table-wrapper { overflow-x: auto; max-height: calc(100vh - 8rem); }
.benchmark thead th {
  background: var(--bm-head);
  position: sticky;
  top: 0;
  z-index: 1;
  font-weight: 600;
  vertical-align: top;
}
.benchmark .minifier-cell {
  position: sticky;
  left: 0;
  z-index: 2;
  background: var(--bm-sticky);
  font-weight: 600;
}
.benchmark thead th.minifier-cell { z-index: 3; background: var(--bm-head); }
.benchmark .orig-size { color: var(--bm-muted); font-weight: 400; font-size: 0.78rem; }
.benchmark .metric { line-height: 1.5; }
.benchmark .metric-label { color: var(--bm-muted); font-size: 0.75rem; }
.benchmark .metric.reduction { color: var(--bm-reduction); font-size: 0.78rem; font-weight: 600; }
.benchmark .metric.reduction.missing { color: var(--bm-missing); }
.benchmark .metric.time { color: var(--bm-accent); font-size: 0.78rem; }
.benchmark .metric.ratio { color: var(--bm-ratio); font-size: 0.78rem; }
.benchmark td.total-col { background: var(--bm-head); font-weight: 700; }
.benchmark td.total-col .metric.time { color: var(--bm-total-time); }
.benchmark td.total-col .metric.reduction { color: var(--bm-total-reduction); }
.benchmark td.total-col .metric.reduction.missing { color: var(--bm-missing); }
.benchmark a { color: var(--bm-accent); }
.benchmark tbody tr { cursor: pointer; }
.benchmark tbody tr:hover td, .benchmark tbody tr:hover .minifier-cell { background: var(--bm-hover); }
.benchmark tbody tr:active td, .benchmark tbody tr:active .minifier-cell { background: var(--bm-active); }
.benchmark tbody tr.selected td, .benchmark tbody tr.selected .minifier-cell {
  background: var(--bm-selected);
  box-shadow: inset 0 1px 0 var(--bm-selected-border), inset 0 -1px 0 var(--bm-selected-border);
}
.benchmark tbody tr.selected:hover td, .benchmark tbody tr.selected:hover .minifier-cell { background: var(--bm-selected-hover); }
.benchmark .sort { display: flex; align-items: center; gap: 0.4rem; margin: 0 0 0.75rem; font-size: 0.82rem; color: var(--bm-muted); }
.benchmark .sort button { padding: 0.25rem 0.7rem; border: 1px solid var(--bm-border); border-radius: 6px; background: var(--bm-head); color: var(--bm-text); font: inherit; cursor: pointer; }
.benchmark .sort button:hover { background: var(--bm-hover); }
.benchmark .sort button[aria-pressed="true"] { background: var(--bm-selected); border-color: var(--bm-selected-border); color: var(--bm-pressed-text); }
.benchmark .sorters { display: inline-flex; gap: 0.6rem; margin-top: 0.3rem; }
.benchmark .sorter { padding: 0; border: 0; background: none; color: var(--bm-muted); font: inherit; font-size: 0.75rem; font-weight: 600; cursor: pointer; }
.benchmark th.minifier-cell .sorter { color: inherit; font-size: inherit; }
.benchmark .sorter:hover, .benchmark .sorter[data-order="ascending"], .benchmark .sorter[data-order="descending"] { color: var(--bm-accent); }
.benchmark .sorter::after { content: " ↕"; opacity: 0.5; }
.benchmark .sorter[data-order="ascending"]::after { content: " ↑"; opacity: 1; }
.benchmark .sorter[data-order="descending"]::after { content: " ↓"; opacity: 1; }
</style>
<div class="sort" role="group" aria-label="Sort the libraries">Sort by
<button type="button" data-sort="time" aria-pressed="true">speed</button>
<button type="button" data-sort="size" aria-pressed="false">compression</button>
</div>
<div class="table-wrapper">
<table>
  <thead>
    <tr><th class="minifier-cell"><button type="button" class="sorter" data-key="name" aria-label="Sort by library">Minifier</button></th><th class="total-col">Total<br><span class="orig-size">original: 3,177,483 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>tailwind.css<br><span class="orig-size">original: 2,380,419 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>bootstrap-5.css<br><span class="orig-size">original: 205,484 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>bootstrap-4.css<br><span class="orig-size">original: 200,078 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>font-awesome.css<br><span class="orig-size">original: 106,394 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>animate.css<br><span class="orig-size">original: 95,374 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>font-awesome-all.css<br><span class="orig-size">original: 73,117 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>inuit.css<br><span class="orig-size">original: 53,133 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>pure.css<br><span class="orig-size">original: 28,843 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>blueprint.css<br><span class="orig-size">original: 17,422 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>960.css<br><span class="orig-size">original: 9,989 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>normalize.css<br><span class="orig-size">original: 6,138 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>reset.css<br><span class="orig-size">original: 1,092 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th></tr>
  </thead>
  <tbody>
    <tr><th class="minifier-cell" scope="row"><a href="https://github.com/wikimedia/minify" target="_top" title="CSSMin, the minifier of MediaWiki">wikimedia/minify - 2.13.0</a></th><td class="total-col" data-size="2538612" data-time="21.53">
            <div class="metric"><span class="metric-label">final:</span> 2,538,612 bytes</div>
            <div class="metric reduction">-20.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 21.53 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.18, time ×0.16</div>
        </td><td data-size="1935801" data-time="14.93">
            <div class="metric"><span class="metric-label">final:</span> 1,935,801 bytes</div>
            <div class="metric reduction">-18.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 14.93 ms</div>
        </td><td data-size="166605" data-time="1.78">
            <div class="metric"><span class="metric-label">final:</span> 166,605 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.78 ms</div>
        </td><td data-size="164760" data-time="1.74">
            <div class="metric"><span class="metric-label">final:</span> 164,760 bytes</div>
            <div class="metric reduction">-17.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.74 ms</div>
        </td><td data-size="81953" data-time="0.92">
            <div class="metric"><span class="metric-label">final:</span> 81,953 bytes</div>
            <div class="metric reduction">-23.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.92 ms</div>
        </td><td data-size="75716" data-time="0.77">
            <div class="metric"><span class="metric-label">final:</span> 75,716 bytes</div>
            <div class="metric reduction">-20.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.77 ms</div>
        </td><td data-size="58847" data-time="0.56">
            <div class="metric"><span class="metric-label">final:</span> 58,847 bytes</div>
            <div class="metric reduction">-19.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.56 ms</div>
        </td><td data-size="18706" data-time="0.37">
            <div class="metric"><span class="metric-label">final:</span> 18,706 bytes</div>
            <div class="metric reduction">-64.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.37 ms</div>
        </td><td data-size="16944" data-time="0.21">
            <div class="metric"><span class="metric-label">final:</span> 16,944 bytes</div>
            <div class="metric reduction">-41.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.21 ms</div>
        </td><td data-size="10860" data-time="0.14">
            <div class="metric"><span class="metric-label">final:</span> 10,860 bytes</div>
            <div class="metric reduction">-37.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.14 ms</div>
        </td><td data-size="5793" data-time="0.06">
            <div class="metric"><span class="metric-label">final:</span> 5,793 bytes</div>
            <div class="metric reduction">-42.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.06 ms</div>
        </td><td data-size="1853" data-time="0.04">
            <div class="metric"><span class="metric-label">final:</span> 1,853 bytes</div>
            <div class="metric reduction">-69.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.04 ms</div>
        </td><td data-size="774" data-time="0.01">
            <div class="metric"><span class="metric-label">final:</span> 774 bytes</div>
            <div class="metric reduction">-29.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.01 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css" target="_top" title="fastMode: the inexpensive minifications only">tbela99/css (fast) - 2.7.0</a></th><td class="total-col" data-size="2324372" data-time="53.73">
            <div class="metric"><span class="metric-label">final:</span> 2,324,372 bytes</div>
            <div class="metric reduction">-26.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 53.73 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.08, time ×0.41</div>
        </td><td data-size="1750957" data-time="36.8">
            <div class="metric"><span class="metric-label">final:</span> 1,750,957 bytes</div>
            <div class="metric reduction">-26.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 36.80 ms</div>
        </td><td data-size="161449" data-time="4.32">
            <div class="metric"><span class="metric-label">final:</span> 161,449 bytes</div>
            <div class="metric reduction">-21.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.32 ms</div>
        </td><td data-size="153542" data-time="4.7">
            <div class="metric"><span class="metric-label">final:</span> 153,542 bytes</div>
            <div class="metric reduction">-23.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.70 ms</div>
        </td><td data-size="76839" data-time="1.98">
            <div class="metric"><span class="metric-label">final:</span> 76,839 bytes</div>
            <div class="metric reduction">-27.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.98 ms</div>
        </td><td data-size="72803" data-time="2.21">
            <div class="metric"><span class="metric-label">final:</span> 72,803 bytes</div>
            <div class="metric reduction">-23.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.21 ms</div>
        </td><td data-size="55882" data-time="1.59">
            <div class="metric"><span class="metric-label">final:</span> 55,882 bytes</div>
            <div class="metric reduction">-23.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.59 ms</div>
        </td><td data-size="17730" data-time="0.72">
            <div class="metric"><span class="metric-label">final:</span> 17,730 bytes</div>
            <div class="metric reduction">-66.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.72 ms</div>
        </td><td data-size="16128" data-time="0.64">
            <div class="metric"><span class="metric-label">final:</span> 16,128 bytes</div>
            <div class="metric reduction">-44.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.64 ms</div>
        </td><td data-size="10801" data-time="0.42">
            <div class="metric"><span class="metric-label">final:</span> 10,801 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.42 ms</div>
        </td><td data-size="5772" data-time="0.19">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.19 ms</div>
        </td><td data-size="1707" data-time="0.11">
            <div class="metric"><span class="metric-label">final:</span> 1,707 bytes</div>
            <div class="metric reduction">-72.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.11 ms</div>
        </td><td data-size="762" data-time="0.05">
            <div class="metric"><span class="metric-label">final:</span> 762 bytes</div>
            <div class="metric reduction">-30.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.05 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/matthiasmullie/minify" target="_top">matthiasmullie/minify - 1.3.76</a></th><td class="total-col" data-size="2543054" data-time="124.98">
            <div class="metric"><span class="metric-label">final:</span> 2,543,054 bytes</div>
            <div class="metric reduction">-20.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 124.98 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.18, time ×0.96</div>
        </td><td data-size="1946105" data-time="88.34">
            <div class="metric"><span class="metric-label">final:</span> 1,946,105 bytes</div>
            <div class="metric reduction">-18.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 88.34 ms</div>
        </td><td data-size="164073" data-time="9.2">
            <div class="metric"><span class="metric-label">final:</span> 164,073 bytes</div>
            <div class="metric reduction">-20.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.20 ms</div>
        </td><td data-size="162245" data-time="8.83">
            <div class="metric"><span class="metric-label">final:</span> 162,245 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.83 ms</div>
        </td><td data-size="82094" data-time="7.34">
            <div class="metric"><span class="metric-label">final:</span> 82,094 bytes</div>
            <div class="metric reduction">-22.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.34 ms</div>
        </td><td data-size="75037" data-time="3.59">
            <div class="metric"><span class="metric-label">final:</span> 75,037 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.59 ms</div>
        </td><td data-size="59007" data-time="3.86">
            <div class="metric"><span class="metric-label">final:</span> 59,007 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.86 ms</div>
        </td><td data-size="18300" data-time="1.54">
            <div class="metric"><span class="metric-label">final:</span> 18,300 bytes</div>
            <div class="metric reduction">-65.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.54 ms</div>
        </td><td data-size="17011" data-time="1.18">
            <div class="metric"><span class="metric-label">final:</span> 17,011 bytes</div>
            <div class="metric reduction">-41.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.18 ms</div>
        </td><td data-size="10796" data-time="0.56">
            <div class="metric"><span class="metric-label">final:</span> 10,796 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.56 ms</div>
        </td><td data-size="5772" data-time="0.28">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.28 ms</div>
        </td><td data-size="1841" data-time="0.2">
            <div class="metric"><span class="metric-label">final:</span> 1,841 bytes</div>
            <div class="metric reduction">-70.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.20 ms</div>
        </td><td data-size="773" data-time="0.05">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.05 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css" target="_top">tbela99/css - 2.7.0</a></th><td class="total-col" data-size="2153473" data-time="130.79">
            <div class="metric"><span class="metric-label">final:</span> 2,153,473 bytes</div>
            <div class="metric reduction">-32.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 130.79 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.00, time ×1.00</div>
        </td><td data-size="1623885" data-time="82.9">
            <div class="metric"><span class="metric-label">final:</span> 1,623,885 bytes</div>
            <div class="metric reduction">-31.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 82.90 ms</div>
        </td><td data-size="150944" data-time="13.71">
            <div class="metric"><span class="metric-label">final:</span> 150,944 bytes</div>
            <div class="metric reduction">-26.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 13.71 ms</div>
        </td><td data-size="140377" data-time="14.21">
            <div class="metric"><span class="metric-label">final:</span> 140,377 bytes</div>
            <div class="metric reduction">-29.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 14.21 ms</div>
        </td><td data-size="69356" data-time="5.31">
            <div class="metric"><span class="metric-label">final:</span> 69,356 bytes</div>
            <div class="metric reduction">-34.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.31 ms</div>
        </td><td data-size="64267" data-time="5.52">
            <div class="metric"><span class="metric-label">final:</span> 64,267 bytes</div>
            <div class="metric reduction">-32.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.52 ms</div>
        </td><td data-size="55789" data-time="2.61">
            <div class="metric"><span class="metric-label">final:</span> 55,789 bytes</div>
            <div class="metric reduction">-23.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.61 ms</div>
        </td><td data-size="17344" data-time="1.89">
            <div class="metric"><span class="metric-label">final:</span> 17,344 bytes</div>
            <div class="metric reduction">-67.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.89 ms</div>
        </td><td data-size="13892" data-time="2.07">
            <div class="metric"><span class="metric-label">final:</span> 13,892 bytes</div>
            <div class="metric reduction">-51.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.07 ms</div>
        </td><td data-size="10679" data-time="1.71">
            <div class="metric"><span class="metric-label">final:</span> 10,679 bytes</div>
            <div class="metric reduction">-38.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.71 ms</div>
        </td><td data-size="4522" data-time="0.48">
            <div class="metric"><span class="metric-label">final:</span> 4,522 bytes</div>
            <div class="metric reduction">-54.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.48 ms</div>
        </td><td data-size="1671" data-time="0.27">
            <div class="metric"><span class="metric-label">final:</span> 1,671 bytes</div>
            <div class="metric reduction">-72.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.27 ms</div>
        </td><td data-size="747" data-time="0.11">
            <div class="metric"><span class="metric-label">final:</span> 747 bytes</div>
            <div class="metric reduction">-31.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.11 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css-wasm" target="_top" title="the API of the extension, run by the WebAssembly module in wasmtime, through FFI">tbela/css-wasm - 2.7.0</a></th><td class="total-col" data-size="2153473" data-time="183.17">
            <div class="metric"><span class="metric-label">final:</span> 2,153,473 bytes</div>
            <div class="metric reduction">-32.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 183.17 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.00, time ×1.40</div>
        </td><td data-size="1623885" data-time="116.99">
            <div class="metric"><span class="metric-label">final:</span> 1,623,885 bytes</div>
            <div class="metric reduction">-31.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 116.99 ms</div>
        </td><td data-size="150944" data-time="18.84">
            <div class="metric"><span class="metric-label">final:</span> 150,944 bytes</div>
            <div class="metric reduction">-26.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 18.84 ms</div>
        </td><td data-size="140377" data-time="19.31">
            <div class="metric"><span class="metric-label">final:</span> 140,377 bytes</div>
            <div class="metric reduction">-29.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 19.31 ms</div>
        </td><td data-size="69356" data-time="7.09">
            <div class="metric"><span class="metric-label">final:</span> 69,356 bytes</div>
            <div class="metric reduction">-34.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.09 ms</div>
        </td><td data-size="64267" data-time="7.9">
            <div class="metric"><span class="metric-label">final:</span> 64,267 bytes</div>
            <div class="metric reduction">-32.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.90 ms</div>
        </td><td data-size="55789" data-time="3.7">
            <div class="metric"><span class="metric-label">final:</span> 55,789 bytes</div>
            <div class="metric reduction">-23.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.70 ms</div>
        </td><td data-size="17344" data-time="2.72">
            <div class="metric"><span class="metric-label">final:</span> 17,344 bytes</div>
            <div class="metric reduction">-67.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.72 ms</div>
        </td><td data-size="13892" data-time="2.9">
            <div class="metric"><span class="metric-label">final:</span> 13,892 bytes</div>
            <div class="metric reduction">-51.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.90 ms</div>
        </td><td data-size="10679" data-time="2.48">
            <div class="metric"><span class="metric-label">final:</span> 10,679 bytes</div>
            <div class="metric reduction">-38.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.48 ms</div>
        </td><td data-size="4522" data-time="0.68">
            <div class="metric"><span class="metric-label">final:</span> 4,522 bytes</div>
            <div class="metric reduction">-54.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.68 ms</div>
        </td><td data-size="1671" data-time="0.4">
            <div class="metric"><span class="metric-label">final:</span> 1,671 bytes</div>
            <div class="metric reduction">-72.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.40 ms</div>
        </td><td data-size="747" data-time="0.16">
            <div class="metric"><span class="metric-label">final:</span> 747 bytes</div>
            <div class="metric reduction">-31.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.16 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port" target="_top" title="the PHP port of the YUI CSS compressor">tubalmartin/cssmin - 4.1.1</a></th><td class="total-col" data-size="2526249" data-time="357.59">
            <div class="metric"><span class="metric-label">final:</span> 2,526,249 bytes</div>
            <div class="metric reduction">-20.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 357.59 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.17, time ×2.73</div>
        </td><td data-size="1927942" data-time="277.6">
            <div class="metric"><span class="metric-label">final:</span> 1,927,942 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 277.60 ms</div>
        </td><td data-size="164927" data-time="18.94">
            <div class="metric"><span class="metric-label">final:</span> 164,927 bytes</div>
            <div class="metric reduction">-19.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 18.94 ms</div>
        </td><td data-size="162893" data-time="16.38">
            <div class="metric"><span class="metric-label">final:</span> 162,893 bytes</div>
            <div class="metric reduction">-18.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 16.38 ms</div>
        </td><td data-size="82124" data-time="16.68">
            <div class="metric"><span class="metric-label">final:</span> 82,124 bytes</div>
            <div class="metric reduction">-22.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 16.68 ms</div>
        </td><td data-size="74962" data-time="7.5">
            <div class="metric"><span class="metric-label">final:</span> 74,962 bytes</div>
            <div class="metric reduction">-21.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.50 ms</div>
        </td><td data-size="59031" data-time="9.85">
            <div class="metric"><span class="metric-label">final:</span> 59,031 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.85 ms</div>
        </td><td data-size="18411" data-time="5.06">
            <div class="metric"><span class="metric-label">final:</span> 18,411 bytes</div>
            <div class="metric reduction">-65.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.06 ms</div>
        </td><td data-size="16809" data-time="2.41">
            <div class="metric"><span class="metric-label">final:</span> 16,809 bytes</div>
            <div class="metric reduction">-41.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.41 ms</div>
        </td><td data-size="10789" data-time="1.89">
            <div class="metric"><span class="metric-label">final:</span> 10,789 bytes</div>
            <div class="metric reduction">-38.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.89 ms</div>
        </td><td data-size="5772" data-time="0.87">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.87 ms</div>
        </td><td data-size="1816" data-time="0.36">
            <div class="metric"><span class="metric-label">final:</span> 1,816 bytes</div>
            <div class="metric reduction">-70.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.36 ms</div>
        </td><td data-size="773" data-time="0.06">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.06 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/Cerdic/CSSTidy" target="_top" title="CSSTidy, with the highest compression template">cerdic/css-tidy - 3.1.1</a></th><td class="total-col" data-size="2499217" data-time="998.78">
            <div class="metric"><span class="metric-label">final:</span> 2,499,217 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 998.78 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.16, time ×7.64</div>
        </td><td data-size="1907110" data-time="746.75">
            <div class="metric"><span class="metric-label">final:</span> 1,907,110 bytes</div>
            <div class="metric reduction">-19.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 746.75 ms</div>
        </td><td data-size="163577" data-time="67.02">
            <div class="metric"><span class="metric-label">final:</span> 163,577 bytes</div>
            <div class="metric reduction">-20.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 67.02 ms</div>
        </td><td data-size="162142" data-time="66.47">
            <div class="metric"><span class="metric-label">final:</span> 162,142 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 66.47 ms</div>
        </td><td data-size="77131" data-time="42.74">
            <div class="metric"><span class="metric-label">final:</span> 77,131 bytes</div>
            <div class="metric reduction">-27.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 42.74 ms</div>
        </td><td data-size="75823" data-time="24.32">
            <div class="metric"><span class="metric-label">final:</span> 75,823 bytes</div>
            <div class="metric reduction">-20.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 24.32 ms</div>
        </td><td data-size="58985" data-time="25.35">
            <div class="metric"><span class="metric-label">final:</span> 58,985 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 25.35 ms</div>
        </td><td data-size="18323" data-time="9.8">
            <div class="metric"><span class="metric-label">final:</span> 18,323 bytes</div>
            <div class="metric reduction">-65.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.80 ms</div>
        </td><td data-size="16951" data-time="6.86">
            <div class="metric"><span class="metric-label">final:</span> 16,951 bytes</div>
            <div class="metric reduction">-41.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.86 ms</div>
        </td><td data-size="10786" data-time="5.73">
            <div class="metric"><span class="metric-label">final:</span> 10,786 bytes</div>
            <div class="metric reduction">-38.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.73 ms</div>
        </td><td data-size="5772" data-time="2.38">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.38 ms</div>
        </td><td data-size="1844" data-time="1.06">
            <div class="metric"><span class="metric-label">final:</span> 1,844 bytes</div>
            <div class="metric reduction">-70.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.06 ms</div>
        </td><td data-size="773" data-time="0.29">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.29 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/wikimedia/less.php" target="_top" title="the Less compiler, compressed output">wikimedia/less.php - 5.5.2</a></th><td class="total-col" data-size="2562943" data-time="2083.04">
            <div class="metric"><span class="metric-label">final:</span> 2,562,943 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2083.04 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.19, time ×15.93</div>
        </td><td data-size="1960850" data-time="1726.98">
            <div class="metric"><span class="metric-label">final:</span> 1,960,850 bytes</div>
            <div class="metric reduction">-17.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1726.98 ms</div>
        </td><td data-size="165289" data-time="84.56">
            <div class="metric"><span class="metric-label">final:</span> 165,289 bytes</div>
            <div class="metric reduction">-19.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 84.56 ms</div>
        </td><td data-size="163397" data-time="77.72">
            <div class="metric"><span class="metric-label">final:</span> 163,397 bytes</div>
            <div class="metric reduction">-18.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 77.72 ms</div>
        </td><td data-size="82248" data-time="76.94">
            <div class="metric"><span class="metric-label">final:</span> 82,248 bytes</div>
            <div class="metric reduction">-22.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 76.94 ms</div>
        </td><td data-size="77354" data-time="49.82">
            <div class="metric"><span class="metric-label">final:</span> 77,354 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 49.82 ms</div>
        </td><td data-size="59040" data-time="41.18">
            <div class="metric"><span class="metric-label">final:</span> 59,040 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 41.18 ms</div>
        </td><td data-size="18444" data-time="8.74">
            <div class="metric"><span class="metric-label">final:</span> 18,444 bytes</div>
            <div class="metric reduction">-65.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.74 ms</div>
        </td><td data-size="17113" data-time="6.9">
            <div class="metric"><span class="metric-label">final:</span> 17,113 bytes</div>
            <div class="metric reduction">-40.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.90 ms</div>
        </td><td data-size="10814" data-time="6.26">
            <div class="metric"><span class="metric-label">final:</span> 10,814 bytes</div>
            <div class="metric reduction">-37.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.26 ms</div>
        </td><td data-size="5772" data-time="2.39">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.39 ms</div>
        </td><td data-size="1849" data-time="0.9">
            <div class="metric"><span class="metric-label">final:</span> 1,849 bytes</div>
            <div class="metric reduction">-69.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.90 ms</div>
        </td><td data-size="773" data-time="0.63">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.63 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/MyIntervals/PHP-CSS-Parser" target="_top">sabberworm/php-css-parser - 9.5.0</a></th><td class="total-col" data-size="2516244" data-time="2574.95">
            <div class="metric"><span class="metric-label">final:</span> 2,516,244 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2574.95 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.17, time ×19.69</div>
        </td><td data-size="1928628" data-time="1944.99">
            <div class="metric"><span class="metric-label">final:</span> 1,928,628 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1944.99 ms</div>
        </td><td data-size="164944" data-time="161.09">
            <div class="metric"><span class="metric-label">final:</span> 164,944 bytes</div>
            <div class="metric reduction">-19.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 161.09 ms</div>
        </td><td data-size="163028" data-time="155.77">
            <div class="metric"><span class="metric-label">final:</span> 163,028 bytes</div>
            <div class="metric reduction">-18.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 155.77 ms</div>
        </td><td data-size="76931" data-time="91.96">
            <div class="metric"><span class="metric-label">final:</span> 76,931 bytes</div>
            <div class="metric reduction">-27.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 91.96 ms</div>
        </td><td data-size="72528" data-time="93.02">
            <div class="metric"><span class="metric-label">final:</span> 72,528 bytes</div>
            <div class="metric reduction">-24.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 93.02 ms</div>
        </td><td data-size="55949" data-time="57.84">
            <div class="metric"><span class="metric-label">final:</span> 55,949 bytes</div>
            <div class="metric reduction">-23.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 57.84 ms</div>
        </td><td data-size="18401" data-time="28.62">
            <div class="metric"><span class="metric-label">final:</span> 18,401 bytes</div>
            <div class="metric reduction">-65.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 28.62 ms</div>
        </td><td data-size="16710" data-time="17.92">
            <div class="metric"><span class="metric-label">final:</span> 16,710 bytes</div>
            <div class="metric reduction">-42.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 17.92 ms</div>
        </td><td data-size="10811" data-time="13.6">
            <div class="metric"><span class="metric-label">final:</span> 10,811 bytes</div>
            <div class="metric reduction">-37.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 13.60 ms</div>
        </td><td data-size="5772" data-time="6.03">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.03 ms</div>
        </td><td data-size="1769" data-time="3.07">
            <div class="metric"><span class="metric-label">final:</span> 1,769 bytes</div>
            <div class="metric reduction">-71.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.07 ms</div>
        </td><td data-size="773" data-time="1.05">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.05 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/scssphp/scssphp" target="_top" title="the Sass compiler, plain CSS syntax, compressed output">scssphp/scssphp - 2.1.0</a></th><td class="total-col" data-size="2581674" data-time="6220.1">
            <div class="metric"><span class="metric-label">final:</span> 2,581,674 bytes</div>
            <div class="metric reduction">-18.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6220.10 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.7.0:</span> size ×1.20, time ×47.56</div>
        </td><td data-size="1984104" data-time="5332.46">
            <div class="metric"><span class="metric-label">final:</span> 1,984,104 bytes</div>
            <div class="metric reduction">-16.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5332.46 ms</div>
        </td><td data-size="165905" data-time="240.54">
            <div class="metric"><span class="metric-label">final:</span> 165,905 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 240.54 ms</div>
        </td><td data-size="163618" data-time="242.19">
            <div class="metric"><span class="metric-label">final:</span> 163,618 bytes</div>
            <div class="metric reduction">-18.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 242.19 ms</div>
        </td><td data-size="79771" data-time="158.95">
            <div class="metric"><span class="metric-label">final:</span> 79,771 bytes</div>
            <div class="metric reduction">-25.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 158.95 ms</div>
        </td><td data-size="77683" data-time="73.15">
            <div class="metric"><span class="metric-label">final:</span> 77,683 bytes</div>
            <div class="metric reduction">-18.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 73.15 ms</div>
        </td><td data-size="56147" data-time="89.55">
            <div class="metric"><span class="metric-label">final:</span> 56,147 bytes</div>
            <div class="metric reduction">-23.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 89.55 ms</div>
        </td><td data-size="18408" data-time="30.81">
            <div class="metric"><span class="metric-label">final:</span> 18,408 bytes</div>
            <div class="metric reduction">-65.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 30.81 ms</div>
        </td><td data-size="16866" data-time="22.23">
            <div class="metric"><span class="metric-label">final:</span> 16,866 bytes</div>
            <div class="metric reduction">-41.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 22.23 ms</div>
        </td><td data-size="10810" data-time="16.62">
            <div class="metric"><span class="metric-label">final:</span> 10,810 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 16.62 ms</div>
        </td><td data-size="5772" data-time="8.84">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.84 ms</div>
        </td><td data-size="1817" data-time="3.13">
            <div class="metric"><span class="metric-label">final:</span> 1,817 bytes</div>
            <div class="metric reduction">-70.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.13 ms</div>
        </td><td data-size="773" data-time="1.64">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.64 ms</div>
        </td></tr>
  </tbody>
</table>
</div>
<script>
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
</script>
</div>
<!-- benchmark:files:end -->

## Large files

`npm run large` in the [benchmark/](https://github.com/tbela99/css/tree/master/benchmark) directory measures
`transform()` on two large stylesheets: `larger.css.txt` (23.5 MB, already minified) and `full.css.txt` (3.2 MB), with
the two builds, the extension and [tbela/css-wasm](./wasm.md), with the default settings and in fast mode, and with the
other libraries that minify tailwind in less than a second. The times are medians, the ratios compare with the
extension:

<!-- benchmark:large:start -->
| File | css_parser 2.7.0 | tbela/css-wasm 2.7.0 |
|------|-----:|-----:|
| larger.css.txt | 1,485 ms | 1,828 ms (×1.23) |
| larger.css.txt, `fastMode` | 511 ms | 773 ms (×1.51) |
| full.css.txt | 119 ms | 168 ms (×1.41) |
| full.css.txt, `fastMode` | 57 ms | 86 ms (×1.50) |

The output of the builds is identical:

| File | Size | Default settings | `fastMode` |
|------|-----:|-----------------:|-----------:|
| larger.css.txt | 23,550,944 bytes | 8,925,107 bytes (-62.1%) | 23,358,905 bytes (-0.8%) |
| full.css.txt | 3,249,629 bytes | 2,793,253 bytes (-14.0%) | 2,873,578 bytes (-11.6%) |

The other libraries, with their default settings: the size of the output, its reduction, the median time and its ratio to the extension:

| Library | larger.css.txt | full.css.txt |
|---------|-----:|-----:|
| cerdic/css-tidy - 3.1.1 | 23,490,480 (-0.3%)<br>6,693 ms (×4.51) | 2,895,512 (-10.9%)<br>990 ms (×8.34) |
| matthiasmullie/minify - 1.3.76 | 23,550,529 (-0.0%)<br>3,006 ms (×2.02) | 2,948,748 (-9.3%)<br>108 ms (×0.91) |
| tubalmartin/cssmin - 4.1.1 | n/a | 2,936,118 (-9.6%)<br>242 ms (×2.03) |
| wikimedia/minify - 2.13.0 | 23,546,981 (-0.0%)<br>63 ms (×0.04) | 2,950,615 (-9.2%)<br>16 ms (×0.14) |

PHP 8.6.0, Darwin arm64, 2026-12-27T19:56:18Z. The median time of at least 5 runs and 1000 ms, after 3 warm up runs, each library in its own process (`npm run large`).
<!-- benchmark:large:end -->

`fastMode` is 2 to 3 times faster. `larger.css.txt` is already minified: its reduction comes from the minification of
the AST (the merged and the duplicate rules), which `fastMode` and the minifiers that rewrite the text do not do. A
library that fails on a file is n/a: tubalmartin/cssmin returns an empty result on `larger.css.txt`.

For large files:

- prefer the extension, then [tbela/css-wasm](./wasm.md)
- the AST is stored outside of the PHP heap and is not limited by `memory_limit`: `unset($result)` once the code is
  written releases it at once, see [Arena memory](./arena.md)
- the results of every library are in the Large files tab of the [report](./benchmark.html#large)

## Method

- The input: the stylesheets of the benchmark of [@tbela99/css-parser](https://github.com/tbela99/css-parser)
  (Bootstrap, Tailwind, Font Awesome, Foundation, normalize.css...).
- The size is computed once per file and library: it does not depend on the run.
- The time: every (file x library) benchmark runs once to warm up (autoloading, caches), then for at least 300 ms and 5
  iterations. The table shows the mean.
- A library that fails on a file is shown as `n/a` for that file, and its total size as `n/a`.

To run the benchmark, with the extension built in the repository (`npm run build`):

```shell
npm run benchmark   # the sizes, the timings, then the report
npm run report      # the report only, from the results of the last run
```

The report updates this page, the benchmark section of the README and `benchmark/results/` (the HTML and markdown
reports).

## The API

The visitors, the walkers and the readers of the nodes are called for every node: the cost of a call between PHP and the
parser matters. The median times with bootstrap-5.css (205,484 bytes), compared with the previous version and with the
[WebAssembly package](./wasm.md), PHP 8.6.0, macOS arm64:

| Operation | Nodes | css_parser 2.6.0 | css_parser 2.5.0 | Ratio | tbela/css-wasm | Ratio |
|-----------|------:|------:|------:|------:|------:|------:|
| transform() |  | 14.49 ms | 13.67 ms | ×0.94 | 19.35 ms | ×1.33 |
| transform(), a visitor of the declarations | 4,356 | 15.44 ms | 15.94 ms | ×1.03 | 23.52 ms | ×1.52 |
| transform(), a visitor of the values | 10,800 | 17.32 ms | n/a | n/a | 29.76 ms | ×1.72 |
| walk() | 6,837 | 0.38 ms | 0.66 ms | ×1.73 | 1.96 ms | ×5.15 |
| walk(), with a filter | 6,837 | 1.37 ms | 2.77 ms | ×2.02 | 2.08 ms | ×1.52 |
| walkValues() of every declaration | 8,623 | 1.46 ms | 2.26 ms | ×1.55 | 11.81 ms | ×8.11 |
| getName() of every declaration | 4,282 | 1.18 ms | 1.18 ms | ×0.99 | 7.18 ms | ×6.06 |
| the dataTypes column of every node | 6,837 | 0.27 ms | 0.27 ms | ×1.01 | 0.43 ms | ×1.60 |
| toPlainObject() of every declaration | 4,282 | 7.95 ms | 7.90 ms | ×0.99 | 15.87 ms | ×2.00 |

The ratios divide the time of a column by the one of the extension. The visitors of the values (`Value`) are new in 2.6.0.
Run it with `npm run benchmark:api`.
