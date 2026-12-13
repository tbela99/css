<?php
/**
 * The WebAssembly build of the parser (@tbela99/rust-css-parser-wasm) in PHP, without the css_parser extension: the
 * module runs in wasmtime (https://wasmtime.dev), loaded through FFI.
 *
 * Requirements:
 * - the FFI extension, enabled (ffi.enable=true, or preload: see https://www.php.net/manual/en/ffi.configuration.php)
 * - the C API of wasmtime: libwasmtime.so, libwasmtime.dylib or wasmtime.dll, from the *-c-api archives of
 *   https://github.com/bytecodealliance/wasmtime/releases
 * - css_parser.wasm, from the dist/ folder of the npm package: npm install @tbela99/rust-css-parser-wasm
 *
 * The struct layouts are the ones of wasmtime 48 (64-bit platforms).
 *
 * Usage:
 *
 *     $parser = new CssParserWasm('/path/to/libwasmtime.dylib', '/path/to/css_parser.wasm');
 *     // or, with the compiled module in a cache file: compiled once, then loaded (a few ms instead of ~0.5 s)
 *     $parser = new CssParserWasm('/path/to/libwasmtime.dylib', '/path/to/css_parser.wasm', '/path/to/css_parser.cwasm');
 *     $result = $parser->transform('.a { color: #ff0000; }', ['beautify' => true]);
 *
 *     echo $result['code'];
 */

declare(strict_types=1);

final class CssParserWasm
{
    private const CDEF = <<<'C'
typedef struct wasm_engine_t wasm_engine_t;
typedef struct wasmtime_store wasmtime_store_t;
typedef struct wasmtime_context wasmtime_context_t;
typedef struct wasmtime_module wasmtime_module_t;
typedef struct wasmtime_linker wasmtime_linker_t;
typedef struct wasmtime_error wasmtime_error_t;
typedef struct wasmtime_caller wasmtime_caller_t;
typedef struct wasm_trap_t wasm_trap_t;
typedef struct wasm_valtype_t wasm_valtype_t;
typedef struct wasm_functype_t wasm_functype_t;
typedef struct { size_t size; char *data; } wasm_byte_vec_t;
typedef struct { size_t size; wasm_valtype_t **data; } wasm_valtype_vec_t;
typedef struct { uint64_t store_id; void *p; } wasmtime_func_t;
typedef struct { uint64_t store_id; uint32_t p1; uint32_t pad1; uint32_t p2; uint32_t pad2; } wasmtime_memory_t;
typedef struct { uint64_t store_id; size_t p; } wasmtime_instance_t;
typedef struct { uint8_t kind; union { wasmtime_func_t func; wasmtime_memory_t memory; uint8_t raw[24]; } of; } wasmtime_extern_t;
typedef struct { uint8_t kind; union { int32_t i32; int64_t i64; float f32; double f64; uint8_t raw[24]; } of; } wasmtime_val_t;
typedef wasm_trap_t *(*wasmtime_func_callback_t)(void *env, wasmtime_caller_t *caller, const wasmtime_val_t *args, size_t nargs, wasmtime_val_t *results, size_t nresults);

wasm_engine_t *wasm_engine_new(void);
wasmtime_store_t *wasmtime_store_new(wasm_engine_t *engine, void *data, void (*finalizer)(void *));
wasmtime_context_t *wasmtime_store_context(wasmtime_store_t *store);
// const char *: FFI passes the bytes of a PHP string to a char pointer, without a copy
wasmtime_error_t *wasmtime_module_new(wasm_engine_t *engine, const char *wasm, size_t len, wasmtime_module_t **ret);
wasmtime_linker_t *wasmtime_linker_new(wasm_engine_t *engine);
wasmtime_error_t *wasmtime_linker_define_func(wasmtime_linker_t *linker, const char *module, size_t module_len, const char *name, size_t name_len, const wasm_functype_t *ty, wasmtime_func_callback_t cb, void *data, void (*finalizer)(void *));
wasmtime_error_t *wasmtime_linker_instantiate(const wasmtime_linker_t *linker, wasmtime_context_t *store, const wasmtime_module_t *module, wasmtime_instance_t *instance, wasm_trap_t **trap);
bool wasmtime_instance_export_get(wasmtime_context_t *store, const wasmtime_instance_t *instance, const char *name, size_t name_len, wasmtime_extern_t *item);
wasmtime_error_t *wasmtime_func_call(wasmtime_context_t *store, const wasmtime_func_t *func, const wasmtime_val_t *args, size_t nargs, wasmtime_val_t *results, size_t nresults, wasm_trap_t **trap);
uint8_t *wasmtime_memory_data(const wasmtime_context_t *store, const wasmtime_memory_t *memory);
wasm_valtype_t *wasm_valtype_new(uint8_t kind);
void wasm_valtype_vec_new(wasm_valtype_vec_t *out, size_t size, wasm_valtype_t *const data[]);
void wasm_valtype_vec_new_empty(wasm_valtype_vec_t *out);
wasm_functype_t *wasm_functype_new(wasm_valtype_vec_t *params, wasm_valtype_vec_t *results);
wasmtime_error_t *wasmtime_module_serialize(const wasmtime_module_t *module, wasm_byte_vec_t *ret);
wasmtime_error_t *wasmtime_module_deserialize_file(wasm_engine_t *engine, const char *path, wasmtime_module_t **ret);
void wasmtime_error_message(const wasmtime_error_t *error, wasm_byte_vec_t *message);
void wasmtime_error_delete(wasmtime_error_t *error);
void wasm_trap_message(const wasm_trap_t *trap, wasm_byte_vec_t *message);
void wasm_trap_delete(wasm_trap_t *trap);
void wasm_byte_vec_delete(wasm_byte_vec_t *vec);
C;

    private const I32 = 0;
    private const F64 = 3;

    private FFI $ffi;
    private FFI\CData $context;
    private FFI\CData $memory;
    /** @var array<string, FFI\CData> the functions exported by the module */
    private array $exports = [];
    /** the callbacks given to wasmtime: kept alive as long as the module */
    private array $callbacks = [];
    /** the offset of the response of the last call in the linear memory */
    private int $response = 0;

    /**
     * @param string $library the C API of wasmtime
     * @param string $wasm css_parser.wasm
     * @param string|null $cache a file for the compiled module (machine code: in a directory that only this application
     * can write). Compiling the module takes ~0.5 s: with a cache file, it is compiled once and loaded afterwards. A
     * file compiled by another version of wasmtime is compiled again
     */
    public function __construct(string $library, string $wasm, ?string $cache = null)
    {
        // composer checks that the FFI extension is installed (ext-ffi), not its settings: ffi.enable is checked here.
        // "preload" enables FFI in the CLI and in the preloaded scripts only
        if (!extension_loaded('ffi')) {
            throw new RuntimeException('the FFI extension is not loaded');
        }

        $enable = strtolower((string) ini_get('ffi.enable'));

        if (!in_array($enable, ['1', 'true', 'on', 'yes'], true) && !($enable === 'preload' && PHP_SAPI === 'cli')) {
            throw new RuntimeException("FFI is disabled (ffi.enable=$enable): set ffi.enable=true in php.ini");
        }

        $this->ffi = FFI::cdef(self::CDEF, $library);
        $ffi = $this->ffi;

        $engine = $ffi->wasm_engine_new();
        $store = $ffi->wasmtime_store_new($engine, null, null);
        $this->context = $ffi->wasmtime_store_context($store);

        $module = $ffi->new('wasmtime_module_t*');

        $error = $cache !== null && is_file($cache) ? $ffi->wasmtime_module_deserialize_file($engine, $cache, FFI::addr($module)) : false;

        if ($error !== null) {
            // no cache file, or a file that cannot be loaded (another version of wasmtime): the module is compiled
            if ($error instanceof FFI\CData) {
                $ffi->wasmtime_error_delete($error);
            }

            $bytes = file_get_contents($wasm);
            $this->check($ffi->wasmtime_module_new($engine, $bytes, strlen($bytes), FFI::addr($module)));

            if ($cache !== null) {
                $compiled = $ffi->new('wasm_byte_vec_t');
                $this->check($ffi->wasmtime_module_serialize($module, FFI::addr($compiled)));
                // written to a temporary file, then renamed: the other processes never read a partial file
                $temporary = $cache . '.' . getmypid() . '.tmp';
                file_put_contents($temporary, FFI::string($compiled->data, $compiled->size));
                rename($temporary, $cache);
                $ffi->wasm_byte_vec_delete(FFI::addr($compiled));
            }
        }

        // the functions imported by the module: the clock (css_now) and the javascript callbacks (css_host: visitors,
        // loaders, ..., not supported here)
        $linker = $ffi->wasmtime_linker_new($engine);
        $this->define($linker, 'css_now', [], [self::F64], function ($env, $caller, $args, $nargs, $results) {
            $results[0]->kind = self::F64;
            $results[0]->of->f64 = hrtime(true) / 1e6;

            return null;
        });
        $this->define($linker, 'css_host', [self::I32], [self::I32], function ($env, $caller, $args, $nargs, $results) {
            $results[0]->kind = self::I32;
            $results[0]->of->i32 = 0;

            return null;
        });

        $instance = $ffi->new('wasmtime_instance_t');
        $trap = $ffi->new('wasm_trap_t*');
        $this->check($ffi->wasmtime_linker_instantiate($linker, $this->context, $module, FFI::addr($instance), FFI::addr($trap)), $trap);

        $item = $ffi->new('wasmtime_extern_t');

        foreach (['memory', 'css_buffer', 'css_call', 'css_output_take', 'css_output_ptr', 'css_output_free'] as $name) {
            if (!$ffi->wasmtime_instance_export_get($this->context, FFI::addr($instance), $name, strlen($name), FFI::addr($item))) {
                throw new RuntimeException("$wasm does not export $name");
            }

            if ($name === 'memory') {
                $this->memory = $ffi->new('wasmtime_memory_t');
                FFI::memcpy($this->memory, $item->of->memory, FFI::sizeof($this->memory));
            } else {
                $this->exports[$name] = $ffi->new('wasmtime_func_t');
                FFI::memcpy($this->exports[$name], $item->of->func, FFI::sizeof($this->exports[$name]));
            }
        }
    }

    /**
     * parse, minify and render a stylesheet: transformSync() of the javascript package. The options are the ones of
     * the javascript API (and of TBela\CSS\transform()), without the callbacks. Returns code, errors and stats
     *
     * @return array{code: string, errors: array, stats: array}
     */
    public function transform(string $css, array $options = []): array
    {
        // the defaults of transformSync()
        if (empty($options['fastMode'])) {
            $options['minify'] ??= true;
        }

        $options['removeEmpty'] ??= true;
        $options['removeCharset'] ??= true;
        $options['cwd'] ??= getcwd();

        $result = $this->call('transformSync', $css, $options);

        // the AST is not used: its arena is released
        foreach ($this->arenas($result) as $handle) {
            $this->call('freeArena', $handle);
        }

        return [
            // the rendered code: an output buffer of the module
            'code' => $result['render']['write'] ?? '',
            'errors' => array_merge($result['parse']['errors'] ?? [], $result['render']['errors'] ?? []),
            'stats' => $result['stats'] ?? [],
        ];
    }

    /**
     * call a function of the module: [method, ...arguments] is encoded in the exchange buffer. The copies: the strings
     * are written once, from the PHP strings to the linear memory, and read once, from the linear memory to PHP strings
     */
    private function call(string $method, mixed ...$args): mixed
    {
        // the request: a list of chunks, the PHP strings themselves (no copy) and their headers
        $chunks = [];
        $length = $this->encode([$method, ...$args], $chunks);
        $address = $this->data() + $this->invoke('css_buffer', $length);

        foreach ($chunks as $chunk) {
            FFI::memcpy($address, $chunk, strlen($chunk));
            $address += strlen($chunk);
        }

        $length = $this->invoke('css_call', $length);
        // the result is decoded in the linear memory: the address of the buffer is read again after a call, the memory
        // may have grown
        $this->response = $this->invoke('css_buffer', $length);
        $position = 0;
        $result = $this->decode($position);

        if ($result instanceof RuntimeException) {
            throw $result;
        }

        return $result;
    }

    /**
     * encode a value in chunks, return their length: the binary format of the bindings (rust-css-parser,
     * src/bindings/value.rs)
     *
     * @param list<string> $chunks
     */
    private function encode(mixed $value, array &$chunks): int
    {
        if (is_string($value)) {
            $chunks[] = "\x05" . pack('V', strlen($value));
            $chunks[] = $value;

            return 5 + strlen($value);
        }

        if (is_array($value)) {
            $list = array_is_list($value);
            $chunks[] = ($list ? "\x07" : "\x08") . pack('V', count($value));
            $length = 5;

            foreach ($value as $key => $item) {
                if (!$list) {
                    $key = (string) $key;
                    $chunks[] = pack('V', strlen($key)) . $key;
                    $length += 4 + strlen($key);
                }

                $length += $this->encode($item, $chunks);
            }

            return $length;
        }

        $chunks[] = match (true) {
            $value === null => "\x01",
            $value === false => "\x02",
            $value === true => "\x03",
            is_int($value), is_float($value) => "\x04" . pack('e', (float) $value),
            default => throw new InvalidArgumentException('unsupported value: ' . get_debug_type($value)),
        };

        return strlen(end($chunks));
    }

    /** read bytes of the response, in the linear memory */
    private function read(int &$position, int $length): string
    {
        $value = FFI::string($this->data() + $this->response + $position, $length);
        $position += $length;

        return $value;
    }

    /** decode a value of the response */
    private function decode(int &$position): mixed
    {
        // not arrow functions: they would capture a copy of the position
        $u32 = function () use (&$position): int {
            return unpack('V', $this->read($position, 4))[1];
        };
        $string = function () use (&$position, $u32): string {
            return $this->read($position, $u32());
        };

        $tag = ord($this->read($position, 1));

        switch ($tag) {
            case 0:
            case 1:
                return null;
            case 2:
                return false;
            case 3:
                return true;
            case 4:
                return unpack('e', $this->read($position, 8))[1];
            case 5:
            case 6:
                return $string();
            case 7:
                $count = $u32();
                $result = [];

                for ($i = 0; $i < $count; $i++) {
                    $result[] = $this->decode($position);
                }

                return $result;
            case 8:
                $count = $u32();
                $result = [];

                for ($i = 0; $i < $count; $i++) {
                    $key = $string();
                    $result[$key] = $this->decode($position);
                }

                return $result;
            case 9:
                $u32();
                $string();

                return null;
            case 10:
                return ['arena' => $u32()];
            case 11:
                return ['arena' => $u32(), 'node' => $u32()];
            case 12:
                return ['promise' => $u32()];
            case 13:
                return new RuntimeException($string());
            case 14:
                // a buffer of the module (the rendered code): its content, copied once, then released. the buffer
                // can be larger than its content
                $id = $u32();
                $length = $u32();
                $this->invoke('css_output_take', $id);
                $value = FFI::string($this->data() + $this->invoke('css_output_ptr'), $length);
                $this->invoke('css_output_free');

                return $value;
        }

        throw new UnexpectedValueException("invalid value tag $tag");
    }

    /** the handles of the arenas of a result */
    private function arenas(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        if (isset($value['arena']) && is_int($value['arena']) && count($value) <= 2) {
            return [$value['arena']];
        }

        return array_values(array_unique(array_merge([], ...array_map($this->arenas(...), array_values($value)))));
    }

    /** call an exported function with i32 arguments, return its i32 result (or null) */
    private function invoke(string $name, int ...$args): ?int
    {
        $ffi = $this->ffi;
        $params = $ffi->new('wasmtime_val_t[' . max(1, count($args)) . ']');
        $results = $ffi->new('wasmtime_val_t[1]');

        foreach ($args as $i => $arg) {
            $params[$i]->kind = self::I32;
            $params[$i]->of->i32 = $arg;
        }

        $trap = $ffi->new('wasm_trap_t*');
        $nresults = in_array($name, ['css_output_free'], true) ? 0 : 1;

        $this->check($ffi->wasmtime_func_call($this->context, FFI::addr($this->exports[$name]), $params, count($args), $results, $nresults, FFI::addr($trap)), $trap);

        // the pointers and the lengths are unsigned
        return $nresults === 0 ? null : $results[0]->of->i32 & 0xFFFFFFFF;
    }

    /** the address of the linear memory */
    private function data(): FFI\CData
    {
        return $this->ffi->wasmtime_memory_data($this->context, FFI::addr($this->memory));
    }

    private function define(FFI\CData $linker, string $name, array $params, array $results, Closure $callback): void
    {
        $ffi = $this->ffi;
        $types = function (array $kinds) use ($ffi): FFI\CData {
            $vec = $ffi->new('wasm_valtype_vec_t');

            if ($kinds === []) {
                $ffi->wasm_valtype_vec_new_empty(FFI::addr($vec));
            } else {
                $data = $ffi->new('wasm_valtype_t*[' . count($kinds) . ']');

                foreach ($kinds as $i => $kind) {
                    $data[$i] = $ffi->wasm_valtype_new($kind);
                }

                $ffi->wasm_valtype_vec_new(FFI::addr($vec), count($kinds), $data);
            }

            return $vec;
        };

        $paramTypes = $types($params);
        $resultTypes = $types($results);
        $type = $ffi->wasm_functype_new(FFI::addr($paramTypes), FFI::addr($resultTypes));
        $this->callbacks[] = $callback;
        $this->check($ffi->wasmtime_linker_define_func($linker, 'env', 3, $name, strlen($name), $type, $callback, null, null));
    }

    private function check(?FFI\CData $error, ?FFI\CData $trap = null): void
    {
        $message = $this->ffi->new('wasm_byte_vec_t');

        if ($error !== null) {
            $this->ffi->wasmtime_error_message($error, FFI::addr($message));
        } elseif ($trap !== null && !FFI::isNull($trap)) {
            $this->ffi->wasm_trap_message($trap, FFI::addr($message));
        } else {
            return;
        }

        $text = FFI::string($message->data, $message->size);
        $this->ffi->wasm_byte_vec_delete(FFI::addr($message));

        throw new RuntimeException($text);
    }
}
