<?php
/**
 * The functions shared by the documentation builds (build-docs.php, build-html.php): the guides of files/ and the API
 * reference generated from the stubs of the extension (src/stubs).
 */

declare(strict_types=1);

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

/**
 * the example of a function or of a class of the API reference: files/api/<name>.md, its php blocks and their outputs
 * (run by scripts/run-examples.php)
 */
function api_example(string $examples, string $name): string
{
    $file = "$examples/$name.md";

    return is_file($file) ? "**Example**\n\n" . trim(file_get_contents($file)) . "\n\n" : '';
}

/** the API reference, from the stubs and the examples of files/api */
function api(string $stubs, ?string $examples = null): string
{
    $examples ??= dirname($stubs, 2) . '/files/api';
    $declarations = read_stubs("$stubs/css_parser.stub.php");
    $enums = read_stubs("$stubs/enums.stub.php");

    $markdown = "# API reference\n\nThe API of the extension, in the namespace `TBela\\CSS`. This page is generated from `src/stubs`; edit the stubs and the examples in `files/api` rather than editing generated output. The options of the functions are the options of the "
        . "JavaScript library: see its [documentation](https://tbela99.github.io/css-parser/docs/).\n\n";

    $markdown .= "## Functions\n\n";

    foreach ($declarations as $declaration) {
        if ($declaration['kind'] === 'function') {
            $markdown .= "### {$declaration['name']}()\n\n```php\n{$declaration['signature']}\n```\n\n{$declaration['doc']}\n\n";
            $markdown .= api_example($examples, $declaration['name']);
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
        $markdown .= api_example($examples, $declaration['name']);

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
