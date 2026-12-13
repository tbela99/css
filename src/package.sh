#!/bin/sh
# package the PHP extension for PIE: sh src/package.sh <library> <output directory>
#
# the archive is named by the convention of the pre-packaged binaries of PIE (the php, the architecture, the os, the C
# library and the thread safety of the PHP that runs the script):
#   php_css_parser-<tag>_php<major.minor>-<arch>-<os>-<libc>-<nts|zts>.zip, with css_parser.so
# on windows (git bash), the convention of the windows binaries of PIE:
#   php_css_parser-<tag>-<major.minor>-<nts|ts>-<compiler>-<arch>.zip, with the dll of the same name. the compiler
#   (vs16, vs17) is the one of `PHP Extension Build` in `php -i`
set -eu

library=$1
output=$2
root=$(cd "$(dirname "$0")/.." && pwd)

# PIE names the archives with the version of the package on Packagist, which is the git tag: v<version> (release.yml
# tags the release v<version>). an archive named with the version alone (2.4.1) is not found by PIE (v2.4.1)
version=v$(php -r 'echo json_decode(file_get_contents($argv[1]), true)["version"];' "$root/package.json")
php_version=$(php -r 'echo PHP_MAJOR_VERSION, ".", PHP_MINOR_VERSION;')
ts=$(php -r 'echo PHP_ZTS ? "zts" : "nts";')

case "$(uname -m)" in
    x86_64 | amd64) arch=x86_64 ;;
    aarch64 | arm64) arch=arm64 ;;
    *) echo "unsupported architecture: $(uname -m)" >&2; exit 1 ;;
esac

case "$(uname -s)" in
    Linux)
        os=linux
        if ldd --version 2>&1 | grep -qi musl; then libc=musl; else libc=glibc; fi
        ;;
    Darwin)
        os=darwin
        libc=bsdlibc
        ;;
    MINGW* | MSYS* | CYGWIN*)
        os=windows
        ;;
    *) echo "unsupported os: $(uname -s)" >&2; exit 1 ;;
esac

work=$(mktemp -d)
mkdir -p "$output"
output=$(cd "$output" && pwd)

if [ "$os" = windows ]; then
    # API20240924,NTS,VS17 -> vs17
    compiler=$(php -i | sed -n 's/^PHP Extension Build => .*,//p' | tr -d '\r' | tr '[:upper:]' '[:lower:]')
    if [ -z "$compiler" ]; then
        echo "the compiler of PHP is unknown (PHP Extension Build in php -i)" >&2
        exit 1
    fi
    if [ "$ts" = zts ]; then ts=ts; fi
    name="php_css_parser-${version}-${php_version}-${ts}-${compiler}-${arch}"
    cp "$library" "$work/$name.dll"
    (cd "$work" && 7z a -tzip -bso0 "$output/$name.zip" "$name.dll")
else
    name="php_css_parser-${version}_php${php_version}-${arch}-${os}-${libc}-${ts}"
    cp "$library" "$work/css_parser.so"
    (cd "$work" && zip -q "$output/$name.zip" css_parser.so)
fi

rm -rf "$work"

echo "$output/$name.zip"
