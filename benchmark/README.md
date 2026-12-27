# CSS minification benchmark (PHP)

The benchmark of the `css_parser` extension (composer package `tbela99/css`) against the CSS parsers and minifiers
written in PHP, with the method and the report of the benchmark of [@tbela99/css-parser](https://github.com/tbela99/css-parser):
a timing pass and a separate deterministic pass for the output size, merged into a self-contained dark-themed HTML
report. The libraries and their settings are listed in `src/minifiers.php` and on the
[Performance](../files/performance.md) page of the documentation.

## Layout

```
fixtures/                 real-world CSS files used as benchmark input: the fixtures of @tbela99/css-parser
                          (the largest, the *.css.txt files full.css and larger.css, are only timed by bench-large.php)
run.sh                    runs the scripts with the extension built in the repository
src/minifiers.php         adapter: unifies each library's API + reads its installed version
src/wasm.php              finds the WebAssembly package tbela/css-wasm
src/fixtures.php          loads the fixture files, but foundation.css and fotorama.css: the benchmark of
                          @tbela99/css-parser skips them (they crash esbuild and lightningcss)
src/compute-sizes.php     one deterministic pass -> results/sizes.json (byte size per file x library)
src/bench.php             the timing pass -> results/bench-results.json (mean, min, max, percentiles per file x library)
src/bench-api.php         the time of the visitors, the walkers and the readers of the nodes -> a markdown table
src/bench-large.php       the minification of the large files with the extension, tbela/css-wasm and the other libraries -> results/large-results.json
src/generate-report.php   merges sizes.json + bench-results.json + api-results.json + large-results.json -> results/benchmark.html, results/benchmark.md, the
                          benchmark section of the README.md of the repository and the tables of files/performance.md
                          (then `composer docs:html` at the root publishes it, with the HTML report, in docs/)
```

## Run it

From the root of the repository, with the extension built in `src/target/release` (`npm run build`): an older extension
loaded by php.ini is ignored.

```bash
npm run benchmark       # sizes -> bench -> API benchmark -> large files -> report
npm run report          # the report only
open benchmark/results/benchmark.html
```

Or with the extension of php.ini (see the [README](../README.md)), step by step. A warning is printed when its version is
not the one of the repository:

```bash
cd benchmark
composer install
composer sizes     # writes results/sizes.json
composer bench     # writes results/bench-results.json
composer report    # writes results/benchmark.html
```

## The api

`bench.php` times the minification, which calls the extension once. `bench-api.php` ports all four API benchmark suites
from the TypeScript repository: parse/transform/render, walkers, visitors, and object views. It defaults to
`tailwind.css`, and compares builds: another build of the extension, such as the previous version, and the WebAssembly
package tbela/css-wasm: by default `CSS_WASM_PACKAGE`, or `css-wasm` next to the repository when it is installed
(`--wasm=none` leaves it out).

```bash
npm run api
npm run api -- --compare=/path/to/css_parser.so --wasm=/path/to/css-wasm
npm run api -- 1000 10 --fixture=bootstrap-5.css     # milliseconds, iterations
```

Each build runs in its own process. The processes alternate when comparing multiple builds, and the table shows median
times. The benchmark writes
`results/api-results.json`; `npm run report` renders its results in the Visitors tab of `results/benchmark.html`.

## The large files

`bench-large.php` compares the minifiers on `larger.css.txt` (23.5 MB) and `full.css.txt` (3.2 MB), like `npm run large`
in the TypeScript repository: the two builds of the library with `transform()`, with the default settings and in fast
mode (`extension`, and `wasm`: the WebAssembly package tbela/css-wasm, found like in the API benchmark, `--wasm=none`
leaves it out), and the other libraries of the benchmark, by their id in `src/minifiers.php`. By default, the builds and
the libraries that minify tailwind in less than a second run: `css-tidy`, `matthiasmullie-minify`, `tubalmartin-cssmin`
and `wikimedia-minify`. The Sass and Less compilers and sabberworm/php-css-parser take minutes on `larger.css.txt`:
`--minifiers` adds them.

```bash
npm run large
npm run large -- --files=tailwind.css,bootstrap-5.css     # other files (fixtures/ or a path)
npm run large -- --duration=2000                          # milliseconds per case (default 1000)
npm run large -- --minifiers=extension,wasm,scssphp       # some minifiers
```

The time is the median time of the minification of the css text, the size is the size of the result in bytes. Each
minifier runs in its own process, a minifier that fails on a file is n/a. The builds of the library must return the
same size, the exit code is 1 otherwise. It writes `results/large-results.json`; `npm run report` renders it in the
Large files tab of `results/benchmark.html`.

## The WebAssembly package

The package [tbela/css-wasm](https://github.com/tbela99/css-wasm) declares the API of the extension only when the
extension is not loaded. `bench.php` and `compute-sizes.php` run it in a process of their own (`php -n -d ffi.enable=1`,
with `CSS_BENCH_WORKER=wasm`) after the other libraries, and merge its results. It is found like in the API
benchmark: `CSS_WASM_PACKAGE`, or `css-wasm` next to the repository. When it is not installed, it is left out.

## Notes

- Each (file x library) benchmark runs once to warm up, then is time-boxed to 300ms with a 5-iteration floor, like the
  benchmark of @tbela99/css-parser (Vitest bench). Raise them for tighter confidence intervals:
  `php src/bench.php 1000 10` (milliseconds, iterations).
- Size and timing are computed in separate passes on purpose: the size is deterministic per input, measuring it in
  the timed function would only add noise.
- If a library throws on a file, both passes catch it and the report shows `n/a` for that cell.
- To add more fixture files: drop a `.css` file in `fixtures/`.
- The benchmark of the [README](../README.md) is generated by `composer report`, between `<!-- benchmark:start -->` and
  `<!-- benchmark:end -->`.
- To add another library: require it in `composer.json`, add an entry to the list of `src/minifiers.php` with an
  `id`, a `label`, a `url` and a `minify(string $css): string` function, and a row to the libraries of
  `files/performance.md`.
- The ratios of the totals: the total size and the total time of a library divided by the ones of the extension with its
  default settings.
