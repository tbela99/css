// the description of the GitHub release of a version: its section of CHANGELOG.md, heading included
// usage: node scripts/release-notes.js [version], the version of package.json by default
// fails when the changelog has no section, or an empty section, for the version

import { readFileSync } from "node:fs";

const read = (file) => readFileSync(new URL(`../${file}`, import.meta.url), "utf8");
const version = (process.argv[2] ?? JSON.parse(read("package.json")).version).replace(/^v/, "");
const lines = read("CHANGELOG.md").split(/\r?\n/);

/**
 * the version of a heading: `# v2.7.0`, `## v1.4.8`, `# 1.8.2`
 */
const versionOf = (line) => /^##? v?(\d+\.\d+\.\d+\S*)\s*$/.exec(line)?.[1];
const start = lines.findIndex((line) => versionOf(line) === version);
const end = lines.findIndex((line, index) => index > start && versionOf(line) != null);
const section = start === -1 ? [] : lines.slice(start, end === -1 ? undefined : end);

if (section.slice(1).join("").trim() === "") {
    console.error(`CHANGELOG.md has no changes for the version ${version}: add a section "# v${version}"`);
    process.exit(1);
}

console.log(section.join("\n").trim());
