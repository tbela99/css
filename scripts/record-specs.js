/**
 * Port the test suite of the javascript bindings of rust-css-parser (test/specs/code/*.js) to PHP tests (src/tests/run.php): one test class
 * per spec file (src/tests/specs/<Spec>Test.php), one test method per test. The specs run with the javascript bindings;
 * every call of transform(), bundle(), parse() and resolve() made by a passing test, with arguments that PHP can pass (no
 * callback, no object), becomes the same call of the PHP API, with assertions on its result: the code, the errors and
 * the source map that the javascript bindings returned. In PHP, transformSync() and parseSync() are aliases of
 * transform() and parse(): their calls become calls of transform() and parse(), with the results of transform() and
 * parse() of the javascript bindings.
 *
 *   npm run specs
 *
 * The specs are the ones of the checkout of rust-css-parser at the tag of the version of the crate (checkout.js),
 * with its N-API bindings. The files that the calls read are copied to src/tests/specs/files/, with the layout of the
 * checkout: the tests run there (SpecTestCase).
 */

import {cpSync, existsSync, mkdirSync, readFileSync, rmSync, statSync, writeFileSync} from "node:fs";
import {readFile} from "node:fs/promises";
import {createHash} from "node:crypto";
import {createRequire} from "node:module";
import {dirname, join, relative, resolve as resolvePath} from "node:path";
import {pathToFileURL} from "node:url";
import {checkout, root, version} from "./checkout.js";

const repository = checkout({build: true});
const output = join(root, "src/tests/specs");
const tested = JSON.parse(readFileSync(join(repository, "package.json"), "utf8")).version;

if (version !== tested) {
    console.error(`the version of the checkout of rust-css-parser (${tested}) is not the version of src/Cargo.toml (${version})`);
    process.exit(1);
}

const dist = (path) => import(pathToFileURL(join(repository, "extensions/css-parser-napi/dist", path)).href);
const api = await dist("node.js");
const {ColorType, EnumToken, ModuleCaseTransformEnum, ModuleScopeEnumOptions} = await dist("ast/types.js");
const require = createRequire(join(repository, "package.json"));
const {expect, use} = await import(pathToFileURL(require.resolve("chai")).href);
use((await import(pathToFileURL(require.resolve("chai-as-promised")).href)).default);

// the fixtures mirror the checkout: {repository} is src/tests/specs/files, the working directory of the tests
const files = new Set();
// the contents of the files read by the tests: a large argument that is the content of a file is the file
const contents = new Map();
// the limits of the json of an inline source map that has paths of the checkout: it is encoded again by PHP
const BASE64 = "\u0001";
// a test that replaces it reads the responses that it returns: PHP cannot
const nativeFetch = globalThis.fetch;
// a larger value is recorded as its hash
const LIMIT = 4096;

function hash(text) {
    return {$sha256: createHash("sha256").update(text).digest("hex"), length: text.length};
}

/** a large value: its hash, the hash of its JSON when it is not a string */
function compact(value) {
    const text = typeof value === "string" ? value : JSON.stringify(value);

    // an inline source map with the paths of the checkout: PHP computes it
    if (text?.includes(BASE64)) {
        return value;
    }

    return text !== undefined && text.length > LIMIT ? (typeof value === "string" ? hash(text) : {...hash(text), json: true}) : value;
}

/** the value as JSON for PHP, the paths relative to {root}; undefined when PHP cannot pass it */
function portable(value) {
    if (value === null || typeof value === "boolean" || typeof value === "number") {
        return Number.isFinite(value) || typeof value !== "number" ? value : undefined;
    }

    if (typeof value === "string") {
        if (value.length > LIMIT && contents.has(value)) {
            files.add(contents.get(value));
            return {$file: relative(repository, contents.get(value))};
        }

        // the files of the checkout: absolute, or relative to its root (the working directory)
        for (const match of value.matchAll(new RegExp("(?:" + escape(repository) + "/|(?<![\\w/.])(?:\\./)?)((?:test|files)/[^\\s\"'`),;?#]*)", "g"))) {
            files.add(join(repository, match[1]));
        }

        return value
            .replaceAll(repository, "{repository}")
            .replace(/(data:application\/json;charset=utf-8;base64,)([\w+/=]+)/g, (match, prefix, data) => {
                const json = Buffer.from(data, "base64").toString("utf8");

                return json.includes(repository) ? prefix + BASE64 + json.replaceAll(repository, "{repository}") + BASE64 : match;
            });
    }

    if (Array.isArray(value)) {
        const items = value.map(portable);
        return items.includes(undefined) ? undefined : items;
    }

    if (typeof value === "object" && Object.getPrototypeOf(value) === Object.prototype) {
        const entries = [];

        for (const [key, item] of Object.entries(value)) {
            if (item === undefined) {
                continue;
            }

            const converted = portable(item);

            if (converted === undefined) {
                return undefined;
            }

            entries.push([key, converted]);
        }

        return Object.fromEntries(entries);
    }

    return undefined;
}

function escape(text) {
    return text.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
}

/** the errors of a result: the message and the action (drop, ignore) */
function errors(list) {
    return (list ?? []).map((error) => portable({action: error.action, message: error.message}));
}

function sourceMap(map) {
    if (map == null) {
        return null;
    }

    return JSON.parse(typeof map.toJSON === "function" ? JSON.stringify(map.toJSON()) : String(map));
}

/** what the PHP extension must return: the code (transform), the rendered tree (parse), the errors, the source map */
const results = {
    transform: (result) => ({code: compact(portable(result.code)), errors: compact(errors(result.errors)), map: compact(portable(sourceMap(result.map)))}),
    bundle: (result) => results.transform(result),
    parse: (result) => ({code: compact(portable(api.render(result.arena, result.ast).code)), errors: compact(errors(result.errors))}),
    resolve: (result) => portable(result),
};

let current = null;
const skipped = {};

/**
 * the function {name} of the javascript bindings, whose calls are recorded as calls of the PHP function {target}, with
 * the result of {target} of the javascript bindings
 */
function spy(name, target = name) {
    return (...args) => {
        const test = current;
        const result = api[name](...args);

        if (test === null) {
            return result;
        }

        // the place of the call in the test: the results of the calls of transformSync() and parse() come later
        const index = test.calls.push(null) - 1;
        const mocked = globalThis.fetch !== nativeFetch;
        const record = (output) => {
            // trailing undefined arguments are the defaults
            while (args.length > 0 && args[args.length - 1] === undefined) {
                args.pop();
            }

            const portableArgs = mocked ? undefined : portable(args);
            const expected = portableArgs === undefined ? undefined : results[target](output);

            if (portableArgs === undefined || expected === undefined) {
                skipped[name] = (skipped[name] ?? 0) + 1;
            } else {
                test.calls[index] = {function: target, arguments: portableArgs, result: expected};
            }
        };

        if (name === target) {
            return result instanceof Promise ? result.then((output) => (record(output), output)) : (record(result), result);
        }

        // the call of the sync function: the call of the async function gives the result of PHP. it is not made when
        // PHP cannot pass the arguments: the callbacks of the test would run again
        if (portable(args) === undefined) {
            record(undefined);
            return result;
        }

        test.pending.push(api[target](...args).then(record));
        return result;
    };
}

const transform = spy("transform");
const transformSync = spy("transformSync", "transform");
const parse = spy("parse");
const parseSync = spy("parseSync", "parse");
const resolve = spy("resolve");
const bundle = spy("bundle");

// a minimal mocha: the tests of a file, in order
const suites = [];
const tests = [];

function describe(name, body) {
    suites.push(name);
    body();
    suites.pop();
}

function it(name, body) {
    tests.push({suite: [...suites], name, body});
}

const load = async (path) => {
    if (/^(https?:)?\/\//.test(path)) {
        return fetch(path).then((response) => response.text());
    }

    const content = await readFile(path, {encoding: "utf-8"});
    contents.set(content, resolvePath(repository, path));

    return content;
};
const specs = await import(pathToFileURL(join(repository, "test/specs/code/index.js")).href);
// the spec files of the modules of index.js
const sources = Object.fromEntries([...readFileSync(join(repository, "test/specs/code/index.js"), "utf8")
    .matchAll(/export \* as (\w+) from ['"]\.\/(.+?)['"]/g)].map(([, name, file]) => [name, file]));

/** a PHP literal: the paths of the checkout relative to the fixtures (self::FILES) */
function php(value, indent = "") {
    if (value === null || value === undefined) {
        return "null";
    }

    if (typeof value === "boolean") {
        return String(value);
    }

    if (typeof value === "number") {
        return Object.is(value, -0) ? "-0.0" : String(value);
    }

    if (typeof value === "string") {
        // a carriage return is written "\r": git normalizes the line endings of the files (.gitattributes)
        const quote = (text) => text.split("\r").map((part) => "'" + part.replace(/\\/g, "\\\\").replace(/'/g, "\\'") + "'").join(' . "\\r" . ');
        const expression = (text) => text.split("{repository}").flatMap((part, index) => [...(index > 0 ? ["self::FILES"] : []), ...(part === "" ? [] : [quote(part)])]);
        // the odd parts are the json of inline source maps
        const pieces = value.split(BASE64).flatMap((part, index) => index % 2 === 0 ? expression(part) : [`base64_encode(${expression(part).join(" . ")})`]);

        return pieces.length === 0 ? "''" : pieces.join(" . ");
    }

    if (value.$file !== undefined && Object.keys(value).length === 1) {
        return `self::file(${php(value.$file)})`;
    }

    const list = Array.isArray(value);
    const items = Object.entries(value).map(([key, item]) => (list ? "" : php(key) + " => ") + php(item, indent + "    "));
    const inline = "[" + items.join(", ") + "]";

    if (items.length === 0 || (inline.length <= 100 && !inline.includes("\n"))) {
        return inline;
    }

    return "[\n" + items.map((item) => indent + "    " + item + ",\n").join("") + indent + "]";
}

/** an identifier from the words of a text */
function identifier(text) {
    const words = text.normalize("NFKD").replace(/[^A-Za-z0-9]+/g, " ").trim().split(" ").filter(Boolean);

    return words.map((word) => word[0].toUpperCase() + word.slice(1)).join("");
}

/** the PHP statements of a recorded call */
function statements(call) {
    const indent = "        ";
    const args = call.arguments.map((arg) => php(arg, indent)).join(", ");

    if (call.function === "resolve") {
        return [`self::assertSame(${php(call.result, indent)}, resolve(${args}));`];
    }

    const lines = [`$result = ${call.function}(${args});`];
    const code = call.function === "parse" ? "render($result->arena, $result->ast)->code" : "$result->code";

    lines.push(`self::assertOutput(${php(call.result.code, indent)}, ${code});`);
    lines.push(`self::assertOutput(${php(call.result.errors, indent)}, self::errors($result));`);

    if (call.result.map != null) {
        lines.push(`self::assertOutput(${php(call.result.map, indent)}, self::map($result));`);
    }

    return lines;
}

/** the test class of a spec file */
function testClass(module, cases) {
    const name = identifier(module) + "Test";
    const used = new Set();
    let methods = "";

    for (const test of cases) {
        const title = [...test.suite, test.name].join(" › ");
        let method = "test" + identifier(title);

        for (let i = 2; used.has(method.toLowerCase()); i++) {
            method = "test" + identifier(title) + i;
        }

        used.add(method.toLowerCase());
        methods += `
    #[TestDox(${php(title)})]
    public function ${method}(): void
    {
${test.calls.flatMap(statements).map((line) => "        " + line).join("\n")}
    }
`;
    }

    return `<?php
// generated by scripts/record-specs.js from test/specs/code/${sources[module]} of rust-css-parser ${version}: do not edit

declare(strict_types=1);

namespace TBela\\CSS\\Tests\\Specs;

use TBela\\CSS\\Tests\\SpecTestCase;
use TBela\\CSS\\Tests\\TestDox;

use function TBela\\CSS\\bundle;
use function TBela\\CSS\\parse;
use function TBela\\CSS\\render;
use function TBela\\CSS\\resolve;
use function TBela\\CSS\\transform;

final class ${name} extends SpecTestCase
{${methods}}
`;
}

rmSync(output, {recursive: true, force: true});
mkdirSync(output, {recursive: true});

let passed = 0;
let failed = 0;
let recorded = 0;
let classes = 0;
let methods = 0;

for (const [module, spec] of Object.entries(specs)) {
    tests.length = 0;
    spec.run(describe, expect, it, transform, parse, api.render, dirname, load, resolve, ColorType, EnumToken,
        ModuleCaseTransformEnum, ModuleScopeEnumOptions, transformSync, parseSync, bundle);

    const cases = [];

    for (const test of tests) {
        current = {suite: test.suite, name: test.name, calls: [], pending: []};
        const context = current;

        try {
            // the tests run in the test directory, like mocha
            process.chdir(repository);
            await (test.body.length > 0 ? new Promise((done, fail) => test.body((error) => error ? fail(error) : done())) : test.body());
            await Promise.all(context.pending);
            context.calls = context.calls.filter((call) => call !== null);
            passed++;

            if (context.calls.length > 0) {
                cases.push(context);
                recorded += context.calls.length;
            }
        } catch (error) {
            failed++;
            console.error(`skip (fails in javascript): ${module} › ${[...test.suite, test.name].join(" › ")}: ${String(error.message).split("\n")[0]}`);
        } finally {
            current = null;
        }
    }

    if (cases.length > 0) {
        writeFileSync(join(output, `${identifier(module)}Test.php`), testClass(module, cases));
        classes++;
        methods += cases.length;
    }
}

// the files read by the recorded calls, and the stylesheets they import
const copied = new Set();
const pending = [...files];

while (pending.length > 0) {
    const file = pending.pop();

    if (copied.has(file) || !file.startsWith(repository + "/") || !existsSync(file)) {
        continue;
    }

    copied.add(file);
    const target = join(output, "files", relative(repository, file));

    if (statSync(file).isDirectory()) {
        mkdirSync(target, {recursive: true});
        continue;
    }

    mkdirSync(dirname(target), {recursive: true});
    cpSync(file, target);

    if (/\.css$/.test(file)) {
        for (const [, url] of readFileSync(file, "utf8").matchAll(/@import\s+(?:url\()?\s*["']?([^"')\s;]+)/g)) {
            if (!/^([a-z]+:)?\/\//i.test(url)) {
                pending.push(resolvePath(dirname(file), url.replace(/[?#].*$/, "")));
            }
        }
    }
}

console.log(`${passed} passing, ${failed} failing tests in javascript: ${methods} tests (${recorded} calls) in ${classes} classes in src/tests/specs/, calls not ported (callbacks, objects): ${JSON.stringify(skipped)}`);
