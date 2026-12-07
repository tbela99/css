---
title: Performance
---

# Performance

The minification of real-world stylesheets with the extension and with the other CSS parsers and minifiers written
in PHP. The benchmark lives in the [benchmark/](https://github.com/tbela99/css/tree/master/benchmark) directory of the
repository, and its interactive report is [here](./benchmark.html).

## The libraries

| Library | Kind | Settings |
|---------|------|----------|
| [tbela99/css](https://github.com/tbela99/css) | parser (native extension, Rust) | `transform($css)`: the default minification |
| [tbela99/css (fast)](https://github.com/tbela99/css) | parser (native extension, Rust) | `transform($css, ['fastMode' => true])`: the inexpensive minifications only |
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

## Results

The total of the files, from the fastest to the slowest. The ratios compare every library with the extension (its
default settings): the size ratio is its total output size divided by the one of the extension, the time ratio its
total time divided by the one of the extension (×2.00: twice as large, twice as slow). A click on a column header
sorts the table by the column, a second click reverses the order. The libraries with the same size are sorted by time,
the ones with the same time by size, the fastest and the smallest first in both orders.

<!-- benchmark:start -->
| Library | Total size | Reduction | Size ratio | Total time | Time ratio |
|---------|-----------:|----------:|-----------:|-----------:|-----------:|
| [wikimedia/minify - 2.12.0](https://github.com/wikimedia/minify) | 2,688,605 bytes | -20.1% | ×1.18 | 57.12 ms | ×0.20 |
| [tbela99/css (fast) - 2.4.0](https://github.com/tbela99/css) | 2,616,419 bytes | -22.2% | ×1.15 | 116.33 ms | ×0.40 |
| [tbela99/css - 2.4.0](https://github.com/tbela99/css) | 2,276,663 bytes | -32.3% | ×1.00 | 288.71 ms | ×1.00 |
| [matthiasmullie/minify - 1.3.76](https://github.com/matthiasmullie/minify) | 2,690,691 bytes | -20.0% | ×1.18 | 329.90 ms | ×1.14 |
| [tubalmartin/cssmin - 4.1.1](https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port) | 2,673,982 bytes | -20.5% | ×1.17 | 1071.28 ms | ×3.71 |
| [cerdic/css-tidy - 2.2.1](https://github.com/Cerdic/CSSTidy) | 2,648,298 bytes | -21.3% | ×1.16 | 1944.98 ms | ×6.74 |
| [wikimedia/less.php - 5.5.2](https://github.com/wikimedia/less.php) | 2,711,220 bytes | -19.4% | ×1.19 | 3925.01 ms | ×13.60 |
| [sabberworm/php-css-parser - 9.5.0](https://github.com/MyIntervals/PHP-CSS-Parser) | 2,664,390 bytes | -20.8% | ×1.17 | 5440.50 ms | ×18.84 |
| [scssphp/scssphp - 2.1.0](https://github.com/scssphp/scssphp) | 2,730,000 bytes | -18.8% | ×1.20 | 14035.99 ms | ×48.62 |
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
    <tr><th class="minifier-cell"><button type="button" class="sorter" data-key="name" aria-label="Sort by library">Minifier</button></th><th class="total-col">Total<br><span class="orig-size">original: 3,363,366 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>tailwind.css<br><span class="orig-size">original: 2,380,419 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>bootstrap-5.css<br><span class="orig-size">original: 205,484 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>bootstrap-4.css<br><span class="orig-size">original: 200,078 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>foundation.css<br><span class="orig-size">original: 168,020 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>font-awesome.css<br><span class="orig-size">original: 106,394 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>animate.css<br><span class="orig-size">original: 95,374 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>font-awesome-all.css<br><span class="orig-size">original: 73,117 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>inuit.css<br><span class="orig-size">original: 53,133 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>pure.css<br><span class="orig-size">original: 28,843 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>fotorama.css<br><span class="orig-size">original: 17,863 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>blueprint.css<br><span class="orig-size">original: 17,422 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>960.css<br><span class="orig-size">original: 9,989 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>normalize.css<br><span class="orig-size">original: 6,138 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th>
<th>reset.css<br><span class="orig-size">original: 1,092 bytes</span><br><span class="sorters"><button type="button" class="sorter" data-key="size" aria-label="Sort by size">size</button><button type="button" class="sorter" data-key="time" aria-label="Sort by time">time</button></span></th></tr>
  </thead>
  <tbody>
    <tr><th class="minifier-cell" scope="row"><a href="https://github.com/wikimedia/minify" target="_top" title="CSSMin, the minifier of MediaWiki">wikimedia/minify - 2.12.0</a></th><td class="total-col" data-size="2688605" data-time="57.12">
            <div class="metric"><span class="metric-label">final:</span> 2,688,605 bytes</div>
            <div class="metric reduction">-20.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 57.12 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.18, time ×0.20</div>
        </td><td data-size="1935801" data-time="41.11">
            <div class="metric"><span class="metric-label">final:</span> 1,935,801 bytes</div>
            <div class="metric reduction">-18.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 41.11 ms</div>
        </td><td data-size="166605" data-time="3.13">
            <div class="metric"><span class="metric-label">final:</span> 166,605 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.13 ms</div>
        </td><td data-size="164760" data-time="3.71">
            <div class="metric"><span class="metric-label">final:</span> 164,760 bytes</div>
            <div class="metric reduction">-17.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.71 ms</div>
        </td><td data-size="134745" data-time="2.4">
            <div class="metric"><span class="metric-label">final:</span> 134,745 bytes</div>
            <div class="metric reduction">-19.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.40 ms</div>
        </td><td data-size="81953" data-time="1.95">
            <div class="metric"><span class="metric-label">final:</span> 81,953 bytes</div>
            <div class="metric reduction">-23.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.95 ms</div>
        </td><td data-size="75716" data-time="1.7">
            <div class="metric"><span class="metric-label">final:</span> 75,716 bytes</div>
            <div class="metric reduction">-20.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.70 ms</div>
        </td><td data-size="58847" data-time="1.19">
            <div class="metric"><span class="metric-label">final:</span> 58,847 bytes</div>
            <div class="metric reduction">-19.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.19 ms</div>
        </td><td data-size="18706" data-time="0.62">
            <div class="metric"><span class="metric-label">final:</span> 18,706 bytes</div>
            <div class="metric reduction">-64.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.62 ms</div>
        </td><td data-size="16944" data-time="0.38">
            <div class="metric"><span class="metric-label">final:</span> 16,944 bytes</div>
            <div class="metric reduction">-41.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.38 ms</div>
        </td><td data-size="15248" data-time="0.24">
            <div class="metric"><span class="metric-label">final:</span> 15,248 bytes</div>
            <div class="metric reduction">-14.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.24 ms</div>
        </td><td data-size="10860" data-time="0.45">
            <div class="metric"><span class="metric-label">final:</span> 10,860 bytes</div>
            <div class="metric reduction">-37.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.45 ms</div>
        </td><td data-size="5793" data-time="0.15">
            <div class="metric"><span class="metric-label">final:</span> 5,793 bytes</div>
            <div class="metric reduction">-42.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.15 ms</div>
        </td><td data-size="1853" data-time="0.07">
            <div class="metric"><span class="metric-label">final:</span> 1,853 bytes</div>
            <div class="metric reduction">-69.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.07 ms</div>
        </td><td data-size="774" data-time="0.02">
            <div class="metric"><span class="metric-label">final:</span> 774 bytes</div>
            <div class="metric reduction">-29.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.02 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css" target="_top" title="fastMode: the inexpensive minifications only">tbela99/css (fast) - 2.4.0</a></th><td class="total-col" data-size="2616419" data-time="116.33">
            <div class="metric"><span class="metric-label">final:</span> 2,616,419 bytes</div>
            <div class="metric reduction">-22.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 116.33 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.15, time ×0.40</div>
        </td><td data-size="1888365" data-time="64.91">
            <div class="metric"><span class="metric-label">final:</span> 1,888,365 bytes</div>
            <div class="metric reduction">-20.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 64.91 ms</div>
        </td><td data-size="161669" data-time="10.88">
            <div class="metric"><span class="metric-label">final:</span> 161,669 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 10.88 ms</div>
        </td><td data-size="160133" data-time="13.65">
            <div class="metric"><span class="metric-label">final:</span> 160,133 bytes</div>
            <div class="metric reduction">-20.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 13.65 ms</div>
        </td><td data-size="131079" data-time="7.58">
            <div class="metric"><span class="metric-label">final:</span> 131,079 bytes</div>
            <div class="metric reduction">-22.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.58 ms</div>
        </td><td data-size="76847" data-time="4.22">
            <div class="metric"><span class="metric-label">final:</span> 76,847 bytes</div>
            <div class="metric reduction">-27.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.22 ms</div>
        </td><td data-size="74075" data-time="5.77">
            <div class="metric"><span class="metric-label">final:</span> 74,075 bytes</div>
            <div class="metric reduction">-22.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.77 ms</div>
        </td><td data-size="55882" data-time="4.29">
            <div class="metric"><span class="metric-label">final:</span> 55,882 bytes</div>
            <div class="metric reduction">-23.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.29 ms</div>
        </td><td data-size="18150" data-time="1.21">
            <div class="metric"><span class="metric-label">final:</span> 18,150 bytes</div>
            <div class="metric reduction">-65.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.21 ms</div>
        </td><td data-size="16364" data-time="1.27">
            <div class="metric"><span class="metric-label">final:</span> 16,364 bytes</div>
            <div class="metric reduction">-43.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.27 ms</div>
        </td><td data-size="14772" data-time="0.82">
            <div class="metric"><span class="metric-label">final:</span> 14,772 bytes</div>
            <div class="metric reduction">-17.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.82 ms</div>
        </td><td data-size="10805" data-time="1.08">
            <div class="metric"><span class="metric-label">final:</span> 10,805 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.08 ms</div>
        </td><td data-size="5772" data-time="0.41">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.41 ms</div>
        </td><td data-size="1733" data-time="0.17">
            <div class="metric"><span class="metric-label">final:</span> 1,733 bytes</div>
            <div class="metric reduction">-71.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.17 ms</div>
        </td><td data-size="773" data-time="0.08">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.08 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css" target="_top">tbela99/css - 2.4.0</a></th><td class="total-col" data-size="2276663" data-time="288.71">
            <div class="metric"><span class="metric-label">final:</span> 2,276,663 bytes</div>
            <div class="metric reduction">-32.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 288.71 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.00, time ×1.00</div>
        </td><td data-size="1624129" data-time="146.55">
            <div class="metric"><span class="metric-label">final:</span> 1,624,129 bytes</div>
            <div class="metric reduction">-31.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 146.55 ms</div>
        </td><td data-size="150743" data-time="25.03">
            <div class="metric"><span class="metric-label">final:</span> 150,743 bytes</div>
            <div class="metric reduction">-26.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 25.03 ms</div>
        </td><td data-size="144351" data-time="47.28">
            <div class="metric"><span class="metric-label">final:</span> 144,351 bytes</div>
            <div class="metric reduction">-27.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 47.28 ms</div>
        </td><td data-size="106781" data-time="25.49">
            <div class="metric"><span class="metric-label">final:</span> 106,781 bytes</div>
            <div class="metric reduction">-36.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 25.49 ms</div>
        </td><td data-size="69364" data-time="11.33">
            <div class="metric"><span class="metric-label">final:</span> 69,364 bytes</div>
            <div class="metric reduction">-34.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 11.33 ms</div>
        </td><td data-size="64267" data-time="15.42">
            <div class="metric"><span class="metric-label">final:</span> 64,267 bytes</div>
            <div class="metric reduction">-32.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 15.42 ms</div>
        </td><td data-size="55789" data-time="4.38">
            <div class="metric"><span class="metric-label">final:</span> 55,789 bytes</div>
            <div class="metric reduction">-23.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.38 ms</div>
        </td><td data-size="17349" data-time="2.82">
            <div class="metric"><span class="metric-label">final:</span> 17,349 bytes</div>
            <div class="metric reduction">-67.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.82 ms</div>
        </td><td data-size="13835" data-time="3.34">
            <div class="metric"><span class="metric-label">final:</span> 13,835 bytes</div>
            <div class="metric reduction">-52.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.34 ms</div>
        </td><td data-size="12479" data-time="2.59">
            <div class="metric"><span class="metric-label">final:</span> 12,479 bytes</div>
            <div class="metric reduction">-30.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.59 ms</div>
        </td><td data-size="10670" data-time="2.51">
            <div class="metric"><span class="metric-label">final:</span> 10,670 bytes</div>
            <div class="metric reduction">-38.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.51 ms</div>
        </td><td data-size="4522" data-time="1.42">
            <div class="metric"><span class="metric-label">final:</span> 4,522 bytes</div>
            <div class="metric reduction">-54.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.42 ms</div>
        </td><td data-size="1637" data-time="0.37">
            <div class="metric"><span class="metric-label">final:</span> 1,637 bytes</div>
            <div class="metric reduction">-73.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.37 ms</div>
        </td><td data-size="747" data-time="0.18">
            <div class="metric"><span class="metric-label">final:</span> 747 bytes</div>
            <div class="metric reduction">-31.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.18 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/matthiasmullie/minify" target="_top">matthiasmullie/minify - 1.3.76</a></th><td class="total-col" data-size="2690691" data-time="329.9">
            <div class="metric"><span class="metric-label">final:</span> 2,690,691 bytes</div>
            <div class="metric reduction">-20.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 329.90 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.18, time ×1.14</div>
        </td><td data-size="1946105" data-time="242.38">
            <div class="metric"><span class="metric-label">final:</span> 1,946,105 bytes</div>
            <div class="metric reduction">-18.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 242.38 ms</div>
        </td><td data-size="164073" data-time="16.34">
            <div class="metric"><span class="metric-label">final:</span> 164,073 bytes</div>
            <div class="metric reduction">-20.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 16.34 ms</div>
        </td><td data-size="162245" data-time="18.12">
            <div class="metric"><span class="metric-label">final:</span> 162,245 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 18.12 ms</div>
        </td><td data-size="132496" data-time="11.26">
            <div class="metric"><span class="metric-label">final:</span> 132,496 bytes</div>
            <div class="metric reduction">-21.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 11.26 ms</div>
        </td><td data-size="82094" data-time="15.96">
            <div class="metric"><span class="metric-label">final:</span> 82,094 bytes</div>
            <div class="metric reduction">-22.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 15.96 ms</div>
        </td><td data-size="75037" data-time="9">
            <div class="metric"><span class="metric-label">final:</span> 75,037 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.00 ms</div>
        </td><td data-size="59007" data-time="7.75">
            <div class="metric"><span class="metric-label">final:</span> 59,007 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.75 ms</div>
        </td><td data-size="18300" data-time="2.74">
            <div class="metric"><span class="metric-label">final:</span> 18,300 bytes</div>
            <div class="metric reduction">-65.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.74 ms</div>
        </td><td data-size="17011" data-time="2.12">
            <div class="metric"><span class="metric-label">final:</span> 17,011 bytes</div>
            <div class="metric reduction">-41.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.12 ms</div>
        </td><td data-size="15141" data-time="1.39">
            <div class="metric"><span class="metric-label">final:</span> 15,141 bytes</div>
            <div class="metric reduction">-15.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.39 ms</div>
        </td><td data-size="10796" data-time="1.56">
            <div class="metric"><span class="metric-label">final:</span> 10,796 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.56 ms</div>
        </td><td data-size="5772" data-time="0.78">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.78 ms</div>
        </td><td data-size="1841" data-time="0.4">
            <div class="metric"><span class="metric-label">final:</span> 1,841 bytes</div>
            <div class="metric reduction">-70.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.40 ms</div>
        </td><td data-size="773" data-time="0.1">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.10 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port" target="_top" title="the PHP port of the YUI CSS compressor">tubalmartin/cssmin - 4.1.1</a></th><td class="total-col" data-size="2673982" data-time="1071.28">
            <div class="metric"><span class="metric-label">final:</span> 2,673,982 bytes</div>
            <div class="metric reduction">-20.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1071.28 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.17, time ×3.71</div>
        </td><td data-size="1927942" data-time="872.84">
            <div class="metric"><span class="metric-label">final:</span> 1,927,942 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 872.84 ms</div>
        </td><td data-size="164927" data-time="33.95">
            <div class="metric"><span class="metric-label">final:</span> 164,927 bytes</div>
            <div class="metric reduction">-19.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 33.95 ms</div>
        </td><td data-size="162893" data-time="35.04">
            <div class="metric"><span class="metric-label">final:</span> 162,893 bytes</div>
            <div class="metric reduction">-18.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 35.04 ms</div>
        </td><td data-size="132551" data-time="20.52">
            <div class="metric"><span class="metric-label">final:</span> 132,551 bytes</div>
            <div class="metric reduction">-21.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 20.52 ms</div>
        </td><td data-size="82124" data-time="37.13">
            <div class="metric"><span class="metric-label">final:</span> 82,124 bytes</div>
            <div class="metric reduction">-22.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 37.13 ms</div>
        </td><td data-size="74962" data-time="19.52">
            <div class="metric"><span class="metric-label">final:</span> 74,962 bytes</div>
            <div class="metric reduction">-21.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 19.52 ms</div>
        </td><td data-size="59031" data-time="28.11">
            <div class="metric"><span class="metric-label">final:</span> 59,031 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 28.11 ms</div>
        </td><td data-size="18411" data-time="8.31">
            <div class="metric"><span class="metric-label">final:</span> 18,411 bytes</div>
            <div class="metric reduction">-65.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.31 ms</div>
        </td><td data-size="16809" data-time="4.35">
            <div class="metric"><span class="metric-label">final:</span> 16,809 bytes</div>
            <div class="metric reduction">-41.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.35 ms</div>
        </td><td data-size="15182" data-time="2.49">
            <div class="metric"><span class="metric-label">final:</span> 15,182 bytes</div>
            <div class="metric reduction">-15.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.49 ms</div>
        </td><td data-size="10789" data-time="5.82">
            <div class="metric"><span class="metric-label">final:</span> 10,789 bytes</div>
            <div class="metric reduction">-38.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.82 ms</div>
        </td><td data-size="5772" data-time="2.39">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.39 ms</div>
        </td><td data-size="1816" data-time="0.66">
            <div class="metric"><span class="metric-label">final:</span> 1,816 bytes</div>
            <div class="metric reduction">-70.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.66 ms</div>
        </td><td data-size="773" data-time="0.13">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.13 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/Cerdic/CSSTidy" target="_top" title="CSSTidy, with the highest compression template">cerdic/css-tidy - 2.2.1</a></th><td class="total-col" data-size="2648298" data-time="1944.98">
            <div class="metric"><span class="metric-label">final:</span> 2,648,298 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1944.98 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.16, time ×6.74</div>
        </td><td data-size="1907375" data-time="1372.38">
            <div class="metric"><span class="metric-label">final:</span> 1,907,375 bytes</div>
            <div class="metric reduction">-19.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1372.38 ms</div>
        </td><td data-size="163621" data-time="110.48">
            <div class="metric"><span class="metric-label">final:</span> 163,621 bytes</div>
            <div class="metric reduction">-20.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 110.48 ms</div>
        </td><td data-size="162186" data-time="142.99">
            <div class="metric"><span class="metric-label">final:</span> 162,186 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 142.99 ms</div>
        </td><td data-size="133779" data-time="91.71">
            <div class="metric"><span class="metric-label">final:</span> 133,779 bytes</div>
            <div class="metric reduction">-20.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 91.71 ms</div>
        </td><td data-size="77131" data-time="68.81">
            <div class="metric"><span class="metric-label">final:</span> 77,131 bytes</div>
            <div class="metric reduction">-27.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 68.81 ms</div>
        </td><td data-size="75823" data-time="57.14">
            <div class="metric"><span class="metric-label">final:</span> 75,823 bytes</div>
            <div class="metric reduction">-20.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 57.14 ms</div>
        </td><td data-size="58985" data-time="41.79">
            <div class="metric"><span class="metric-label">final:</span> 58,985 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 41.79 ms</div>
        </td><td data-size="18323" data-time="15.62">
            <div class="metric"><span class="metric-label">final:</span> 18,323 bytes</div>
            <div class="metric reduction">-65.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 15.62 ms</div>
        </td><td data-size="16951" data-time="11.19">
            <div class="metric"><span class="metric-label">final:</span> 16,951 bytes</div>
            <div class="metric reduction">-41.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 11.19 ms</div>
        </td><td data-size="14949" data-time="9.43">
            <div class="metric"><span class="metric-label">final:</span> 14,949 bytes</div>
            <div class="metric reduction">-16.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.43 ms</div>
        </td><td data-size="10786" data-time="14.95">
            <div class="metric"><span class="metric-label">final:</span> 10,786 bytes</div>
            <div class="metric reduction">-38.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 14.95 ms</div>
        </td><td data-size="5772" data-time="5.05">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.05 ms</div>
        </td><td data-size="1844" data-time="2.24">
            <div class="metric"><span class="metric-label">final:</span> 1,844 bytes</div>
            <div class="metric reduction">-70.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.24 ms</div>
        </td><td data-size="773" data-time="1.18">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.18 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/wikimedia/less.php" target="_top" title="the Less compiler, compressed output">wikimedia/less.php - 5.5.2</a></th><td class="total-col" data-size="2711220" data-time="3925.01">
            <div class="metric"><span class="metric-label">final:</span> 2,711,220 bytes</div>
            <div class="metric reduction">-19.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3925.01 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.19, time ×13.60</div>
        </td><td data-size="1960850" data-time="2922.22">
            <div class="metric"><span class="metric-label">final:</span> 1,960,850 bytes</div>
            <div class="metric reduction">-17.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2922.22 ms</div>
        </td><td data-size="165289" data-time="174.07">
            <div class="metric"><span class="metric-label">final:</span> 165,289 bytes</div>
            <div class="metric reduction">-19.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 174.07 ms</div>
        </td><td data-size="163397" data-time="180.88">
            <div class="metric"><span class="metric-label">final:</span> 163,397 bytes</div>
            <div class="metric reduction">-18.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 180.88 ms</div>
        </td><td data-size="133027" data-time="131.03">
            <div class="metric"><span class="metric-label">final:</span> 133,027 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 131.03 ms</div>
        </td><td data-size="82248" data-time="193.48">
            <div class="metric"><span class="metric-label">final:</span> 82,248 bytes</div>
            <div class="metric reduction">-22.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 193.48 ms</div>
        </td><td data-size="77354" data-time="161.66">
            <div class="metric"><span class="metric-label">final:</span> 77,354 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 161.66 ms</div>
        </td><td data-size="59040" data-time="90.4">
            <div class="metric"><span class="metric-label">final:</span> 59,040 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 90.40 ms</div>
        </td><td data-size="18444" data-time="17.94">
            <div class="metric"><span class="metric-label">final:</span> 18,444 bytes</div>
            <div class="metric reduction">-65.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 17.94 ms</div>
        </td><td data-size="17113" data-time="13.85">
            <div class="metric"><span class="metric-label">final:</span> 17,113 bytes</div>
            <div class="metric reduction">-40.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 13.85 ms</div>
        </td><td data-size="15250" data-time="11.63">
            <div class="metric"><span class="metric-label">final:</span> 15,250 bytes</div>
            <div class="metric reduction">-14.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 11.63 ms</div>
        </td><td data-size="10814" data-time="19.36">
            <div class="metric"><span class="metric-label">final:</span> 10,814 bytes</div>
            <div class="metric reduction">-37.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 19.36 ms</div>
        </td><td data-size="5772" data-time="5.58">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.58 ms</div>
        </td><td data-size="1849" data-time="1.77">
            <div class="metric"><span class="metric-label">final:</span> 1,849 bytes</div>
            <div class="metric reduction">-69.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.77 ms</div>
        </td><td data-size="773" data-time="1.14">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.14 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/MyIntervals/PHP-CSS-Parser" target="_top">sabberworm/php-css-parser - 9.5.0</a></th><td class="total-col" data-size="2664390" data-time="5440.5">
            <div class="metric"><span class="metric-label">final:</span> 2,664,390 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5440.50 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.17, time ×18.84</div>
        </td><td data-size="1928628" data-time="3608.45">
            <div class="metric"><span class="metric-label">final:</span> 1,928,628 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3608.45 ms</div>
        </td><td data-size="164944" data-time="351.9">
            <div class="metric"><span class="metric-label">final:</span> 164,944 bytes</div>
            <div class="metric reduction">-19.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 351.90 ms</div>
        </td><td data-size="163028" data-time="453.76">
            <div class="metric"><span class="metric-label">final:</span> 163,028 bytes</div>
            <div class="metric reduction">-18.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 453.76 ms</div>
        </td><td data-size="133051" data-time="284.26">
            <div class="metric"><span class="metric-label">final:</span> 133,051 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 284.26 ms</div>
        </td><td data-size="76931" data-time="190.46">
            <div class="metric"><span class="metric-label">final:</span> 76,931 bytes</div>
            <div class="metric reduction">-27.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 190.46 ms</div>
        </td><td data-size="72528" data-time="246.89">
            <div class="metric"><span class="metric-label">final:</span> 72,528 bytes</div>
            <div class="metric reduction">-24.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 246.89 ms</div>
        </td><td data-size="55949" data-time="121">
            <div class="metric"><span class="metric-label">final:</span> 55,949 bytes</div>
            <div class="metric reduction">-23.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 121.00 ms</div>
        </td><td data-size="18401" data-time="51.15">
            <div class="metric"><span class="metric-label">final:</span> 18,401 bytes</div>
            <div class="metric reduction">-65.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 51.15 ms</div>
        </td><td data-size="16710" data-time="36.31">
            <div class="metric"><span class="metric-label">final:</span> 16,710 bytes</div>
            <div class="metric reduction">-42.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 36.31 ms</div>
        </td><td data-size="15095" data-time="26.39">
            <div class="metric"><span class="metric-label">final:</span> 15,095 bytes</div>
            <div class="metric reduction">-15.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 26.39 ms</div>
        </td><td data-size="10811" data-time="49.25">
            <div class="metric"><span class="metric-label">final:</span> 10,811 bytes</div>
            <div class="metric reduction">-37.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 49.25 ms</div>
        </td><td data-size="5772" data-time="13.72">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 13.72 ms</div>
        </td><td data-size="1769" data-time="5.1">
            <div class="metric"><span class="metric-label">final:</span> 1,769 bytes</div>
            <div class="metric reduction">-71.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.10 ms</div>
        </td><td data-size="773" data-time="1.85">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.85 ms</div>
        </td></tr>
<tr><th class="minifier-cell" scope="row"><a href="https://github.com/scssphp/scssphp" target="_top" title="the Sass compiler, plain CSS syntax, compressed output">scssphp/scssphp - 2.1.0</a></th><td class="total-col" data-size="2730000" data-time="14035.99">
            <div class="metric"><span class="metric-label">final:</span> 2,730,000 bytes</div>
            <div class="metric reduction">-18.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 14035.99 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.20, time ×48.62</div>
        </td><td data-size="1984104" data-time="11541.61">
            <div class="metric"><span class="metric-label">final:</span> 1,984,104 bytes</div>
            <div class="metric reduction">-16.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 11541.61 ms</div>
        </td><td data-size="165905" data-time="526.31">
            <div class="metric"><span class="metric-label">final:</span> 165,905 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 526.31 ms</div>
        </td><td data-size="163618" data-time="607.7">
            <div class="metric"><span class="metric-label">final:</span> 163,618 bytes</div>
            <div class="metric reduction">-18.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 607.70 ms</div>
        </td><td data-size="133038" data-time="429.09">
            <div class="metric"><span class="metric-label">final:</span> 133,038 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 429.09 ms</div>
        </td><td data-size="79771" data-time="309.06">
            <div class="metric"><span class="metric-label">final:</span> 79,771 bytes</div>
            <div class="metric reduction">-25.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 309.06 ms</div>
        </td><td data-size="77683" data-time="203.15">
            <div class="metric"><span class="metric-label">final:</span> 77,683 bytes</div>
            <div class="metric reduction">-18.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 203.15 ms</div>
        </td><td data-size="56147" data-time="196.99">
            <div class="metric"><span class="metric-label">final:</span> 56,147 bytes</div>
            <div class="metric reduction">-23.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 196.99 ms</div>
        </td><td data-size="18408" data-time="63.09">
            <div class="metric"><span class="metric-label">final:</span> 18,408 bytes</div>
            <div class="metric reduction">-65.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 63.09 ms</div>
        </td><td data-size="16866" data-time="45.81">
            <div class="metric"><span class="metric-label">final:</span> 16,866 bytes</div>
            <div class="metric reduction">-41.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 45.81 ms</div>
        </td><td data-size="15288" data-time="36.24">
            <div class="metric"><span class="metric-label">final:</span> 15,288 bytes</div>
            <div class="metric reduction">-14.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 36.24 ms</div>
        </td><td data-size="10810" data-time="49.15">
            <div class="metric"><span class="metric-label">final:</span> 10,810 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 49.15 ms</div>
        </td><td data-size="5772" data-time="18.2">
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 18.20 ms</div>
        </td><td data-size="1817" data-time="6.34">
            <div class="metric"><span class="metric-label">final:</span> 1,817 bytes</div>
            <div class="metric reduction">-70.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.34 ms</div>
        </td><td data-size="773" data-time="3.27">
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.27 ms</div>
        </td></tr>
  </tbody>
</table>
</div>
<script>
for (const sort of document.querySelectorAll(".benchmark .sort, body > .sort")) {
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

## Method

- The input: the stylesheets of the benchmark of [@tbela99/css-parser](https://github.com/tbela99/css-parser)
  (Bootstrap, Tailwind, Font Awesome, Foundation, normalize.css...).
- The size is computed once per file and library: it does not depend on the run.
- The time: every (file x library) benchmark runs once to warm up (autoloading, caches), then for at least 300 ms and 5
  iterations. The table shows the mean.
- A library that fails on a file is shown as `n/a` for that file, and its total size as `n/a`.

To run the benchmark (the extension must be loaded):

```shell
npm run benchmark   # the sizes, the timings, then the report
npm run report      # the report only, from the results of the last run
```

The report updates this page, the benchmark section of the README and `benchmark/results/` (the HTML and markdown
reports).
