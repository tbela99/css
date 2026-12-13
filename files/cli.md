---
title: Command line
---

# Command line

The repository provides a command line tool, [cli/css-parser](https://github.com/tbela99/css/blob/master/cli/css-parser)
(`cli/css-parser.bat` on Windows). It runs `transform()` on files, urls, the standard input or css given on the command
line, and requires the extension (see [Getting started](./getting-started.md#installation)).

```shell
git clone https://github.com/tbela99/css.git
php css/cli/css-parser --help
```

Without the extension in php.ini, load it for the command:
`php -d extension=/path/to/css_parser.so css/cli/css-parser ...`.

## Options

```cli-help
usage: css-parser [options] [--] [file|url|css ...]

transform the css of files, urls, the standard input or the command line with the css_parser extension

options:
  -f, --file=<path>              the input file or url (also given as an argument), - for the standard input
  -i, --input=<css>              the css to transform (also given as an argument)
  -o, --output=<path>            the output file, the standard output by default
  -b, --beautify                 pretty print the css
  -c, --minify                   minify the css (the default), --no-minify to disable
  -m, --resolve-import           inline the @import rules
  -s, --sourcemap                write the source map to <output>.map, --sourcemap=inline to embed it in the css
  -t, --convert-color=<type>     convert the colors to a color type: hex, rgb, rgba, hsl, hsla, hwb, cmyk, device-cmyk,
                                 srgb, srgb-linear, display-p3, display-p3-linear, a98-rgb, prophoto-rgb, rec2020, xyz,
                                 xyz-d65, xyz-d50, lab, lch, oklab, oklch, rec2100-pq, rec2100-hlg, rec2100-linear,
                                 jzazbz, jzczhz, ictcp. true (the default) renders the shortest form, false keeps the
                                 colors as written
  -F, --features=<flags>         the features: a number, or flags of TBela\CSS\Features joined with |
                                 (DEFAULT|REMOVE_PREFIXES)
  -p, --remove-prefix            remove the vendor prefixes
  -C, --remove-comments          remove the comments
  -L, --preserve-license         keep the license comments (/*! ... */)
  -S, --remove-charset           remove @charset
  -E, --remove-empty             remove the empty rules (the default), --no-remove-empty to keep them
  -u, --compute-shorthand        compute the shorthand properties (the default)
  -G, --expand-nesting-rules     flatten the nested rules
  -M, --module                   process the css as a css module (true, or a json object of the module options)
  -V, --validation               validate the css (true, false, or a ValidationLevel value)
  -a, --ast                      print the AST as JSON instead of the css
  -x, --stats                    print the statistics to the standard error
  -q, --quiet                    do not print the errors of the css
  -e, --strict                   exit with the status 2 when the css has errors
  -v, --version                  print the version
  -h, --help                     print this help

any other option of transform() is given as a kebab-case flag: --compute-shorthand=false, --merge-rules=2,
--preserve-declarations=width, --lenient, --indent='  '
a value is read as a boolean (true, false), a number, json ({...}, [...]) or a string. --no-<flag> is <flag>=false.
an argument that is not a file or an url is css.

examples:
  css-parser style.css -o style.min.css -s
  css-parser -b --convert-color=hex https://example.com/style.css
  cat style.css | css-parser --remove-prefix
  css-parser '.a { color: rgb(255 0 0) }' -t hex
```

The options are the options of [transform()](./usage.md#transform), in kebab-case: `--remove-prefix` adds
`Features::REMOVE_PREFIXES` to the `features` option, `--no-remove-empty` removes `Features::REMOVE_EMPTY_RULES`, `--merge-rules=2` is `['mergeRules' => 2]`, `--no-minify` is `['minify' => false]` and
`--module='{"pattern": "[local]_[hash:5]"}'` is `['module' => ['pattern' => '[local]_[hash:5]']]`.

The features are set with `--features` (`-F`): a number, or flag names separated with `|`, see
[Features](./usage.md#features). The feature flags (`--remove-prefix`, `--no-remove-empty`, `--expand-nesting-rules`, ...)
are applied to it, or to `Features::DEFAULT` when it is not given. They are converted before the css is transformed:
the deprecated boolean options they stand for are never passed to `transform()`, so no deprecation warning is printed.

```shell
  css-parser style.css --features='DEFAULT|REMOVE_PREFIXES|EXPAND_NESTING_RULES'
  css-parser style.css --remove-prefix --expand-nesting-rules
```

The errors of the css are printed to the standard error, the exit status is `0` unless `--strict` is given. An invalid
option, a missing file or a file that cannot be loaded exit with the status `1`.

## Examples

Minify inline css:

```shell
$ cli/css-parser 'a, div {display:none} b {}'
a,div{display:none}
```

Pretty print:

```shell
$ cli/css-parser 'a, div {display:none} b {}' -b
a,div {
 display: none
}
```

Minify a file, inline its `@import` rules, and write the css and its source map:

```shell
$ cli/css-parser -m styles/main.css -o dist/main.min.css -s
```

Read the standard input, remove the vendor prefixes and convert the colors to `oklch()`:

```shell
$ cat styles.css | cli/css-parser -p -t oklch > styles.min.css
```

Print the AST as JSON:

```shell
$ cli/css-parser -a '.a { color: red }'
```

Use it in a build: fail when the css has errors.

```shell
$ cli/css-parser --validation --strict styles.css -o styles.min.css || exit 1
```
