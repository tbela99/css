<?php
// the libraries of the benchmark, behind one interface: the sizes pass, the timing pass and the report use the same list
//
// every entry: id (the key of the results), label ("name (settings) - version"), url, minify(string $css): string. an entry
// with worker runs in its own process (run_worker()): the WebAssembly package tbela/css-wasm, which cannot run with the
// extension loaded

declare(strict_types=1);

use Composer\InstalledVersions;
use MatthiasMullie\Minify;
use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\Settings;
use ScssPhp\ScssPhp\Compiler;
use ScssPhp\ScssPhp\OutputStyle;
use ScssPhp\ScssPhp\Syntax;
use tubalmartin\CssMin\Minifier;
use Wikimedia\Minify\CSSMin;

use function TBela\CSS\transform;

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once __DIR__ . '/wasm.php';

/** the process of the WebAssembly package (run_worker()): only its entry runs, without the extension */
define('WASM_WORKER', getenv('CSS_BENCH_WORKER') === 'wasm');

if (WASM_WORKER) {
    if (extension_loaded('css_parser') || ($package = wasm_package()) === null) {
        fwrite(STDERR, "the WebAssembly worker needs the package tbela/css-wasm and no css_parser extension\n");
        exit(1);
    }

    require_once "$package/autoload.php";
}

// the deprecations of the libraries with the recent versions of PHP (implicitly nullable parameters, spl_object_hash()):
// they are not errors, and printing them would be timed
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

if (!WASM_WORKER && !extension_loaded('css_parser')) {
    fwrite(STDERR, "the css_parser extension is not loaded: php -d extension=/path/to/css_parser.so ...\n");
    exit(1);
}

// the results are labelled with the version that is loaded: php.ini may load an older one than the one of the repository
$expected = json_decode(file_get_contents(dirname(__DIR__, 2) . '/package.json'))->version;

if (!WASM_WORKER && phpversion('css_parser') !== $expected) {
    fwrite(STDERR, 'warning: the css_parser extension that is loaded is ' . phpversion('css_parser') . ", the repository is $expected: run the benchmark with `npm run benchmark`\n");
}

/** the version of an installed composer package, without the leading v */
function package_version(string $name): string
{
    return ltrim((string) InstalledVersions::getPrettyVersion($name), 'v');
}

/** the version of the WebAssembly package (the version of its module), null when it is not installed */
function wasm_version(): ?string
{
    static $version = false;

    if ($version === false) {
        $version = null;

        if (WASM_WORKER) {
            $version = TBela\CSS\VERSION;
        } elseif (($package = wasm_package()) !== null) {
            $command = implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-n', '-r', 'require $argv[1]; echo TBela\CSS\VERSION;', "$package/autoload.php"]));
            exec($command . ' 2>/dev/null', $output, $status);
            $version = $status === 0 && isset($output[0]) ? $output[0] : null;
        }
    }

    return $version;
}

/** the entry of the WebAssembly package, null when it is not installed */
function wasm_minifier(): ?array
{
    if (($version = wasm_version()) === null) {
        return null;
    }

    return [
        'id' => 'css-wasm',
        'label' => "tbela/css-wasm - $version",
        'url' => 'https://github.com/tbela99/css-wasm',
        'title' => 'the API of the extension, run by the WebAssembly module in wasmtime, through FFI',
        'worker' => 'wasm',
        // the default minification, like tbela99/css
        'minify' => fn (string $css): string => transform($css)->code,
    ];
}

/**
 * the results of the entries with a worker, from a process each: the script runs with CSS_BENCH_WORKER and prints
 * {fixture: result} as JSON on stdout. its progress is printed on stderr
 *
 * @param list<string> $arguments
 * @return array<string, mixed>
 */
function run_worker(array $minifier, string $script, array $arguments = []): array
{
    $process = proc_open(
        [PHP_BINARY, ...WASM_PHP_OPTIONS, $script, ...$arguments],
        [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
        $pipes,
        null,
        [...getenv(), 'CSS_BENCH_WORKER' => $minifier['worker']],
    );

    if (!is_resource($process)) {
        throw new RuntimeException("could not start the process of {$minifier['label']}");
    }

    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $status = proc_close($process);

    if ($status !== 0) {
        throw new RuntimeException("the process of {$minifier['label']} failed ($status)");
    }

    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

/** @return list<array{id: string, label: string, url: string, title?: string, worker?: string, minify: callable(string): string}> */
function minifiers(): array
{
    if (WASM_WORKER) {
        return [wasm_minifier()];
    }

    $version = phpversion('css_parser');
    $label = fn (string $package, string $settings = ''): string => $package . ($settings === '' ? '' : " ($settings)") . ' - ' . package_version($package);

    return [
        [
            'id' => 'css-parser',
            'label' => "tbela99/css - $version",
            'url' => 'https://github.com/tbela99/css',
            // the default minification
            'minify' => fn (string $css): string => transform($css)->code,
        ],
        [
            'id' => 'css-parser-fast',
            'label' => "tbela99/css (fast) - $version",
            'url' => 'https://github.com/tbela99/css',
            'title' => 'fastMode: the inexpensive minifications only',
            'minify' => fn (string $css): string => transform($css, ['fastMode' => true])->code,
        ],
        ...array_filter([wasm_minifier()]),
        // the parsers: they build a tree of the stylesheet and print it
        [
            'id' => 'php-css-parser',
            'label' => $label('sabberworm/php-css-parser'),
            'url' => 'https://github.com/MyIntervals/PHP-CSS-Parser',
            // the compact output (no whitespace, no comment), with the default settings
            'minify' => fn (string $css): string => (new Parser($css, Settings::create()))
                ->parse()
                ->render(OutputFormat::createCompact()),
        ],
        [
            'id' => 'css-tidy',
            'label' => $label('cerdic/css-tidy'),
            'url' => 'https://github.com/Cerdic/CSSTidy',
            'title' => 'CSSTidy, with the highest compression template',
            'minify' => function (string $css): string {
                $tidy = new csstidy();
                $tidy->set_cfg('template', 'highest');
                $tidy->set_cfg('silent', true);
                $tidy->parse($css);

                return $tidy->print->plain();
            },
        ],
        [
            'id' => 'scssphp',
            'label' => $label('scssphp/scssphp'),
            'url' => 'https://github.com/scssphp/scssphp',
            'title' => 'the Sass compiler, plain CSS syntax, compressed output',
            'minify' => function (string $css): string {
                $compiler = new Compiler();
                $compiler->setOutputStyle(OutputStyle::COMPRESSED);

                return $compiler->compileString($css, syntax: Syntax::CSS)->getCss();
            },
        ],
        [
            'id' => 'less-php',
            'label' => $label('wikimedia/less.php'),
            'url' => 'https://github.com/wikimedia/less.php',
            'title' => 'the Less compiler, compressed output',
            'minify' => function (string $css): string {
                $parser = new Less_Parser(['compress' => true]);
                $parser->parse($css);

                return $parser->getCss();
            },
        ],
        // the minifiers: they rewrite the text of the stylesheet with regular expressions, without a tree
        [
            'id' => 'matthiasmullie-minify',
            'label' => $label('matthiasmullie/minify'),
            'url' => 'https://github.com/matthiasmullie/minify',
            'minify' => fn (string $css): string => (new Minify\CSS($css))->minify(),
        ],
        [
            'id' => 'tubalmartin-cssmin',
            'label' => $label('tubalmartin/cssmin'),
            'url' => 'https://github.com/tubalmartin/YUI-CSS-compressor-PHP-port',
            'title' => 'the PHP port of the YUI CSS compressor',
            'minify' => fn (string $css): string => (new Minifier())->run($css),
        ],
        [
            'id' => 'wikimedia-minify',
            'label' => $label('wikimedia/minify'),
            'url' => 'https://github.com/wikimedia/minify',
            'title' => 'CSSMin, the minifier of MediaWiki',
            'minify' => fn (string $css): string => CSSMin::minify($css),
        ],
    ];
}
