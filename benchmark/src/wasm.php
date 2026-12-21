<?php
// the WebAssembly package tbela/css-wasm: it declares the API of the extension only when the extension is not loaded, so
// it runs in its own process, without php.ini (which may load the extension) and with FFI enabled

declare(strict_types=1);

/** the options of php for a process of the WebAssembly package */
const WASM_PHP_OPTIONS = ['-n', '-d', 'ffi.enable=1', '-d', 'memory_limit=-1'];

/** the folder of the package: CSS_WASM_PACKAGE, or css-wasm next to the repository. null when it is not installed */
function wasm_package(): ?string
{
    $package = getenv('CSS_WASM_PACKAGE') ?: dirname(__DIR__, 3) . '/css-wasm';

    if (!is_file("$package/autoload.php")) {
        return null;
    }

    return realpath($package) ?: $package;
}
