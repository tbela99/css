<?php
/**
 * Generate the documentation site (docs/) from the guides (files/*.md) and the stubs of the extension (src/stubs):
 * a docsify site (https://docsify.js.org), served by GitHub Pages from the docs/ folder.
 *
 *   php scripts/build-docs.php
 *
 * - docs/README.md: files/index.md
 * - docs/<guide>.md: the guides, in the order of the `children` of files/index.md, with links to the previous and the
 *   next guides
 * - docs/api.md: the API reference, from the stubs
 * - docs/_sidebar.md, docs/index.html, docs/.nojekyll
 *
 * The files of docs/ are generated: edit files/ and the stubs, then run the script. It needs no extension.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$files = "$root/files";
$docs = "$root/docs";
$version = json_decode(file_get_contents("$root/package.json"), true)['version'];

/**
 * the front matter (`title`, `children`) and the content of a guide
 *
 * @return array{0: array{title?: string, children?: list<string>}, 1: string}
 */
function read_guide(string $path): array
{
    $markdown = file_get_contents($path);
    $meta = [];

    if (preg_match('/\A---\n(.*?)\n---\n/s', $markdown, $matches)) {
        $markdown = substr($markdown, strlen($matches[0]));
        $key = null;

        foreach (explode("\n", $matches[1]) as $line) {
            if (preg_match('/^(\w+):\s*(.*)$/', $line, $m)) {
                $key = $m[1];
                $meta[$key] = $m[2] === '' ? [] : trim($m[2]);
            } elseif ($key !== null && preg_match('/^\s+-\s*(.+)$/', $line, $m)) {
                $meta[$key][] = trim($m[1]);
            }
        }
    }

    return [$meta, ltrim($markdown)];
}

/** the docblock of a declaration, as markdown: the description and the tags */
function docblock(?string $comment): string
{
    if ($comment === null) {
        return '';
    }

    $lines = array_map(fn (string $line) => preg_replace('#^\s*(/\*\*|\*/|\*)\s?#', '', $line), explode("\n", $comment));
    $text = [];
    $tags = [];

    foreach ($lines as $line) {
        if (preg_match('/^@(param|return|throws)\s+(.*)$/', $line, $m)) {
            $tags[] = '- `@' . $m[1] . '` ' . preg_replace('/^(\S+)(\s+\$\w+)?/', '`$1$2`', $m[2]);
        } elseif (!str_starts_with($line, '@')) {
            $text[] = $line;
        }
    }

    $text = trim(implode("\n", $text));

    return trim($text . ($tags === [] ? '' : "\n\n" . implode("\n", $tags)));
}

/**
 * the declarations of a stub file: the constants, the functions, the classes and their methods, with their docblocks
 *
 * @return list<array{kind: string, name: string, signature: string, doc: string, members?: list<array>, constants?: list<string>, methods?: list<string>}>
 */
function read_stubs(string $path): array
{
    $tokens = PhpToken::tokenize(file_get_contents($path));
    $count = count($tokens);
    $declarations = [];
    $comment = null;
    $class = null;
    $depth = 0;
    $classDepth = null;

    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];

        if ($token->is(T_DOC_COMMENT)) {
            $comment = $token->text;
            continue;
        }

        if ($token->text === '{') {
            $depth++;
        } elseif ($token->text === '}') {
            $depth--;

            if ($classDepth !== null && $depth < $classDepth) {
                $class = null;
                $classDepth = null;
            }
        }

        if ($token->is([T_CLASS, T_FUNCTION, T_CONST])) {
            // the declaration, until the body or the semicolon
            $signature = '';
            $start = $i;

            // the modifiers before the keyword
            for ($j = $i - 1; $j >= 0 && $tokens[$j]->is([T_WHITESPACE, T_FINAL, T_PUBLIC, T_STATIC, T_ABSTRACT]); $j--) {
                $start = $j;
            }

            for ($j = $start; $j < $count && $tokens[$j]->text !== '{' && $tokens[$j]->text !== ';'; $j++) {
                $signature .= $tokens[$j]->text;
            }

            $signature = trim(preg_replace('/\s+/', ' ', $signature));
            $name = '';

            for ($j = $i + 1; $j < $count; $j++) {
                if ($tokens[$j]->is(T_STRING)) {
                    $name = $tokens[$j]->text;
                    break;
                }
            }

            if ($token->is(T_CLASS)) {
                $doc = $comment;
                $methods = [];

                // the magic methods of the class (@method)
                preg_match_all('/@method\s+(.+)$/m', (string) $doc, $m);
                $methods = $m[1];

                $declarations[] = ['kind' => 'class', 'name' => $name, 'signature' => $signature, 'doc' => docblock($doc === null ? null : preg_replace('/^\s*\*\s*@(method|property-read|property)\s.*$/m', '', $doc)), 'members' => [], 'constants' => [], 'methods' => $methods];
                $class = array_key_last($declarations);
                $classDepth = $depth + 1;
            } elseif ($token->is(T_CONST) && $class !== null) {
                $declarations[$class]['constants'][] = preg_replace('/^const /', '', $signature);
            } elseif ($class !== null) {
                $declarations[$class]['members'][] = ['name' => $name, 'signature' => $signature, 'doc' => docblock($comment)];
            } else {
                $declarations[] = ['kind' => $token->is(T_CONST) ? 'constant' : 'function', 'name' => $name, 'signature' => $signature, 'doc' => docblock($comment)];
            }

            $comment = null;
        } elseif (!$token->is([T_WHITESPACE, T_COMMENT, T_FINAL, T_PUBLIC, T_STATIC, T_ABSTRACT])) {
            $comment = null;
        }
    }

    return $declarations;
}

/** the API reference, from the stubs */
function api(string $stubs): string
{
    $declarations = read_stubs("$stubs/css_parser.stub.php");
    $enums = read_stubs("$stubs/enums.stub.php");

    $markdown = "# API reference\n\nThe API of the extension, in the namespace `TBela\\CSS`. The options of the functions are the options of the "
        . "JavaScript library: see its [documentation](https://tbela99.github.io/css-parser/docs/).\n\n";

    $markdown .= "## Functions\n\n";

    foreach ($declarations as $declaration) {
        if ($declaration['kind'] === 'function') {
            $markdown .= "### {$declaration['name']}()\n\n```php\n{$declaration['signature']}\n```\n\n{$declaration['doc']}\n\n";
        }
    }

    $markdown .= "## Constants\n\n";

    foreach ($declarations as $declaration) {
        if ($declaration['kind'] === 'constant') {
            $markdown .= "- `{$declaration['name']}`: " . str_replace("\n", ' ', $declaration['doc']) . "\n";
        }
    }

    $markdown .= "\n## Classes\n\n";

    foreach ($declarations as $declaration) {
        if ($declaration['kind'] !== 'class') {
            continue;
        }

        $markdown .= "### {$declaration['name']}\n\n```php\n{$declaration['signature']}\n```\n\n{$declaration['doc']}\n\n";

        foreach ($declaration['members'] as $member) {
            $markdown .= "#### {$declaration['name']}::{$member['name']}()\n\n```php\n{$member['signature']}\n```\n\n{$member['doc']}\n\n";
        }

        if ($declaration['methods'] !== []) {
            $markdown .= "#### The methods of the arena\n\nThe methods of the JavaScript [AstArena](https://tbela99.github.io/css-parser/docs/classes/node.AstArena.html):\n\n```php\n"
                . implode("\n", $declaration['methods']) . "\n```\n\n";
        }
    }

    $markdown .= "## Enums\n\nThe enums of the JavaScript library, as classes of constants.\n\n";

    foreach ($enums as $enum) {
        if ($enum['kind'] === 'class') {
            $markdown .= "### {$enum['name']}\n\n```php\n" . implode("\n", $enum['constants']) . "\n```\n\n";
        }
    }

    return preg_replace("/\n{3,}/", "\n\n", $markdown);
}

[$index, $readme] = read_guide("$files/index.md");
$guides = array_map(fn (string $child) => basename($child), $index['children'] ?? []);
$pages = [];

foreach ($guides as $guide) {
    [$meta, $content] = read_guide("$files/$guide");
    $pages[$guide] = [$meta['title'] ?? basename($guide, '.md'), $content];
}

foreach (glob("$files/*.md") as $file) {
    if (basename($file) !== 'index.md' && !isset($pages[basename($file)])) {
        fwrite(STDERR, "warning: " . basename($file) . " is not a child of files/index.md: it is not published\n");
    }
}

// the generated files replace the previous ones
if (is_dir($docs)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($docs, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
} else {
    mkdir($docs, 0777, true);
}

$names = array_keys($pages);

foreach ($names as $position => $guide) {
    [, $content] = $pages[$guide];
    $navigation = [];

    if ($position > 0) {
        $previous = $names[$position - 1];
        $navigation[] = "[← {$pages[$previous][0]}](./$previous)";
    } else {
        $navigation[] = '[← Guide](./)';
    }

    if ($position < count($names) - 1) {
        $next = $names[$position + 1];
        $navigation[] = "[{$pages[$next][0]} →](./$next)";
    } else {
        $navigation[] = '[API reference →](./api.md)';
    }

    file_put_contents("$docs/$guide", rtrim($content) . "\n\n------\n" . implode(' | ', $navigation) . "\n");
}

// the links to the index of the guides
file_put_contents("$docs/README.md", str_replace('](./index.md)', '](./)', $readme));
file_put_contents("$docs/api.md", api("$root/src/stubs"));

$sidebar = "- [Guide](./)\n";

foreach ($pages as $guide => [$title]) {
    $sidebar .= "  - [$title](./$guide)\n";
}

file_put_contents("$docs/_sidebar.md", $sidebar . "- [API reference](./api.md)\n");
file_put_contents("$docs/.nojekyll", '');
file_put_contents("$docs/index.html", <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>tbela99/css $version</title>
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="description" content="CSS parser, validator, minifier and renderer for PHP">
  <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/docsify@4/lib/themes/vue.css">
</head>
<body>
  <div id="app"></div>
  <script>
    window.\$docsify = {
      name: 'tbela99/css $version',
      repo: 'https://github.com/tbela99/css',
      loadSidebar: true,
      subMaxLevel: 2,
      auto2top: true,
      search: 'auto',
      mermaidConfig: {querySelector: '.mermaid'},
      markdown: {
        renderer: {
          code(code, lang) {
            if (lang === 'mermaid') {
              return '<div class="mermaid">' + code + '</div>';
            }

            return this.origin.code.apply(this, arguments);
          }
        }
      }
    };
  </script>
  <script src="https://cdn.jsdelivr.net/npm/docsify@4"></script>
  <script src="https://cdn.jsdelivr.net/npm/docsify@4/lib/plugins/search.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/prismjs@1/components/prism-php.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/prismjs@1/components/prism-css.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/prismjs@1/components/prism-bash.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/prismjs@1/components/prism-json.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.min.js"></script>
  <script src="https://cdn.jsdelivr.net/npm/docsify-mermaid@2/dist/docsify-mermaid.js"></script>
</body>
</html>

HTML);

echo 'docs/: ', count($pages), " guides, api.md\n";
