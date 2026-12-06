<?php
// the libraries of the benchmark, behind one interface: the sizes pass, the timing pass and the report use the same list
//
// every entry: id (the key of the results), label ("name (settings) - version"), url, minify(string $css): string

declare(strict_types=1);

use Composer\InstalledVersions;
use Sabberworm\CSS\OutputFormat;
use Sabberworm\CSS\Parser;
use Sabberworm\CSS\Settings;

use function TBela\CSS\transformSync;

require_once dirname(__DIR__) . '/vendor/autoload.php';

if (!extension_loaded('css_parser')) {
    fwrite(STDERR, "the css_parser extension is not loaded: php -d extension=/path/to/css_parser.so ...\n");
    exit(1);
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
    $sabberworm = package_version('sabberworm/php-css-parser');

    return [
        [
            'id' => 'css-parser',
            'label' => "tbela99/css - $version",
            'url' => 'https://github.com/tbela99/css',
            // the default minification
            'minify' => fn (string $css): string => transformSync($css)->code,
        ],
        [
            'id' => 'css-parser-fast',
            'label' => "tbela99/css (fast) - $version",
            'url' => 'https://github.com/tbela99/css',
            'title' => 'fastMode: the inexpensive minifications only',
            'minify' => fn (string $css): string => transformSync($css, ['fastMode' => true])->code,
        ],
        [
            'id' => 'php-css-parser',
            'label' => "sabberworm/php-css-parser - $sabberworm",
            'url' => 'https://github.com/MyIntervention/PHP-CSS-Parser',
            // the compact output (no whitespace, no comment), with the default settings
            'minify' => fn (string $css): string => (new Parser($css, Settings::create()))
                ->parse()
                ->render(OutputFormat::createCompact()),
        ],
    ];
}
