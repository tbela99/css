<?php
// the fixtures: the real world stylesheets of fixtures/, all the fixtures of the benchmark of @tbela99/css-parser (the
// largest ones are *.css.txt files)

declare(strict_types=1);

/** @return list<array{name: string, path: string, size: int, css: string}> */
function fixtures(): array
{
    $fixtures = [];

    $directory = dirname(__DIR__) . '/fixtures';

    // GLOB_BRACE is not available on every platform (musl)
    foreach ([...glob("$directory/*.css")] as $path) {
        $fixtures[] = [
            'name' => basename($path, '.txt'),
            'path' => $path,
            'size' => filesize($path),
            'css' => file_get_contents($path),
        ];
    }

    return $fixtures;
}
