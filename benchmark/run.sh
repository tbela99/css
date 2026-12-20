#!/bin/sh
# run scripts of the benchmark with the extension built in the repository (src/target/release), or with the one of php.ini
# when it is not built
#
#   sh benchmark/run.sh compute-sizes bench generate-report
#   sh benchmark/run.sh bench-api --wasm=../css-wasm      (the options after the names are given to the last script)
set -e

directory=$(cd "$(dirname "$0")" && pwd)
options=""

for library in "$directory"/../src/target/release/libcss_parser.so "$directory"/../src/target/release/libcss_parser.dylib; do
  if [ -f "$library" ]; then
    # an extension that php.ini loads would be used instead of this one: php.ini is ignored
    if php -r 'exit(extension_loaded("css_parser") ? 0 : 1);'; then options="-n"; fi
    options="$options -d extension=$library"
    break
  fi
done

scripts=""

while [ $# -gt 0 ] && [ -f "$directory/src/$1.php" ]; do
  scripts="$scripts $1"
  shift
done

if [ -z "$scripts" ]; then
  echo "usage: $0 script... [options of the last script]" >&2
  exit 1
fi

# bench-api has no dependency
if [ "$scripts" != " bench-api" ]; then
  composer --working-dir="$directory" install --no-interaction --no-progress --ignore-platform-req=ext-css_parser
fi

for script in $scripts; do
  if [ "$script" = "${scripts##* }" ]; then
    php $options "$directory/src/$script.php" "$@"
  else
    php $options "$directory/src/$script.php"
  fi
done
