<?php
// the fixtures: the real world stylesheets of fixtures/, the fixtures of the benchmark of @tbela99/css-parser. the largest
// ones (*.css.txt: 3 MB and 24 MB) are not timed, the slowest libraries take minutes to process them

declare(strict_types=1);

// the files that the benchmark of @tbela99/css-parser skips: foundation.css crashes esbuild, fotorama.css crashes
// lightningcss. they are skipped here too, the totals of the two benchmarks are comparable
const SKIPPED = ['foundation.css', 'fotorama.css'];

/** @return list<array{name: string, path: string, size: int, css: string}> */
function fixtures(): array
{
    $fixtures = [];

    $directory = dirname(__DIR__) . '/fixtures';

    foreach (glob("$directory/*.css") as $path) {
        if (in_array(basename($path), SKIPPED, true)) {
            continue;
        }

        $fixtures[] = [
            'name' => basename($path),
            'path' => $path,
            'size' => filesize($path),
            'css' => file_get_contents($path),
        ];
    }

    return $fixtures;
}
