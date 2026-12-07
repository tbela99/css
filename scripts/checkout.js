/**
 * The checkout of rust-css-parser that the scripts use (record-specs.js, gen-enums.js): a clone of
 * https://github.com/tbela99/rust-css-parser at the tag of the version of the crate that the extension uses
 * (v<version> of the `rust-css-parser = "=<version>"` dependency of src/Cargo.toml: the extension can have a patch
 * release of its own, with the same crate), in .rust-css-parser/ (ignored by git). It is cloned, or moved to the tag,
 * when the version changes.
 *
 * checkout({build: true}) also installs its node modules and builds its N-API bindings (a Rust toolchain is required).
 */

import {execFileSync} from "node:child_process";
import {existsSync, readFileSync, writeFileSync} from "node:fs";
import {dirname, join} from "node:path";
import {fileURLToPath} from "node:url";

const URL = "https://github.com/tbela99/rust-css-parser.git";

export const root = dirname(dirname(fileURLToPath(import.meta.url)));
/** the version of rust-css-parser: the pinned dependency of src/Cargo.toml */
export const version = (() => {
    const match = readFileSync(join(root, "src/Cargo.toml"), "utf8").match(/^rust-css-parser\s*=\s*"=([^"]+)"/m);

    if (match == null) {
        throw new Error('src/Cargo.toml: rust-css-parser is not pinned (rust-css-parser = "=x.y.z")');
    }

    return match[1];
})();

function run(command, args, cwd) {
    console.error(`> ${command} ${args.join(" ")}`);
    execFileSync(command, args, {cwd, stdio: ["ignore", "inherit", "inherit"]});
}

/** the path of the checkout at the tag of the version, with its N-API bindings when build is true */
export function checkout({build = false} = {}) {
    const directory = join(root, ".rust-css-parser");
    const tag = `v${version}`;
    const current = () => JSON.parse(readFileSync(join(directory, "package.json"), "utf8")).version;

    if (!existsSync(join(directory, ".git"))) {
        run("git", ["clone", "--depth", "1", "--branch", tag, URL, directory], root);
    } else if (current() !== version) {
        run("git", ["fetch", "--depth", "1", "origin", "tag", tag], directory);
        run("git", ["checkout", "--force", tag], directory);
    }

    if (build) {
        // the bindings are built once per version
        const marker = join(directory, "extensions/css-parser-napi/dist/.version");

        if (!existsSync(marker) || readFileSync(marker, "utf8") !== version) {
            run("npm", ["install", "--no-audit", "--no-fund"], directory);
            run("sh", ["build-bindings.sh", "napi"], directory);
            writeFileSync(marker, version);
        }
    }

    return directory;
}
