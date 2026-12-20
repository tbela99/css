<?php
// the libraries of the benchmark, behind one interface: the sizes pass, the timing pass and the report use the same list
//
// every entry: id (the key of the results), label ("name (settings) - version"), url, minify(string $css): string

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

// the deprecations of the libraries with the recent versions of PHP (implicitly nullable parameters, spl_object_hash()):
// they are not errors, and printing them would be timed
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

if (!extension_loaded('css_parser')) {
    fwrite(STDERR, "the css_parser extension is not loaded: php -d extension=/path/to/css_parser.so ...\n");
    exit(1);
}

// the results are labelled with the version that is loaded: php.ini may load an older one than the one of the repository
$expected = json_decode(file_get_contents(dirname(__DIR__, 2) . '/package.json'))->version;

if (phpversion('css_parser') !== $expected) {
    fwrite(STDERR, 'warning: the css_parser extension that is loaded is ' . phpversion('css_parser') . ", the repository is $expected: run the benchmark with `npm run benchmark`\n");
}

/** the version of an installed composer package, without the leading v */
function package_version(string $name): string
{
    return ltrim((string) InstalledVersions::getPrettyVersion($name), 'v');
}

/** @return list<array{id: string, label: string, url: string, title?: string, minify: callable(string): string}> */
function minifiers(): array
{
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
