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
 * - docs/api.md: the generated API reference, from the stubs; edit src/stubs and files/api instead
 * - docs/_sidebar.md, docs/index.html, docs/.nojekyll
 *
 * The files of docs/ are generated: edit files/ and the stubs, then run the script. It needs no extension.
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$files = "$root/files";
$docs = "$root/docs";
$version = json_decode(file_get_contents("$root/package.json"), true)['version'];

require __DIR__ . '/docs-lib.php';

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
    $content = str_replace('](../docs/api.html)', '](./api.md)', $content);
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
