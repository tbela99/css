<?php
/**
 * Run the php examples of the guides (files/*.md) and of the API reference (files/api/*.md): each ```php block is run in its own process, with the extension,
 * and its output is printed. A block that starts with `<?php // skip` is not run (it needs the network, a file, ...).
 *
 *   php scripts/run-examples.php [--extension=/path/to/css_parser.so] [files/usage.md ...]
 *
 * Without --extension, the extension of php.ini is used. The exit status is 1 when a block fails.
 */

declare(strict_types=1);

$extension = null;
$files = [];

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--extension=')) {
        $extension = substr($argument, 12);
    } else {
        $files[] = $argument;
    }
}

// the guides and the examples of the API reference
$files = $files ?: [...glob(dirname(__DIR__) . '/files/*.md'), ...glob(dirname(__DIR__) . '/files/api/*.md')];
// without php.ini: the extension it loads would be used instead
$php = escapeshellarg(PHP_BINARY) . ($extension !== null ? ' -n -d extension=' . escapeshellarg($extension) : '');
$work = sys_get_temp_dir() . '/css-parser-examples-' . getmypid();
$failed = 0;

@mkdir($work, 0777, true);

foreach ($files as $file) {
    $markdown = file_get_contents($file);

    if (!preg_match_all('/^```php\n(.*?)^```/ms', $markdown, $blocks, PREG_OFFSET_CAPTURE)) {
        continue;
    }

    foreach ($blocks[1] as [$code, $offset]) {
        $line = substr_count($markdown, "\n", 0, $offset);
        $code = ltrim($code);

        if (!str_starts_with($code, '<?php')) {
            $code = "<?php\n$code";
        }

        if (preg_match('#^<\?php\s*//\s*skip#', $code)) {
            continue;
        }

        // the examples run in the directory of the guide
        file_put_contents("$work/example.php", $code);

        $output = [];
        exec("cd " . escapeshellarg(dirname(realpath($file))) . " && $php " . escapeshellarg("$work/example.php") . ' 2>&1', $output, $status);
        $output = implode("\n", $output);
        $error = $status !== 0 || preg_match('/(Fatal error|Uncaught|Warning|Deprecated|Notice):/', $output);

        echo '==> ', basename($file), ":$line", $error ? ' FAILED' : '', "\n", $output, "\n\n";

        if ($error) {
            $failed++;
        }
    }
}

@unlink("$work/example.php");
@rmdir($work);

if ($failed > 0) {
    fwrite(STDERR, "$failed example(s) failed\n");
    exit(1);
}
