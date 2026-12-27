# Changelog

The changes of the PHP extension: bindings, packaging and command line. The changes of the parser itself are in the
changelog of [@tbela99/css-parser](https://github.com/tbela99/css-parser/blob/master/CHANGELOG.md): the extension
follows its versions.

# v2.7.0

## Breaking

- [x] features: `Features::INLINE_CUSTOM_MEDIA` is enabled by default (`Features::DEFAULT` is 48864): the `@custom-media` queries used by the `@media` rules are replaced with their definition. `Features::DEFAULT & ~Features::INLINE_CUSTOM_MEDIA` keeps them

## Feature

- [x] rust-css-parser 2.7.0: the media query features are validated, the names of the declarations, the at-rules and the identifiers are case-insensitive and normalized, the escape sequences of the names, the values, the selectors and the preludes are decoded, @webref/css 8.8.4
- [x] enums: `StringFlag::UnquotedFontFamily`, `StringFlag::SpecialDeclaration` and `StringFlag::Comment`
- [x] arena: `normalizeNameId()` and `atRuleNameId()`: the ids of the decoded names and of the canonical names of the at-rules
- [x] benchmark: `npm run large` compares the minifiers on the large files (`larger.css.txt`, `full.css.txt`), in the Large files tab of the report

## Fix

- [x] windows: the paths keep their drive (`C:`): the imports, the files of `appendFile()` and the source maps of another drive than the one of the working directory were not found

# v2.6.0

## Breaking

- [x] `minify()` returns `['ast' => id, 'errors' => [...]]` instead of the id of the node

# Performance

- [x] address walkers and visitors performance issue

## Feature

- [x] `bundle()` merges files into one stylesheet, with their imports resolved
- [x] inputs: `input` and `file` accept lists, merged into one stylesheet
- [x] arena: `appendText()` and `appendFile()` parse css and append it to the stylesheet
- [x] arena: `walk()` accepts options (`filter`, `reverse`, `children`, `attributes`)
- [x] imports: `CircularImportException` is thrown when a file imports a file that is being imported, `getFiles()` is the chain of imports
- [x] features: `Features::INLINE_CUSTOM_MEDIA`. `Features::IF_SYNTAX` is renamed `Features::EXPAND_IF_SYNTAX` and `Features::HDR_COLORS` is renamed `Features::LOWER_HDR_COLORS`
- [x] cli: `--hdr-color-type`, and the help lists the color types and the features

# v2.5.0

## Breaking

- [x] `parseString()` returns `['arena' => AstArena, 'tokens' => int[], 'errors' => [...]]` instead of the ids of the tokens. the arena can be `null`

## Feature

- [x] `parseDeclarations()` takes the arena first: `parseDeclarations($arena, $declaration)`. the previous order is accepted
- [x] features: the `features` option (`Features`) replaces the boolean options of the features
- [x] colors: the HDR color types of `ColorType`, `hdr1ColorDistance()` and `isHDR1ColorClose()`
- [x] cli: `--features`. `--convert-color` lists the color types it accepts

## Fix

- [x] packaging: PIE did not find the binaries: the archives are named with the tag of the release (`v2.5.0`)

# v2.4.1

## Fix

- [x] packaging: the release is tagged `v2.4.1`, the tag of a release was the version without `v`
- [x] `TBela\CSS\VERSION` is the version of the extension, `phpinfo()` also shows the version of rust-css-parser

# v2.4.0

The extension replaces the PHP library of the 0.x versions: the API is new, see
[Migrating from 0.x](https://github.com/tbela99/css#migrating-from-0x).
