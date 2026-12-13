<?php

/**
 * Writes languages/echo-robots-guard.pot from the plugin's PHP source.
 *
 * Usage: php bin/make-pot.php [--check]
 *
 * It reads the plugin header and every gettext call with the
 * echo-robots-guard text domain in the main file, src/ and mu-loader/, using
 * PHP's own tokenizer, so it needs no WordPress and no WP-CLI. With --check
 * it writes nothing and exits 1 when the committed file is out of date.
 * `wp i18n make-pot . languages/echo-robots-guard.pot` gives an equivalent
 * template.
 */

declare(strict_types=1);

namespace IndianOpinion\EchoRobotsGuard\Tools;

const DOMAIN = 'echo-robots-guard';

/**
 * Function name => argument roles, in order: s = singular, p = plural,
 * c = context, n = number (ignored), d = domain.
 */
const KEYWORDS = [
    '__' => 'sd',
    '_e' => 'sd',
    'esc_html__' => 'sd',
    'esc_html_e' => 'sd',
    'esc_attr__' => 'sd',
    'esc_attr_e' => 'sd',
    '_x' => 'scd',
    '_ex' => 'scd',
    'esc_html_x' => 'scd',
    'esc_attr_x' => 'scd',
    '_n' => 'spnd',
    '_nx' => 'spncd',
    '_n_noop' => 'spd',
    '_nx_noop' => 'spcd',
];

/**
 * @param array<string, array{msgid: string, plural: ?string, context: ?string, refs: list<string>, comments: list<string>}> $entries
 * @return array<string, array{msgid: string, plural: ?string, context: ?string, refs: list<string>, comments: list<string>}>
 */
function extract_file(string $path, string $relative, array $entries): array
{
    $tokens = token_get_all((string) file_get_contents($path));
    $count = count($tokens);
    $comment = null;
    for ($i = 0; $i < $count; $i++) {
        $token = $tokens[$i];
        if (is_array($token) && ($token[0] === T_COMMENT || $token[0] === T_DOC_COMMENT)) {
            if (preg_match('#translators:\s*(.+?)\s*(\*/)?$#s', $token[1], $m) === 1) {
                $comment = 'translators: ' . trim(preg_replace('/\s+/', ' ', $m[1]) ?? $m[1]);
            }
            continue;
        }
        if (!is_array($token) || $token[0] !== T_STRING || !isset(KEYWORDS[$token[1]])) {
            continue;
        }
        $prev = $i - 1;
        while ($prev >= 0 && is_array($tokens[$prev]) && $tokens[$prev][0] === T_WHITESPACE) {
            $prev--;
        }
        if ($prev >= 0 && is_array($tokens[$prev]) && in_array($tokens[$prev][0], [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
            continue;
        }
        $line = $token[2];
        $j = $i + 1;
        while ($j < $count && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
            $j++;
        }
        if (($tokens[$j] ?? null) !== '(') {
            continue;
        }
        [$args, $end] = arguments($tokens, $j);
        $i = $end;
        $roles = KEYWORDS[$token[1]];
        $values = [];
        foreach (str_split($roles) as $k => $role) {
            $values[$role] = $args[$k] ?? null;
        }
        if (($values['d'] ?? null) !== DOMAIN || !is_string($values['s'] ?? null)) {
            $comment = null;
            continue;
        }
        $key = ($values['c'] ?? '') . "\x04" . $values['s'];
        $entries[$key] ??= [
            'msgid' => $values['s'],
            'plural' => $values['p'] ?? null,
            'context' => $values['c'] ?? null,
            'refs' => [],
            'comments' => [],
        ];
        $entries[$key]['refs'][] = $relative . ':' . $line;
        if ($comment !== null && !in_array($comment, $entries[$key]['comments'], true)) {
            $entries[$key]['comments'][] = $comment;
        }
        $comment = null;
    }

    return $entries;
}

/**
 * Reads the arguments of a call starting at the opening parenthesis. An
 * argument made only of string literals joined with "." becomes a string;
 * anything else becomes null.
 *
 * @param array<int, mixed> $tokens
 * @return array{0: list<?string>, 1: int}
 */
function arguments(array $tokens, int $open): array
{
    $args = [];
    $current = '';
    $literal = true;
    $empty = true;
    $depth = 0;
    $count = count($tokens);
    for ($k = $open; $k < $count; $k++) {
        $t = $tokens[$k];
        $text = is_array($t) ? $t[1] : $t;
        if ($text === '(' || $text === '[' || $text === '{') {
            $depth++;
            if ($depth === 1) {
                continue;
            }
        }
        if ($text === ')' || $text === ']' || $text === '}') {
            $depth--;
            if ($depth === 0) {
                if (!$empty) {
                    $args[] = $literal ? $current : null;
                }

                return [$args, $k];
            }
        }
        if ($depth === 1 && $text === ',') {
            $args[] = ($literal && !$empty) ? $current : null;
            $current = '';
            $literal = true;
            $empty = true;
            continue;
        }
        if (is_array($t) && in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            continue;
        }
        $empty = false;
        if ($depth === 1 && is_array($t) && $t[0] === T_CONSTANT_ENCAPSED_STRING) {
            $current .= unquote($t[1]);
        } elseif ($depth === 1 && $text === '.') {
            continue;
        } else {
            $literal = false;
        }
    }

    return [$args, $count - 1];
}

function unquote(string $literal): string
{
    $quote = $literal[0];
    $body = substr($literal, 1, -1);
    if ($quote === "'") {
        return str_replace(["\\\\", "\\'"], ["\\", "'"], $body);
    }

    return stripcslashes($body);
}

function po_string(string $value): string
{
    $escaped = addcslashes($value, "\\\"\t\r");
    if (!str_contains($value, "\n")) {
        return '"' . str_replace("\n", '\\n', $escaped) . '"';
    }
    $lines = explode("\n", $escaped);
    $out = "\"\"\n";
    foreach ($lines as $n => $line) {
        $out .= '"' . $line . ($n < count($lines) - 1 ? '\\n' : '') . "\"\n";
    }

    return rtrim($out, "\n");
}

/**
 * @return list<array{0: string, 1: string}> header label => value
 */
function plugin_header(string $file): array
{
    $source = (string) file_get_contents($file);
    $out = [];
    foreach (['Plugin Name', 'Plugin URI', 'Description', 'Author', 'Author URI'] as $label) {
        if (preg_match('/^[ \t\/*#@]*' . preg_quote($label, '/') . ':(.*)$/mi', $source, $m) === 1 && trim($m[1]) !== '') {
            $out[] = [$label, trim($m[1])];
        }
    }

    return $out;
}

function build(string $root): string
{
    $main = $root . '/echo-robots-guard.php';
    $files = [$main];
    foreach (['src', 'mu-loader'] as $dir) {
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/' . $dir, \FilesystemIterator::SKIP_DOTS));
        $found = [];
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $found[] = $file->getPathname();
            }
        }
        sort($found);
        $files = array_merge($files, $found);
    }
    $version = '';
    if (preg_match('/^[ \t\/*#@]*Version:(.*)$/mi', (string) file_get_contents($main), $m) === 1) {
        $version = trim($m[1]);
    }

    $out = "# Copyright (c) 2026 Indian Opinion\n"
        . "# This file is distributed under the MIT licence.\n"
        . "msgid \"\"\n"
        . "msgstr \"\"\n"
        . '"Project-Id-Version: Echo Robots Guard ' . $version . "\\n\"\n"
        . "\"Report-Msgid-Bugs-To: https://github.com/IndianOpinion/echo-robots-guard/issues\\n\"\n"
        . "\"MIME-Version: 1.0\\n\"\n"
        . "\"Content-Type: text/plain; charset=UTF-8\\n\"\n"
        . "\"Content-Transfer-Encoding: 8bit\\n\"\n"
        . "\"X-Domain: " . DOMAIN . "\\n\"\n";

    // Header strings come first; a string also used in code is one entry.
    $entries = [];
    foreach (plugin_header($main) as [$label, $value]) {
        $key = "\x04" . $value;
        $entries[$key] ??= ['msgid' => $value, 'plural' => null, 'context' => null, 'refs' => [], 'comments' => []];
        $entries[$key]['comments'][] = $label . ' of the plugin';
        if (!in_array('echo-robots-guard.php', $entries[$key]['refs'], true)) {
            $entries[$key]['refs'][] = 'echo-robots-guard.php';
        }
    }
    foreach ($files as $file) {
        $entries = extract_file($file, ltrim(substr($file, strlen($root)), '/'), $entries);
    }
    foreach ($entries as $entry) {
        $out .= "\n";
        foreach ($entry['comments'] as $c) {
            $out .= '#. ' . $c . "\n";
        }
        foreach ($entry['refs'] as $ref) {
            $out .= '#: ' . $ref . "\n";
        }
        if (preg_match('/%(\d+\$)?[-+ 0\'#]*\d*(\.\d+)?[bcdeEfFgGosuxX]/', $entry['msgid']) === 1) {
            $out .= "#, php-format\n";
        }
        if ($entry['context'] !== null) {
            $out .= 'msgctxt ' . po_string($entry['context']) . "\n";
        }
        $out .= 'msgid ' . po_string($entry['msgid']) . "\n";
        if ($entry['plural'] !== null) {
            $out .= 'msgid_plural ' . po_string($entry['plural']) . "\n"
                . "msgstr[0] \"\"\n"
                . "msgstr[1] \"\"\n";
        } else {
            $out .= "msgstr \"\"\n";
        }
    }

    return $out;
}

$root = dirname(__DIR__);
$target = $root . '/languages/' . DOMAIN . '.pot';
$pot = build($root);
if (in_array('--check', $argv ?? [], true)) {
    $current = is_file($target) ? (string) file_get_contents($target) : '';
    if ($current !== $pot) {
        fwrite(STDERR, "languages/" . DOMAIN . ".pot is out of date. Run: php bin/make-pot.php\n");
        exit(1);
    }
    fwrite(STDOUT, "languages/" . DOMAIN . ".pot is current.\n");
    exit(0);
}
file_put_contents($target, $pot);
fwrite(STDOUT, 'Wrote languages/' . DOMAIN . '.pot (' . substr_count($pot, "\nmsgid ") . " strings).\n");
