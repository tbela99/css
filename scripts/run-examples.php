<?php
/**
 * Run the php examples of the guides (files/*.md) and of the API reference (files/api/*.md): each ```php block is run in its own process, with the extension,
 * and its output is printed. A block that starts with `<?php // skip` is not run (it needs the network, a file, ...).
 *
 *   php scripts/run-examples.php [--extension=/path/to/css_parser.so | --wasm] [files/usage.md ...]
 *
 * Without --extension, the extension of php.ini is used. --wasm runs the examples with the WebAssembly package (CSS_WASM_PACKAGE, or ../css-wasm),
 * without the extension. The exit status is 1 when a block fails.
 */

declare(strict_types=1);

$extension = null;
$wasm = false;
$files = [];

foreach (array_slice($argv, 1) as $argument) {
    if (str_starts_with($argument, '--extension=')) {
        $extension = substr($argument, 12);
    } elseif ($argument === '--wasm') {
        $wasm = true;
    } else {
        $files[] = $argument;
    }
}

// the guides and the examples of the API reference
$files = $files ?: [...glob(dirname(__DIR__) . '/files/*.md'), ...glob(dirname(__DIR__) . '/files/api/*.md')];
$php = escapeshellarg(PHP_BINARY) . match (true) {
    // the WebAssembly package (tbela/css-wasm) instead of the extension
    // without php.ini: an installed extension would replace the package. FFI is loaded when it is a shared extension
    $wasm => ' -n' . (str_contains((string) shell_exec(escapeshellarg(PHP_BINARY) . ' -n -m'), 'FFI') ? '' : ' -d extension=ffi')
        . ' -d ffi.enable=1 -d auto_prepend_file=' . escapeshellarg((getenv('CSS_WASM_PACKAGE') ?: dirname(__DIR__, 2) . '/css-wasm') . '/autoload.php'),
    // without php.ini: the extension it loads would be used instead
    $extension !== null => ' -n -d extension=' . escapeshellarg($extension),
    default => '',
};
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
