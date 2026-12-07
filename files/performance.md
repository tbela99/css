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
total time divided by the one of the extension (×2.00: twice as large, twice as slow).

<!-- benchmark:start -->
| Library | Total size | Reduction | Size ratio | Total time | Time ratio |
|---------|-----------:|----------:|-----------:|-----------:|-----------:|
| [wikimedia/minify - 2.12.0](https://github.com/wikimedia/minify) | 2,688,605 bytes | -20.1% | ×1.18 | 24.95 ms | ×0.17 |
| [tbela99/css (fast) - 2.4.0](https://github.com/tbela99/css) | 2,616,419 bytes | -22.2% | ×1.15 | 58.91 ms | ×0.40 |
| [tbela99/css - 2.4.0](https://github.com/tbela99/css) | 2,276,663 bytes | -32.3% | ×1.00 | 145.97 ms | ×1.00 |
| [matthiasmullie/minify - 1.3.76](https://github.com/matthiasmullie/minify) | 2,690,691 bytes | -20.0% | ×1.18 | 146.94 ms | ×1.01 |
| [tubalmartin/cssmin - 4.1.1](https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port) | 2,673,982 bytes | -20.5% | ×1.17 | 424.80 ms | ×2.91 |
| [cerdic/css-tidy - 2.2.1](https://github.com/Cerdic/CSSTidy) | 2,648,298 bytes | -21.3% | ×1.16 | 923.14 ms | ×6.32 |
| [wikimedia/less.php - 5.5.2](https://github.com/wikimedia/less.php) | 2,711,220 bytes | -19.4% | ×1.19 | 2508.95 ms | ×17.19 |
| [sabberworm/php-css-parser - 9.5.0](https://github.com/MyIntervals/PHP-CSS-Parser) | 2,664,390 bytes | -20.8% | ×1.17 | 2931.82 ms | ×20.08 |
| [scssphp/scssphp - 2.1.0](https://github.com/scssphp/scssphp) | 2,730,000 bytes | -18.8% | ×1.20 | 7109.52 ms | ×48.70 |
<!-- benchmark:end -->

Every library, from the fastest to the slowest: the total, then the size of the output and the mean time of every
file, from the largest. The buttons sort the libraries by speed (the total time) or compression (the total size), and a
click on a row highlights it:

<!-- benchmark:files:start -->
<div class="benchmark">
<style>
.benchmark { background: #0d1117; color: #c9d1d9; padding: 1rem; border-radius: 8px; margin: 0 0 1rem; }
.benchmark table {
  border-collapse: collapse;
  width: 100%;
  font-size: 0.82rem;
}
.benchmark th, .benchmark td {
  border: 1px solid #30363d;
  padding: 0.5rem 0.6rem;
  text-align: left;
  white-space: nowrap;
}
.benchmark .table-wrapper { overflow-x: auto; max-height: calc(100vh - 8rem); }
.benchmark thead th {
  background: #161b22;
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
  background: #11161c;
  font-weight: 600;
}
.benchmark thead th.minifier-cell { z-index: 3; background: #161b22; }
.benchmark .orig-size { color: #8b949e; font-weight: 400; font-size: 0.78rem; }
.benchmark .metric { line-height: 1.5; }
.benchmark .metric-label { color: #8b949e; font-size: 0.75rem; }
.benchmark .metric.reduction { color: #7ee787; font-size: 0.78rem; font-weight: 600; }
.benchmark .metric.reduction.missing { color: #8c241a; }
.benchmark .metric.time { color: #58a6ff; font-size: 0.78rem; }
.benchmark .metric.ratio { color: #d2a8ff; font-size: 0.78rem; }
.benchmark td.total-col { background: #161b22; font-weight: 700; }
.benchmark td.total-col .metric.time { color: #79c0ff; }
.benchmark td.total-col .metric.reduction { color: #56d364; }
.benchmark td.total-col .metric.reduction.missing { color: #8c241a; }
.benchmark a { color: #58a6ff; }
.benchmark tbody tr { cursor: pointer; }
.benchmark tbody tr:hover td, .benchmark tbody tr:hover .minifier-cell { background: #1c2430; }
.benchmark tbody tr:active td, .benchmark tbody tr:active .minifier-cell { background: #243042; }
.benchmark tbody tr.selected td, .benchmark tbody tr.selected .minifier-cell {
  background: #1f3a5f;
  box-shadow: inset 0 1px 0 #388bfd, inset 0 -1px 0 #388bfd;
}
.benchmark tbody tr.selected:hover td, .benchmark tbody tr.selected:hover .minifier-cell { background: #24456f; }
.benchmark .sort { display: flex; align-items: center; gap: 0.4rem; margin: 0 0 0.75rem; font-size: 0.82rem; color: #8b949e; }
.benchmark .sort button { padding: 0.25rem 0.7rem; border: 1px solid #30363d; border-radius: 6px; background: #161b22; color: #c9d1d9; font: inherit; cursor: pointer; }
.benchmark .sort button:hover { background: #1c2430; }
.benchmark .sort button[aria-pressed="true"] { background: #1f3a5f; border-color: #388bfd; color: #fff; }
</style>
<div class="sort" role="group" aria-label="Sort the libraries">Sort by
<button type="button" data-sort="time" aria-pressed="true">speed</button>
<button type="button" data-sort="size" aria-pressed="false">compression</button>
</div>
<div class="table-wrapper">
<table>
  <thead>
    <tr><th class="minifier-cell">Minifier</th><th class="total-col">Total<br><span class="orig-size">original: 3,363,366 bytes</span></th>
<th>tailwind.css<br><span class="orig-size">original: 2,380,419 bytes</span></th>
<th>bootstrap-5.css<br><span class="orig-size">original: 205,484 bytes</span></th>
<th>bootstrap-4.css<br><span class="orig-size">original: 200,078 bytes</span></th>
<th>foundation.css<br><span class="orig-size">original: 168,020 bytes</span></th>
<th>font-awesome.css<br><span class="orig-size">original: 106,394 bytes</span></th>
<th>animate.css<br><span class="orig-size">original: 95,374 bytes</span></th>
<th>font-awesome-all.css<br><span class="orig-size">original: 73,117 bytes</span></th>
<th>inuit.css<br><span class="orig-size">original: 53,133 bytes</span></th>
<th>pure.css<br><span class="orig-size">original: 28,843 bytes</span></th>
<th>fotorama.css<br><span class="orig-size">original: 17,863 bytes</span></th>
<th>blueprint.css<br><span class="orig-size">original: 17,422 bytes</span></th>
<th>960.css<br><span class="orig-size">original: 9,989 bytes</span></th>
<th>normalize.css<br><span class="orig-size">original: 6,138 bytes</span></th>
<th>reset.css<br><span class="orig-size">original: 1,092 bytes</span></th></tr>
  </thead>
  <tbody>
    <tr data-time="24.95097814644" data-size="2688605"><th class="minifier-cell" scope="row"><a href="https://github.com/wikimedia/minify" target="_top" title="CSSMin, the minifier of MediaWiki">wikimedia/minify - 2.12.0</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,688,605 bytes</div>
            <div class="metric reduction">-20.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 24.95 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.18, time ×0.17</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,935,801 bytes</div>
            <div class="metric reduction">-18.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 16.47 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 166,605 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.82 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 164,760 bytes</div>
            <div class="metric reduction">-17.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.78 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 134,745 bytes</div>
            <div class="metric reduction">-19.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 81,953 bytes</div>
            <div class="metric reduction">-23.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.96 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 75,716 bytes</div>
            <div class="metric reduction">-20.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.84 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 58,847 bytes</div>
            <div class="metric reduction">-19.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.58 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,706 bytes</div>
            <div class="metric reduction">-64.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.39 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 16,944 bytes</div>
            <div class="metric reduction">-41.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.23 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 15,248 bytes</div>
            <div class="metric reduction">-14.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.12 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,860 bytes</div>
            <div class="metric reduction">-37.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.15 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,793 bytes</div>
            <div class="metric reduction">-42.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.06 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,853 bytes</div>
            <div class="metric reduction">-69.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.04 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 774 bytes</div>
            <div class="metric reduction">-29.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.01 ms</div>
        </td></tr>
<tr data-time="58.907119898139" data-size="2616419"><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css" target="_top" title="fastMode: the inexpensive minifications only">tbela99/css (fast) - 2.4.0</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,616,419 bytes</div>
            <div class="metric reduction">-22.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 58.91 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.15, time ×0.40</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,888,365 bytes</div>
            <div class="metric reduction">-20.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 38.38 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 161,669 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.15 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 160,133 bytes</div>
            <div class="metric reduction">-20.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.21 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 131,079 bytes</div>
            <div class="metric reduction">-22.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.68 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 76,847 bytes</div>
            <div class="metric reduction">-27.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.33 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 74,075 bytes</div>
            <div class="metric reduction">-22.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.18 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 55,882 bytes</div>
            <div class="metric reduction">-23.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,150 bytes</div>
            <div class="metric reduction">-65.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.70 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 16,364 bytes</div>
            <div class="metric reduction">-43.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.62 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 14,772 bytes</div>
            <div class="metric reduction">-17.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.40 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,805 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.41 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.20 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,733 bytes</div>
            <div class="metric reduction">-71.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.10 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.05 ms</div>
        </td></tr>
<tr data-time="145.97234257181" data-size="2276663"><th class="minifier-cell" scope="row"><a href="https://github.com/tbela99/css" target="_top">tbela99/css - 2.4.0</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,276,663 bytes</div>
            <div class="metric reduction">-32.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 145.97 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.00, time ×1.00</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,624,129 bytes</div>
            <div class="metric reduction">-31.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 88.43 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 150,743 bytes</div>
            <div class="metric reduction">-26.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 12.06 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 144,351 bytes</div>
            <div class="metric reduction">-27.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 12.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 106,781 bytes</div>
            <div class="metric reduction">-36.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 12.39 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 69,364 bytes</div>
            <div class="metric reduction">-34.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.72 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 64,267 bytes</div>
            <div class="metric reduction">-32.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.53 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 55,789 bytes</div>
            <div class="metric reduction">-23.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 17,349 bytes</div>
            <div class="metric reduction">-67.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.75 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 13,835 bytes</div>
            <div class="metric reduction">-52.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.87 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 12,479 bytes</div>
            <div class="metric reduction">-30.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.19 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,670 bytes</div>
            <div class="metric reduction">-38.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.21 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 4,522 bytes</div>
            <div class="metric reduction">-54.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,637 bytes</div>
            <div class="metric reduction">-73.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.21 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 747 bytes</div>
            <div class="metric reduction">-31.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.10 ms</div>
        </td></tr>
<tr data-time="146.94242053154" data-size="2690691"><th class="minifier-cell" scope="row"><a href="https://github.com/matthiasmullie/minify" target="_top">matthiasmullie/minify - 1.3.76</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,690,691 bytes</div>
            <div class="metric reduction">-20.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 146.94 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.18, time ×1.01</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,946,105 bytes</div>
            <div class="metric reduction">-18.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 99.63 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 164,073 bytes</div>
            <div class="metric reduction">-20.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 162,245 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.48 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 132,496 bytes</div>
            <div class="metric reduction">-21.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.78 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 82,094 bytes</div>
            <div class="metric reduction">-22.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.91 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 75,037 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.74 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 59,007 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.12 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,300 bytes</div>
            <div class="metric reduction">-65.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.61 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 17,011 bytes</div>
            <div class="metric reduction">-41.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.28 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 15,141 bytes</div>
            <div class="metric reduction">-15.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.71 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,796 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.60 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.30 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,841 bytes</div>
            <div class="metric reduction">-70.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.21 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.06 ms</div>
        </td></tr>
<tr data-time="424.80064599416" data-size="2673982"><th class="minifier-cell" scope="row"><a href="https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port" target="_top" title="the PHP port of the YUI CSS compressor">tubalmartin/cssmin - 4.1.1</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,673,982 bytes</div>
            <div class="metric reduction">-20.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 424.80 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.17, time ×2.91</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,927,942 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 326.87 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 164,927 bytes</div>
            <div class="metric reduction">-19.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 19.76 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 162,893 bytes</div>
            <div class="metric reduction">-18.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 17.04 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 132,551 bytes</div>
            <div class="metric reduction">-21.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 12.88 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 82,124 bytes</div>
            <div class="metric reduction">-22.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 17.58 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 74,962 bytes</div>
            <div class="metric reduction">-21.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.01 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 59,031 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 10.35 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,411 bytes</div>
            <div class="metric reduction">-65.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.23 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 16,809 bytes</div>
            <div class="metric reduction">-41.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.56 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 15,182 bytes</div>
            <div class="metric reduction">-15.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.19 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,789 bytes</div>
            <div class="metric reduction">-38.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.98 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.91 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,816 bytes</div>
            <div class="metric reduction">-70.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.38 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.06 ms</div>
        </td></tr>
<tr data-time="923.14407176627" data-size="2648298"><th class="minifier-cell" scope="row"><a href="https://github.com/Cerdic/CSSTidy" target="_top" title="CSSTidy, with the highest compression template">cerdic/css-tidy - 2.2.1</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,648,298 bytes</div>
            <div class="metric reduction">-21.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 923.14 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.16, time ×6.32</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,907,375 bytes</div>
            <div class="metric reduction">-19.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 644.79 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 163,621 bytes</div>
            <div class="metric reduction">-20.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 63.78 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 162,186 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 55.64 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 133,779 bytes</div>
            <div class="metric reduction">-20.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 47.48 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 77,131 bytes</div>
            <div class="metric reduction">-27.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 35.46 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 75,823 bytes</div>
            <div class="metric reduction">-20.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 22.74 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 58,985 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 22.20 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,323 bytes</div>
            <div class="metric reduction">-65.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.62 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 16,951 bytes</div>
            <div class="metric reduction">-41.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7.38 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 14,949 bytes</div>
            <div class="metric reduction">-16.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.78 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,786 bytes</div>
            <div class="metric reduction">-38.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 4.77 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.40 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,844 bytes</div>
            <div class="metric reduction">-70.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.39 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.70 ms</div>
        </td></tr>
<tr data-time="2508.948062424" data-size="2711220"><th class="minifier-cell" scope="row"><a href="https://github.com/wikimedia/less.php" target="_top" title="the Less compiler, compressed output">wikimedia/less.php - 5.5.2</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,711,220 bytes</div>
            <div class="metric reduction">-19.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2508.95 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.19, time ×17.19</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,960,850 bytes</div>
            <div class="metric reduction">-17.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1964.16 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 165,289 bytes</div>
            <div class="metric reduction">-19.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 102.41 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 163,397 bytes</div>
            <div class="metric reduction">-18.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 107.95 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 133,027 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 91.09 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 82,248 bytes</div>
            <div class="metric reduction">-22.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 99.54 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 77,354 bytes</div>
            <div class="metric reduction">-18.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 56.35 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 59,040 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 52.72 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,444 bytes</div>
            <div class="metric reduction">-65.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 9.85 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 17,113 bytes</div>
            <div class="metric reduction">-40.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.23 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 15,250 bytes</div>
            <div class="metric reduction">-14.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5.85 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,814 bytes</div>
            <div class="metric reduction">-37.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.68 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2.53 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,849 bytes</div>
            <div class="metric reduction">-69.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.94 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 0.67 ms</div>
        </td></tr>
<tr data-time="2931.8164062855" data-size="2664390"><th class="minifier-cell" scope="row"><a href="https://github.com/MyIntervals/PHP-CSS-Parser" target="_top">sabberworm/php-css-parser - 9.5.0</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,664,390 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2931.82 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.17, time ×20.08</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,928,628 bytes</div>
            <div class="metric reduction">-19.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 2097.22 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 164,944 bytes</div>
            <div class="metric reduction">-19.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 179.00 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 163,028 bytes</div>
            <div class="metric reduction">-18.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 159.30 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 133,051 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 149.20 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 76,931 bytes</div>
            <div class="metric reduction">-27.7%</div>
            <div class="metric time"><span class="metric-label">time:</span> 101.05 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 72,528 bytes</div>
            <div class="metric reduction">-24.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 98.45 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 55,949 bytes</div>
            <div class="metric reduction">-23.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 60.35 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,401 bytes</div>
            <div class="metric reduction">-65.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 29.83 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 16,710 bytes</div>
            <div class="metric reduction">-42.1%</div>
            <div class="metric time"><span class="metric-label">time:</span> 19.33 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 15,095 bytes</div>
            <div class="metric reduction">-15.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 13.62 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,811 bytes</div>
            <div class="metric reduction">-37.9%</div>
            <div class="metric time"><span class="metric-label">time:</span> 14.01 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 6.37 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,769 bytes</div>
            <div class="metric reduction">-71.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.01 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.09 ms</div>
        </td></tr>
<tr data-time="7109.51847821" data-size="2730000"><th class="minifier-cell" scope="row"><a href="https://github.com/scssphp/scssphp" target="_top" title="the Sass compiler, plain CSS syntax, compressed output">scssphp/scssphp - 2.1.0</a></th><td class="total-col">
            <div class="metric"><span class="metric-label">final:</span> 2,730,000 bytes</div>
            <div class="metric reduction">-18.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 7109.52 ms</div>
            <div class="metric ratio"><span class="metric-label">vs tbela99/css - 2.4.0:</span> size ×1.20, time ×48.70</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,984,104 bytes</div>
            <div class="metric reduction">-16.6%</div>
            <div class="metric time"><span class="metric-label">time:</span> 5753.26 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 165,905 bytes</div>
            <div class="metric reduction">-19.3%</div>
            <div class="metric time"><span class="metric-label">time:</span> 289.64 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 163,618 bytes</div>
            <div class="metric reduction">-18.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 282.40 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 133,038 bytes</div>
            <div class="metric reduction">-20.8%</div>
            <div class="metric time"><span class="metric-label">time:</span> 270.93 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 79,771 bytes</div>
            <div class="metric reduction">-25.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 201.94 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 77,683 bytes</div>
            <div class="metric reduction">-18.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 80.21 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 56,147 bytes</div>
            <div class="metric reduction">-23.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 115.35 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 18,408 bytes</div>
            <div class="metric reduction">-65.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 36.83 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 16,866 bytes</div>
            <div class="metric reduction">-41.5%</div>
            <div class="metric time"><span class="metric-label">time:</span> 27.97 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 15,288 bytes</div>
            <div class="metric reduction">-14.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 16.94 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 10,810 bytes</div>
            <div class="metric reduction">-38.0%</div>
            <div class="metric time"><span class="metric-label">time:</span> 20.50 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 5,772 bytes</div>
            <div class="metric reduction">-42.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 8.36 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 1,817 bytes</div>
            <div class="metric reduction">-70.4%</div>
            <div class="metric time"><span class="metric-label">time:</span> 3.41 ms</div>
        </td><td>
            <div class="metric"><span class="metric-label">final:</span> 773 bytes</div>
            <div class="metric reduction">-29.2%</div>
            <div class="metric time"><span class="metric-label">time:</span> 1.80 ms</div>
        </td></tr>
  </tbody>
</table>
</div>
<script>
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
