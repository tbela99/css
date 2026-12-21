<?php
/**
 * Generate the documentation as static html pages (docs/) from the guides (files/*.md) and the stubs of the extension
 * (src/stubs).
 *
 *   php scripts/build-html.php
 *
 * - docs/index.html: files/index.md
 * - docs/<guide>.html: the guides, in the order of the `children` of files/index.md, with a sidebar and links to the
 *   previous and the next guides
 * - docs/api.html: the API reference, from the stubs
 * - docs/benchmark.html: the report of the benchmark (benchmark/results/benchmark.html)
 * - docs/search-index.js: the sections of the pages (title, heading, text), loaded by the search bar of the header the
 *   first time it is used
 *
 * The links to the guides (./usage.md#transform) are changed to the pages (./usage.html#transform), the pages work
 * from the file system and from any web server. The files of docs/ are generated: edit files/ and the stubs, then run
 * the script. It needs no extension and no dependency: the markdown converter below supports the markdown of the
 * guides (headings, paragraphs, lists, tables, block quotes, fenced code, links, emphasis, html comments and blocks).
 */

declare(strict_types=1);

$root = dirname(__DIR__);
$files = "$root/files";
$docs = "$root/docs";
$version = json_decode(file_get_contents("$root/package.json"), true)['version'];

require __DIR__ . '/docs-lib.php';

/** a markdown to html converter, for the markdown of the guides */
final class Markdown
{
    /** @var list<array{level: int, id: string, text: string}> the headings of the last document */
    public array $headings = [];

    /** @var array<string, int> the ids of the headings, to make them unique */
    private array $ids = [];

    /** @var list<string> the html of the inline placeholders */
    private array $placeholders = [];

    /** @param Closure(string): string $link changes the url of a link */
    public function __construct(private readonly Closure $link)
    {
    }

    public function convert(string $markdown): string
    {
        $this->headings = [];
        $this->ids = [];
        $this->placeholders = [];

        return $this->blocks(explode("\n", str_replace(["\r\n", "\r", "\t"], ["\n", "\n", '    '], $markdown)));
    }

    /** @param list<string> $lines */
    private function blocks(array $lines): string
    {
        $html = '';
        $count = count($lines);
        $i = 0;

        while ($i < $count) {
            $line = $lines[$i];

            if (trim($line) === '') {
                $i++;
                continue;
            }

            // fenced code
            if (preg_match('/^(\s*)(`{3,}|~{3,})\s*([\w+-]*)/', $line, $m)) {
                $indent = strlen($m[1]);
                $code = [];

                for ($i++; $i < $count && !preg_match('/^\s*' . preg_quote($m[2][0], '/') . '{' . strlen($m[2]) . ',}\s*$/', $lines[$i]); $i++) {
                    $code[] = preg_replace('/^ {0,' . $indent . '}/', '', $lines[$i]);
                }

                $i++;
                $code = htmlspecialchars(implode("\n", $code));

                $html .= $m[3] === 'mermaid'
                    ? "<pre class=\"mermaid\">$code</pre>\n"
                    : '<pre><code' . ($m[3] === '' ? '' : ' class="language-' . $m[3] . '"') . ">$code</code></pre>\n";
                continue;
            }

            // a html block (the generated table of the performance page): the lines that start with a block element, up to
            // the next blank line, are published as they are
            if (preg_match('/^<(div|table|style|script)\b/i', $line)) {
                for (; $i < $count && trim($lines[$i]) !== ''; $i++) {
                    $html .= $lines[$i] . "\n";
                }

                continue;
            }

            // a html comment on its own line (the markers of the generated sections): not published
            if (preg_match('/^\s*<!--.*-->\s*$/', $line)) {
                $i++;
                continue;
            }

            // heading
            if (preg_match('/^ {0,3}(#{1,6})\s+(.*?)(\s+#+)?\s*$/', $line, $m)) {
                $html .= $this->heading(strlen($m[1]), $m[2]);
                $i++;
                continue;
            }

            // thematic break
            if (preg_match('/^ {0,3}([-*_])(\s*\1){2,}\s*$/', $line)) {
                $html .= "<hr>\n";
                $i++;
                continue;
            }

            // table
            if (str_contains($line, '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $lines[$i + 1])) {
                $html .= $this->table($lines, $i);
                continue;
            }

            // block quote
            if (preg_match('/^ {0,3}>/', $line)) {
                $quote = [];

                while ($i < $count && preg_match('/^ {0,3}>\s?(.*)$/', $lines[$i], $m)) {
                    $quote[] = $m[1];
                    $i++;
                }

                $html .= "<blockquote>\n" . $this->blocks($quote) . "</blockquote>\n";
                continue;
            }

            // list
            if (self::listItem($line) !== null) {
                $html .= $this->list($lines, $i);
                continue;
            }

            // paragraph
            $paragraph = [];

            while ($i < $count && trim($lines[$i]) !== '' && ($paragraph === [] || !$this->startsBlock($lines, $i))) {
                $paragraph[] = trim($lines[$i]);
                $i++;
            }

            $html .= '<p>' . $this->inline(implode("\n", $paragraph)) . "</p>\n";
        }

        return $html;
    }

    /** whether the line starts a block that interrupts a paragraph */
    private function startsBlock(array $lines, int $i): bool
    {
        $line = $lines[$i];

        return preg_match('/^\s*(`{3,}|~{3,})|^ {0,3}(#{1,6}\s|>|([-*_])(\s*\3){2,}\s*$)/', $line) === 1
            || self::listItem($line) !== null
            || (str_contains($line, '|') && isset($lines[$i + 1]) && preg_match('/^\s*\|?\s*:?-+:?\s*(\|\s*:?-+:?\s*)*\|?\s*$/', $lines[$i + 1]) === 1);
    }

    /**
     * the marker of a list item
     *
     * @return array{indent: int, ordered: bool, start: int, content: int, text: string}|null
     */
    private static function listItem(string $line): ?array
    {
        if (!preg_match('/^( {0,3})([-*+]|(\d{1,9})[.)])( +|$)(.*)$/', $line, $m)) {
            return null;
        }

        return [
            'indent' => strlen($m[1]),
            'ordered' => $m[3] !== '',
            'start' => (int) $m[3],
            // the indentation of the content of the item
            'content' => strlen($m[1]) + strlen($m[2]) + max(1, min(strlen($m[4]), 4)),
            'text' => $m[5],
        ];
    }

    /** @param list<string> $lines */
    private function list(array $lines, int &$i): string
    {
        $count = count($lines);
        $first = self::listItem($lines[$i]);
        $items = [];
        $loose = false;

        while ($i < $count && ($item = self::listItem($lines[$i])) !== null && $item['ordered'] === $first['ordered']) {
            $content = [$item['text']];
            $blank = false;

            for ($i++; $i < $count; $i++) {
                $line = $lines[$i];

                if (trim($line) === '') {
                    $blank = true;
                    $content[] = '';
                    continue;
                }

                $indent = strlen($line) - strlen(ltrim($line, ' '));

                if ($indent >= $item['content']) {
                    // the content of the item, or a nested block
                    $content[] = substr($line, $item['content']);
                } elseif (!$blank && self::listItem($line) === null && !$this->startsBlock($lines, $i)) {
                    // a lazy continuation of the paragraph
                    $content[] = ltrim($line);
                } else {
                    break;
                }

                if ($blank) {
                    $loose = true;
                }

                $blank = false;
            }

            // a blank line between the items
            if ($blank && $i < $count && self::listItem($lines[$i]) !== null) {
                $loose = true;
            }

            while ($content !== [] && trim(end($content)) === '') {
                array_pop($content);
            }

            $items[] = $content;
        }

        $tag = $first['ordered'] ? 'ol' : 'ul';
        $html = "<$tag" . ($first['ordered'] && $first['start'] !== 1 ? " start=\"{$first['start']}\"" : '') . ">\n";

        foreach ($items as $content) {
            $item = $this->blocks($content);

            if (!$loose) {
                // a tight list: the paragraphs of the items are not wrapped
                $item = preg_replace('#<p>(.*?)</p>\n#s', "$1\n", $item);
            }

            $html .= '<li>' . rtrim($item) . "</li>\n";
        }

        return "$html</$tag>\n";
    }

    /** @param list<string> $lines */
    private function table(array $lines, int &$i): string
    {
        $count = count($lines);
        $header = self::cells($lines[$i]);
        $align = array_map(
            fn (string $cell) => match (true) {
                str_starts_with($cell, ':') && str_ends_with($cell, ':') => 'center',
                str_ends_with($cell, ':') => 'right',
                str_starts_with($cell, ':') => 'left',
                default => null,
            },
            self::cells($lines[$i + 1]),
        );

        $row = function (array $cells, string $tag) use ($align, $header): string {
            $html = '<tr>';

            foreach (array_keys($header) as $index) {
                $style = isset($align[$index]) ? " style=\"text-align:{$align[$index]}\"" : '';
                $html .= "<$tag$style>" . $this->inline($cells[$index] ?? '') . "</$tag>";
            }

            return "$html</tr>\n";
        };

        $html = "<div class=\"table\"><table>\n<thead>\n" . $row($header, 'th') . "</thead>\n<tbody>\n";

        for ($i += 2; $i < $count && trim($lines[$i]) !== '' && str_contains($lines[$i], '|'); $i++) {
            $html .= $row(self::cells($lines[$i]), 'td');
        }

        return "$html</tbody>\n</table></div>\n";
    }

    /** @return list<string> the cells of a row: the pipes in code and the escaped pipes do not separate the cells */
    private static function cells(string $line): array
    {
        $line = trim($line);
        $line = preg_replace('/^\||(?<!\\\\)\|$/', '', $line);
        $cells = [];
        $cell = '';
        $code = 0;
        $length = strlen($line);

        for ($i = 0; $i < $length; $i++) {
            $char = $line[$i];

            if ($char === '\\' && ($line[$i + 1] ?? '') === '|') {
                $cell .= '|';
                $i++;
            } elseif ($char === '`') {
                $run = strspn($line, '`', $i);
                $code = $code === 0 ? $run : ($code === $run ? 0 : $code);
                $cell .= str_repeat('`', $run);
                $i += $run - 1;
            } elseif ($char === '|' && $code === 0) {
                $cells[] = trim($cell);
                $cell = '';
            } else {
                $cell .= $char;
            }
        }

        $cells[] = trim($cell);

        return $cells;
    }

    private function heading(int $level, string $text): string
    {
        $html = $this->inline($text);
        $plain = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5);

        // the ids of GitHub: the links of the guides use them
        $id = preg_replace('/[^\p{L}\p{N}_\- ]/u', '', mb_strtolower($plain));
        $id = str_replace(' ', '-', trim($id));

        if (isset($this->ids[$id])) {
            $id .= '-' . $this->ids[$id]++;
        } else {
            $this->ids[$id] = 1;
        }

        $this->headings[] = ['level' => $level, 'id' => $id, 'text' => $plain];

        return "<h$level id=\"" . htmlspecialchars($id) . "\"><a class=\"anchor\" href=\"#" . htmlspecialchars($id) . "\" aria-hidden=\"true\">#</a>$html</h$level>\n";
    }

    private function inline(string $text): string
    {
        // the code spans
        $text = preg_replace_callback('/(?<!`)(`+)(?!`)(.+?)(?<!`)\1(?!`)/s', function (array $m) {
            $code = str_replace("\n", ' ', $m[2]);

            if (strlen($code) > 2 && $code[0] === ' ' && $code[-1] === ' ') {
                $code = substr($code, 1, -1);
            }

            return $this->placeholder('<code>' . htmlspecialchars($code) . '</code>');
        }, $text);

        // the escaped characters, the line breaks and the allowed html
        $text = preg_replace_callback('/\\\\([\\\\`*_{}\[\]()#+\-.!|<>~])/', fn (array $m) => $this->placeholder(htmlspecialchars($m[1])), $text);
        $text = preg_replace_callback('/<br\s*\/?>/i', fn () => $this->placeholder('<br>'), $text);
        $text = preg_replace_callback('/(?: {2,}|\\\\)\n/', fn () => $this->placeholder("<br>\n"), $text);
        $text = preg_replace_callback('/<(https?:\/\/[^\s>]+)>/', fn (array $m) => $this->placeholder('<a href="' . htmlspecialchars($m[1]) . '">' . htmlspecialchars($m[1]) . '</a>'), $text);

        $text = htmlspecialchars($text, ENT_NOQUOTES);

        // the images and the links
        $text = preg_replace_callback('/(!?)\[((?:[^\[\]]|\[[^\[\]]*\])*)\]\(\s*([^\s)]+)(?:\s+"([^"]*)")?\s*\)/', function (array $m) {
            $url = htmlspecialchars(($this->link)(htmlspecialchars_decode($m[3])));
            $title = isset($m[4]) && $m[4] !== '' ? ' title="' . htmlspecialchars($m[4]) . '"' : '';

            if ($m[1] === '!') {
                return $this->placeholder("<img src=\"$url\" alt=\"" . htmlspecialchars(strip_tags($this->restore($m[2]))) . "\"$title>");
            }

            $external = preg_match('#^https?://#', $url) ? ' rel="noopener"' : '';

            return "<a href=\"$url\"$title$external>{$m[2]}</a>";
        }, $text);

        // the emphasis
        $text = preg_replace('/(\*\*|__)(?=\S)(.+?)(?<=\S)\1/s', '<strong>$2</strong>', $text);
        $text = preg_replace('/(?<![\w*])\*(?=[^\s*])(.+?)(?<=[^\s*])\*(?![\w*])/s', '<em>$1</em>', $text);
        $text = preg_replace('/(?<![\w_])_(?=[^\s_])(.+?)(?<=[^\s_])_(?![\w_])/s', '<em>$1</em>', $text);
        $text = preg_replace('/~~(?=\S)(.+?)(?<=\S)~~/s', '<del>$1</del>', $text);

        return $this->restore($text);
    }

    private function placeholder(string $html): string
    {
        $this->placeholders[] = $html;

        return "\x1A" . (count($this->placeholders) - 1) . "\x1A";
    }

    private function restore(string $text): string
    {
        // the placeholders can contain placeholders
        while (str_contains($text, "\x1A")) {
            $text = preg_replace_callback("/\x1A(\d+)\x1A/", fn (array $m) => $this->placeholders[(int) $m[1]], $text);
        }

        return $text;
    }
}

/** a page of the documentation */
/**
 * the sections of a page for the search: the text below each heading (h1 to h3), without the scripts and the styles
 *
 * @return list<array{url: string, title: string, heading: string, text: string}>
 */
function search_sections(string $file, string $title, string $html): array
{
    $html = preg_replace('#<(script|style)\b.*?</\1>#is', '', $html);
    $html = preg_replace('#<a class="anchor"[^>]*>\#</a>#', '', $html);
    $text = fn (string $html): string => trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(preg_replace('#<(br|/p|/li|/tr|/td|/th|/h\d|/pre)\b[^>]*>#i', ' $0', $html)), ENT_QUOTES | ENT_HTML5)));
    $sections = [];

    foreach (preg_split('#(?=<h[1-3] id=")#', $html) as $chunk) {
        if (preg_match('#^<h[1-3] id="([^"]*)">(.*?)</h[1-3]>#s', $chunk, $m)) {
            $sections[] = ['url' => "./$file#$m[1]", 'title' => $title, 'heading' => $text($m[2]), 'text' => $text(substr($chunk, strlen($m[0])))];
        } elseif (($content = $text($chunk)) !== '') {
            $sections[] = ['url' => "./$file", 'title' => $title, 'heading' => $title, 'text' => $content];
        }
    }

    return $sections;
}

function page(string $title, string $content, string $current, array $navigation, array $headings, array $previous, array $next, string $version): string
{
    $e = fn (string $text) => htmlspecialchars($text);
    $sidebar = '';

    foreach ($navigation as $file => $label) {
        $active = $file === $current;
        $sidebar .= '<li' . ($active ? ' class="active"' : '') . "><a href=\"./{$e($file)}\"" . ($active ? ' aria-current="page"' : '') . ">{$e($label)}</a>";

        // the sections of the current page
        $sections = array_filter($headings, fn (array $heading) => $heading['level'] === 2);

        if ($active && $sections !== []) {
            $sidebar .= "\n<ul>\n";

            foreach ($sections as $heading) {
                $sidebar .= "<li><a href=\"#{$e($heading['id'])}\">{$e($heading['text'])}</a></li>\n";
            }

            $sidebar .= '</ul>';
        }

        $sidebar .= "</li>\n";
    }

    $pager = '';

    if ($previous !== []) {
        $pager .= "<a class=\"previous\" href=\"./{$e($previous[0])}\"><small>Previous</small>← {$e($previous[1])}</a>";
    }

    if ($next !== []) {
        $pager .= "<a class=\"next\" href=\"./{$e($next[0])}\"><small>Next</small>{$e($next[1])} →</a>";
    }

    $mermaid = str_contains($content, 'class="mermaid"')
        ? "\n<script type=\"module\">\n" . MERMAID_SCRIPT . "</script>"
        : '';
    $theme = THEME_SCRIPT;
    $scripts = MENU_SCRIPT . ROWS_SCRIPT . SEARCH_SCRIPT;

    return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="description" content="CSS parser, validator, minifier and renderer for PHP">
<title>{$e($title)} · tbela99/css $version</title>
<link rel="icon" type="image/svg+xml" href="./assets/favicon.svg">
<link rel="stylesheet" href="./style.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/prismjs@1/themes/prism.min.css" media="(prefers-color-scheme: light)" data-theme="light">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/prismjs@1/themes/prism-tomorrow.min.css" media="(prefers-color-scheme: dark)" data-theme="dark">
<script>
$theme</script>
</head>
<body>
<header>
<button type="button" id="menu-toggle" aria-label="Menu" aria-controls="menu" aria-expanded="false" title="Show / hide the menu">
<svg viewBox="0 0 24 24" aria-hidden="true"><path class="open" d="M4 6h16M4 12h16M4 18h16"/><path class="close" d="M6 6l12 12M18 6L6 18"/></svg>
</button>
<a class="brand" href="./index.html"><img class="logo-light" src="./assets/logo.svg" alt="tbela99/css"><img class="logo-dark" src="./assets/logo-dark.svg" alt="tbela99/css"> <small>$version</small></a>
<div class="search" role="search">
<input type="search" id="search" placeholder="Search the documentation" aria-label="Search the documentation" autocomplete="off" spellcheck="false" aria-controls="search-results" aria-expanded="false">
<kbd aria-hidden="true">/</kbd>
<ul id="search-results" role="listbox" hidden></ul>
</div>
<div class="actions">
<button type="button" id="theme-toggle" aria-label="Dark mode" aria-pressed="false" title="Toggle light / dark mode">
<svg class="moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
<svg class="sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/></svg>
</button>
<a class="github" href="https://github.com/tbela99/css" rel="noopener" aria-label="GitHub" title="GitHub"><svg viewBox="0 0 16 16" width="20" height="20" fill="currentColor" aria-hidden="true"><path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27s1.36.09 2 .27c1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/></svg></a>
</div>
</header>
<div class="layout">
<nav id="menu" aria-label="Documentation">
<ul>
$sidebar</ul>
</nav>
<main>
$content<footer class="pager">$pager</footer>
</main>
</div>
<script src="https://cdn.jsdelivr.net/npm/prismjs@1/components/prism-core.min.js"></script>
<script>
// the help of the command line (```cli-help): the flags, their values, the defaults and the enum names
Prism.languages['cli-help'] = {
  'comment': { pattern: /\((?:the default|also given as an argument)[^)]*\)/ },
  'keyword': { pattern: /^(?:(?:usage|options|examples):|(?:colors|features)(?= \())/m },
  'function': { pattern: /(^usage: )\S+/m, lookbehind: true },
  'attr-name': { pattern: /(^|[\s,(\[])--?(?:no-)?(?:<flag>|[A-Za-z][\w-]*)/m, lookbehind: true },
  'variable': /<[\w.-]+>/,
  'string': /'[^'\\n]*'|"[^"\\n]*"/,
  'class-name': /\b(?:TBela\\\\CSS\\\\\w+|[A-Z][A-Z0-9]*(?:_[A-Z0-9]+)+|MIXINS|DEFAULT|NONE|ALL)\b/,
  'boolean': /\b(?:true|false)\b/,
  // the color types of --convert-color
  'constant': /\b(?:hex|rgba?|hsla?|hwb|device-cmyk|cmyk|srgb-linear|srgb|display-p3-linear|display-p3|a98-rgb|prophoto-rgb|rec2020|xyz-d65|xyz-d50|xyz|lab|lch|oklab|oklch|rec2100-pq|rec2100-hlg|rec2100-linear|jzazbz|jzczhz|ictcp)\b(?![-(])/,
  'number': /\b\d+\b/,
  'operator': /[=|]/,
  'punctuation': /[{}[\](),]/
};
</script>
<script src="https://cdn.jsdelivr.net/npm/prismjs@1/plugins/autoloader/prism-autoloader.min.js"></script>$mermaid
<script>
$scripts</script>
</body>
</html>

HTML;
}

// the menu in the narrow view: the button of the header shows and hides it. a link of the menu, Escape and a click
// outside of it hide it
const MENU_SCRIPT = <<<'JS'
(() => {
  const button = document.getElementById('menu-toggle');
  const menu = document.getElementById('menu');
  const toggle = (open) => {
    document.body.classList.toggle('menu-open', open);
    button.setAttribute('aria-expanded', String(open));
  };

  button.addEventListener('click', () => toggle(!document.body.classList.contains('menu-open')));
  menu.addEventListener('click', (event) => event.target.closest('a') && toggle(false));
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && document.body.classList.contains('menu-open')) {
      toggle(false);
      button.focus();
    }
  });
  document.addEventListener('click', (event) => {
    if (document.body.classList.contains('menu-open') && !menu.contains(event.target) && !button.contains(event.target)) {
      toggle(false);
    }
  });
})();

JS;

// the theme: the saved choice, otherwise the system preference. It runs in <head> to apply the theme before the first paint
const THEME_SCRIPT = <<<'JS'
(() => {
  const root = document.documentElement;
  const system = matchMedia('(prefers-color-scheme: dark)');
  const saved = () => { try { return localStorage.getItem('theme'); } catch { return null; } };
  const apply = (theme) => {
    root.dataset.theme = theme;
    for (const link of document.querySelectorAll('link[data-theme]')) {
      link.media = link.dataset.theme === theme ? 'all' : 'not all';
    }
    document.getElementById('theme-toggle')?.setAttribute('aria-pressed', String(theme === 'dark'));
    dispatchEvent(new CustomEvent('themechange', {detail: theme}));
  };
  apply(saved() ?? (system.matches ? 'dark' : 'light'));
  system.addEventListener('change', (event) => saved() ?? apply(event.matches ? 'dark' : 'light'));
  document.addEventListener('DOMContentLoaded', () => {
    const button = document.getElementById('theme-toggle');
    button.setAttribute('aria-pressed', String(root.dataset.theme === 'dark'));
    button.addEventListener('click', () => {
      const theme = root.dataset.theme === 'dark' ? 'light' : 'dark';
      try { localStorage.setItem('theme', theme); } catch {}
      apply(theme);
    });
  });
})();

JS;

// the rows of the tables: hovered (css), and highlighted by a click (a second click removes the highlight). the links
// keep their behavior. a click on a column header sorts the rows by the column, a second click reverses the order: the
// numbers by value (2,688,605 bytes, -20.1%, ×1.18, 26.77 ms), the other cells by text, the empty values (n/a) last.
// the rows with equal values: in the tables with a size and a time (bytes and ms: the totals of the benchmark), by time
// when the column is a size (size, reduction, size ratio), by size when it is a time (time, time ratio), the smallest and
// the fastest first in both orders. in the other tables, by the other columns of numbers, from left to right, the
// smallest first
// the table of the benchmark (performance page) has its own script
const ROWS_SCRIPT = <<<'JS'
for (const table of document.querySelectorAll('main .table table')) {
  const body = table.tBodies[0];

  body.addEventListener('click', (event) => {
    if (event.target.closest('a') == null) {
      event.target.closest('tr')?.classList.toggle('selected');
    }
  });

  const value = (row, column) => {
    const text = row.cells[column]?.textContent.trim() ?? '';
    const number = /^[×x]?\s*-?[\d,]*\.?\d+\s*(%|ms|s|bytes|kb|mb)?$/i.test(text) ? Number(text.replace(/[^\d.-]/g, '')) : NaN;

    return {text, number, empty: text === '' || /^(n\/a|-|—)$/i.test(text)};
  };
  const headers = [...(table.tHead?.rows[0]?.cells ?? [])];

  headers.forEach((header, column) => {
    header.tabIndex = 0;
    header.setAttribute('aria-sort', 'none');
    header.title = 'Sort by this column';

    const sort = () => {
      const direction = header.getAttribute('aria-sort') === 'ascending' ? -1 : 1;
      const numeric = (index) => [...body.rows].every((row) => {
        const cell = value(row, index);

        return cell.empty || !isNaN(cell.number);
      });
      const unit = (pattern) => headers.findIndex((h, index) => [...body.rows].every((row) => {
        const cell = value(row, index);

        return cell.empty || pattern.test(cell.text);
      }) && [...body.rows].some((row) => !value(row, index).empty));
      const size = unit(/\sbytes$/i);
      const time = unit(/\sm?s$/i);
      const label = header.textContent.toLowerCase();
      const ties = size >= 0 && time >= 0 && /time|speed/.test(label) ? [size, time]
        : size >= 0 && time >= 0 && /size|reduction|compression/.test(label) ? [time, size]
        : headers.map((h, index) => index).filter((index) => index !== column && numeric(index));
      const compare = (a, b, index) => {
        const x = value(a, index);
        const y = value(b, index);

        if (x.empty || y.empty) {
          return x.empty - y.empty;
        }

        return !isNaN(x.number) && !isNaN(y.number)
          ? x.number - y.number
          : x.text.localeCompare(y.text, undefined, {numeric: true, sensitivity: 'base'});
      };
      const rows = [...body.rows].sort((a, b) => {
        const x = value(a, column);
        const y = value(b, column);

        if (x.empty || y.empty) {
          return x.empty - y.empty;
        }

        return direction * compare(a, b, column) || ties.reduce((order, index) => order || compare(a, b, index), 0);
      });

      body.append(...rows);
      headers.forEach((h) => h.setAttribute('aria-sort', h === header ? (direction === 1 ? 'ascending' : 'descending') : 'none'));
    };

    header.addEventListener('click', sort);
    header.addEventListener('keydown', (event) => {
      if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        sort();
      }
    });
  });
}

JS;

// the search bar: the sections of every page (search-index.js, loaded the first time the search is used), the
// sections that contain every word of the query, the best first: in the heading, in the title of the page, then the
// number of matches in the text. `/` focuses the search, the arrows choose a result, enter opens it, escape closes the list
const SEARCH_SCRIPT = <<<'JS'
(() => {
  const input = document.getElementById('search');
  const list = document.getElementById('search-results');
  let index = null;
  let loading = false;
  let active = -1;

  const escape = (text) => text.replace(/[&<>"']/g, (c) => ({'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'})[c]);
  const pattern = (terms) => new RegExp(terms.map((t) => t.replace(/[.*+?^${}()|[\]\\]/g, '\\$&')).join('|'), 'gi');
  const highlight = (text, terms) => escape(text).replace(pattern(terms.map(escape)), (m) => `<mark>${m}</mark>`);

  const load = () => {
    if (index !== null || loading) {
      return;
    }

    loading = true;
    const script = document.createElement('script');
    script.src = './search-index.js';
    script.onload = () => { index = window.SEARCH_INDEX ?? []; search(); };
    document.head.append(script);
  };

  const close = () => {
    list.hidden = true;
    input.setAttribute('aria-expanded', 'false');
    active = -1;
  };

  const choose = (position) => {
    const items = [...list.querySelectorAll('[role="option"]')];

    if (items.length === 0) {
      return;
    }

    active = (position + items.length) % items.length;
    items.forEach((item, i) => item.setAttribute('aria-selected', String(i === active)));
    items[active].scrollIntoView({block: 'nearest'});
  };

  const snippet = (text, terms) => {
    const lower = text.toLowerCase();
    const at = Math.min(...terms.map((t) => lower.indexOf(t)).filter((i) => i >= 0), text.length);
    const start = Math.max(0, at - 40);
    const end = Math.min(text.length, start + 160);

    return (start > 0 ? '…' : '') + highlight(text.slice(start, end), terms) + (end < text.length ? '…' : '');
  };

  const search = () => {
    const terms = input.value.toLowerCase().split(/\s+/).filter((t) => t !== '');

    if (terms.length === 0) {
      close();
      return;
    }

    if (index === null) {
      load();
      return;
    }

    const results = [];

    for (const section of index) {
      const heading = section.heading.toLowerCase();
      const title = section.title.toLowerCase();
      const text = section.text.toLowerCase();
      let score = 0;

      for (const term of terms) {
        const inHeading = heading.includes(term);
        const inTitle = title.includes(term);
        const count = text.split(term).length - 1;

        if (!inHeading && !inTitle && count === 0) {
          score = -1;
          break;
        }

        score += (inHeading ? 20 : 0) + (inTitle ? 5 : 0) + Math.min(count, 10);
      }

      if (score > 0) {
        results.push([score, section]);
      }
    }

    results.sort((a, b) => b[0] - a[0]);
    list.innerHTML = results.length === 0
      ? '<li class="empty">No result</li>'
      : results.slice(0, 12).map(([, s]) => `<li role="option" aria-selected="false"><a href="${s.url}">`
        + `<span class="where">${escape(s.title)}${s.heading === s.title ? '' : ' › ' + highlight(s.heading, terms)}</span>`
        + `<span class="excerpt">${snippet(s.text, terms)}</span></a></li>`).join('');
    list.hidden = false;
    input.setAttribute('aria-expanded', 'true');
    active = -1;
  };

  input.addEventListener('focus', () => { load(); if (input.value.trim() !== '') search(); });
  input.addEventListener('input', search);
  input.addEventListener('keydown', (event) => {
    if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
      event.preventDefault();
      choose(active + (event.key === 'ArrowDown' ? 1 : -1));
    } else if (event.key === 'Enter') {
      const link = list.querySelectorAll('[role="option"] a')[Math.max(active, 0)];

      if (link) {
        event.preventDefault();
        location.href = link.href;
        close();
      }
    } else if (event.key === 'Escape') {
      close();
      input.blur();
    }
  });
  list.addEventListener('mousedown', (event) => event.preventDefault());
  list.addEventListener('click', (event) => event.target.closest('a') && close());
  input.addEventListener('blur', close);
  document.addEventListener('keydown', (event) => {
    if (event.key === '/' && !event.ctrlKey && !event.metaKey && !event.altKey
      && !(event.target instanceof HTMLInputElement || event.target instanceof HTMLTextAreaElement || event.target.isContentEditable)) {
      event.preventDefault();
      input.focus();
      input.select();
    }
  });
})();

JS;

// the diagrams are drawn again with the colors of the new theme
const MERMAID_SCRIPT = <<<'JS'
import mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@11/dist/mermaid.esm.min.mjs';
const nodes = [...document.querySelectorAll('pre.mermaid')];
nodes.forEach((node) => node.dataset.source = node.textContent);
const render = () => {
  mermaid.initialize({startOnLoad: false, theme: document.documentElement.dataset.theme === 'dark' ? 'dark' : 'default'});
  nodes.forEach((node) => { node.removeAttribute('data-processed'); node.textContent = node.dataset.source; });
  mermaid.run({nodes});
};
render();
addEventListener('themechange', render);

JS;

const STYLE = <<<'CSS'
:root {
  color-scheme: light;
  --text: #1f2328; --muted: #59636e; --background: #fff; --surface: #f6f8fa; --border: #d1d9e0; --accent: #0969da;
  --sidebar: 17rem; --header: 3.25rem;
}
/* without javascript, the system preference */
@media (prefers-color-scheme: dark) {
  :root:not([data-theme]) { color-scheme: dark; --text: #e6edf3; --muted: #9198a1; --background: #0d1117; --surface: #151b23; --border: #3d444d; --accent: #4493f8; }
}
:root[data-theme="dark"] { color-scheme: dark; --text: #e6edf3; --muted: #9198a1; --background: #0d1117; --surface: #151b23; --border: #3d444d; --accent: #4493f8; }
* { box-sizing: border-box; }
html { scroll-padding-top: calc(var(--header) + 1rem); }
body { margin: 0; font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--text); background: var(--background); }
a { color: var(--accent); text-decoration: none; }
a:hover { text-decoration: underline; }
header { position: sticky; top: 0; z-index: 1; display: flex; align-items: center; justify-content: space-between; height: var(--header); padding: 0 1.5rem; background: var(--background); border-bottom: 1px solid var(--border); }
header .brand { display: flex; align-items: center; gap: .5rem; flex: none; font-weight: 600; color: var(--text); }
header .brand img { display: block; height: 1.75rem; width: auto; }
header .brand .logo-dark, :root[data-theme="dark"] header .brand .logo-light { display: none; }
:root[data-theme="dark"] header .brand .logo-dark { display: block; }
/* the narrow view: the symbol of the logo, the search box needs the width */
@media (max-width: 600px) { header .brand img { width: 1.75rem; object-fit: cover; object-position: left; } }
header .brand small { color: var(--muted); font-weight: 400; }
header .actions { display: flex; align-items: center; gap: 1rem; }
header .github { display: flex; color: var(--text); }
header .github:hover { color: var(--accent); }
.search { position: relative; flex: 0 1 26rem; margin: 0 1.5rem; }
.search input { width: 100%; height: 2rem; padding: 0 2rem 0 .75rem; border: 1px solid var(--border); border-radius: 6px; background: var(--surface); color: var(--text); font: inherit; font-size: .9rem; }
.search input:focus { outline: 2px solid var(--accent); outline-offset: -1px; background: var(--background); }
.search input::-webkit-search-cancel-button { display: none; }
.search kbd { position: absolute; top: 50%; right: .5rem; transform: translateY(-50%); padding: 0 .35rem; border: 1px solid var(--border); border-radius: 4px; color: var(--muted); font: .75rem/1.4 ui-monospace, SFMono-Regular, Menlo, monospace; pointer-events: none; }
.search input:focus + kbd { display: none; }
#search-results { position: absolute; top: calc(100% + .35rem); left: 0; right: 0; max-height: 70vh; overflow-y: auto; margin: 0; padding: .35rem; list-style: none; border: 1px solid var(--border); border-radius: 8px; background: var(--background); box-shadow: 0 8px 24px rgba(0, 0, 0, .2); }
#search-results li + li { margin-top: 0; }
#search-results a { display: block; padding: .45rem .6rem; border-radius: 6px; color: var(--text); }
#search-results a:hover, #search-results [aria-selected="true"] a { background: var(--surface); text-decoration: none; }
#search-results [aria-selected="true"] a { outline: 1px solid var(--accent); }
#search-results .where { display: block; font-weight: 600; font-size: .875rem; }
#search-results .excerpt { display: block; color: var(--muted); font-size: .8rem; line-height: 1.45; }
#search-results .empty { padding: .45rem .6rem; color: var(--muted); font-size: .875rem; }
#search-results mark { background: none; color: var(--accent); font-weight: 600; }
#theme-toggle { display: grid; place-items: center; width: 2rem; height: 2rem; padding: 0; border: 1px solid var(--border); border-radius: 6px; background: none; color: var(--text); cursor: pointer; }
#theme-toggle:hover { background: var(--surface); }
#theme-toggle:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
#theme-toggle svg { width: 1.1rem; height: 1.1rem; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; stroke-linejoin: round; }
#theme-toggle .sun, :root[data-theme="dark"] #theme-toggle .moon { display: none; }
:root[data-theme="dark"] #theme-toggle .sun { display: block; }
/* the button of the menu: in the narrow view only */
#menu-toggle { display: none; place-items: center; flex: none; width: 2rem; height: 2rem; padding: 0; border: 1px solid var(--border); border-radius: 6px; background: none; color: var(--text); cursor: pointer; }
#menu-toggle:hover { background: var(--surface); }
#menu-toggle:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
#menu-toggle svg { width: 1.1rem; height: 1.1rem; fill: none; stroke: currentColor; stroke-width: 2; stroke-linecap: round; }
#menu-toggle .close, .menu-open #menu-toggle .open { display: none; }
.menu-open #menu-toggle .close { display: inline; }
.layout { display: flex; }
nav { position: sticky; top: var(--header); flex: 0 0 var(--sidebar); height: calc(100vh - var(--header)); overflow-y: auto; padding: 1.5rem 1rem; border-right: 1px solid var(--border); font-size: .925rem; }
nav ul { list-style: none; margin: 0; padding: 0; }
nav li a { display: block; padding: .3rem .6rem; border-radius: 6px; color: var(--text); }
nav li a:hover { background: var(--surface); text-decoration: none; }
nav li.active > a { background: var(--surface); color: var(--accent); font-weight: 600; }
nav li ul { margin: .25rem 0 .5rem .6rem; padding-left: .6rem; border-left: 1px solid var(--border); }
nav li ul a { padding: .15rem .6rem; color: var(--muted); font-size: .875rem; }
main { flex: 1; min-width: 0; max-width: 60rem; padding: 2rem 3rem 4rem; }
h1, h2, h3, h4, h5, h6 { position: relative; line-height: 1.25; margin: 2rem 0 1rem; }
h1 { font-size: 2rem; margin-top: 0; }
h2 { font-size: 1.5rem; padding-bottom: .3rem; border-bottom: 1px solid var(--border); }
h3 { font-size: 1.25rem; }
.anchor { position: absolute; left: -1.1rem; padding-right: .3rem; opacity: 0; color: var(--muted); font-weight: 400; }
h1:hover .anchor, h2:hover .anchor, h3:hover .anchor, h4:hover .anchor, h5:hover .anchor, h6:hover .anchor { opacity: 1; text-decoration: none; }
p, ul, ol, blockquote, pre, .table { margin: 0 0 1rem; }
li + li { margin-top: .25rem; }
code { font: .875em/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace; }
:not(pre) > code { padding: .15em .35em; border-radius: 4px; background: var(--surface); border: 1px solid var(--border); }
pre { padding: 1rem; overflow-x: auto; border-radius: 8px; background: var(--surface) !important; border: 1px solid var(--border); }
pre code, pre[class*="language-"], code[class*="language-"] { text-shadow: none; background: none !important; font-size: .875rem; }
pre.mermaid { background: none !important; border: 0; text-align: center; }
blockquote { margin-left: 0; padding: .5rem 1rem; color: var(--muted); border-left: 4px solid var(--border); }
blockquote > :last-child { margin-bottom: 0; }
.table { overflow-x: auto; }
table { border-collapse: collapse; font-size: .925rem; }
th, td { padding: .4rem .75rem; border: 1px solid var(--border); vertical-align: top; }
th { background: var(--surface); text-align: left; }
/* the rows: hovered, and highlighted by a click */
main .table tbody tr { cursor: pointer; }
/* the headers sort the rows: the arrow of the order */
main .table thead th { cursor: pointer; user-select: none; white-space: nowrap; }
main .table thead th:hover { color: var(--accent); }
main .table thead th:focus-visible { outline: 2px solid var(--accent); outline-offset: -2px; }
main .table thead th::after { content: "↕"; margin-left: .35rem; color: var(--muted); opacity: .5; font-size: .8em; }
main .table thead th[aria-sort="ascending"]::after { content: "↑"; color: var(--accent); opacity: 1; }
main .table thead th[aria-sort="descending"]::after { content: "↓"; color: var(--accent); opacity: 1; }
main .table tbody tr:hover td { background: var(--surface); }
main .table tbody tr.selected td { background: color-mix(in srgb, var(--accent) 14%, var(--background)); box-shadow: inset 0 1px 0 var(--accent), inset 0 -1px 0 var(--accent); }
hr { border: 0; border-top: 1px solid var(--border); margin: 2rem 0; }
img { max-width: 100%; }
.pager { display: flex; justify-content: space-between; gap: 1rem; margin-top: 3rem; padding-top: 1.5rem; border-top: 1px solid var(--border); }
.pager a { display: block; padding: .6rem 1rem; border: 1px solid var(--border); border-radius: 8px; }
.pager a:hover { border-color: var(--accent); text-decoration: none; }
.pager small { display: block; color: var(--muted); font-size: .75rem; }
.pager .next { margin-left: auto; text-align: right; }
@media (max-width: 50rem) {
  .layout { display: block; }
  #menu-toggle { display: grid; }
  /* the menu: hidden, shown by the button below the header, above the page */
  nav { display: none; position: fixed; top: var(--header); left: 0; right: 0; bottom: 0; z-index: 2; height: auto; background: var(--background); border-right: 0; }
  .menu-open nav { display: block; }
  .menu-open { overflow: hidden; }
  header { gap: .75rem; padding: 0 1rem; }
  .search { margin: 0; }
  .search kbd { display: none; }
  main { padding: 1.5rem 1.25rem 3rem; }
  .anchor { display: none; }
}
CSS;

[$index, $readme] = read_guide("$files/index.md");
$guides = array_map(fn (string $child) => basename($child), $index['children'] ?? []);

foreach (glob("$files/*.md") as $file) {
    if (basename($file) !== 'index.md' && !in_array(basename($file), $guides, true)) {
        fwrite(STDERR, 'warning: ' . basename($file) . " is not a child of files/index.md: it is not published\n");
    }
}

// the pages: the markdown file, the html file, the title, the content
$pages = ['index.md' => ['index.html', $index['title'] ?? 'Guide', $readme]];

foreach ($guides as $guide) {
    [$meta, $content] = read_guide("$files/$guide");
    $pages[$guide] = [basename($guide, '.md') . '.html', $meta['title'] ?? basename($guide, '.md'), $content];
}

$pages['api.md'] = ['api.html', 'API reference', api("$root/src/stubs")];

// the links to the guides are links to the pages
$current = '';
$markdown = new Markdown(function (string $url) use (&$pages, &$current): string {
    if ($url === '../docs/api.html' || $url === './api.md' || $url === './api.html') {
        return './api.html';
    }

    if (str_starts_with($url, '#')) {
        return $url;
    }

    if (preg_match('#^(?:\./)?([\w.-]*?)(\.md)?(\#.*)?$#', $url, $m) && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $url)) {
        if ($m[1] === '' || $m[1] === '.') {
            return './index.html' . ($m[3] ?? '');
        }

        if (($m[2] ?? '') === '.md') {
            if (isset($pages["$m[1].md"])) {
                return "./{$pages["$m[1].md"][0]}" . ($m[3] ?? '');
            }

            fwrite(STDERR, "warning: $current: the link $url is not a page of the documentation\n");
        }
    }

    return $url;
});

// the generated files replace the previous ones
if (is_dir($docs)) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($docs, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
} else {
    mkdir($docs, 0777, true);
}

$navigation = array_combine(array_column($pages, 0), array_column($pages, 1));
$search = [];
$names = array_keys($pages);

foreach ($names as $position => $name) {
    [$file, $title, $content] = $pages[$name];
    $current = $name;
    $html = $markdown->convert($content);
    $previous = $position > 0 ? $pages[$names[$position - 1]] : [];
    $next = $position < count($names) - 1 ? $pages[$names[$position + 1]] : [];

    file_put_contents("$docs/$file", page($title, $html, $file, $navigation, $markdown->headings, $previous, $next, $version));
    array_push($search, ...search_sections($file, $title, $html));
}

file_put_contents("$docs/style.css", STYLE . "\n");

// the logo of the header and the favicon
if (!is_dir("$docs/assets")) {
    mkdir("$docs/assets", 0755, true);
}

foreach (['logo.svg', 'logo-dark.svg', 'favicon.svg'] as $image) {
    copy("$root/files/assets/$image", "$docs/assets/$image");
}
file_put_contents("$docs/search-index.js", 'window.SEARCH_INDEX = ' . json_encode($search, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . ";\n");

// the interactive report of the benchmark, linked by the performance page
$report = "$root/benchmark/results/benchmark.html";

if (is_file($report)) {
    copy($report, "$docs/benchmark.html");
} else {
    fwrite(STDERR, "warning: benchmark/results/benchmark.html is missing (npm run benchmark): docs/benchmark.html is not published\n");
}
file_put_contents("$docs/.nojekyll", '');

echo 'docs/: ', count($pages), " pages\n";
