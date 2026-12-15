<?php
declare(strict_types=1);

/**
 * Izrađuje HTML verzije dokumentacije za čitanje u pregledniku (dvoklik na datoteku):
 *   docs/DIJAGRAMI.md        -> docs/dijagrami.html
 *   docs/OBJASNJENJE-KODA.md -> docs/objasnjenje-koda.html
 *   docs/ER-dijagram.md      -> docs/er-dijagram.html
 * Pokretanje:  php bin/docs-html.php
 *
 * Podržan je samo Markdown koji ti dokumenti koriste: naslovi, odlomci, liste (i jedna razina ugniježđene liste),
 * tablice, blokovi koda, ```mermaid dijagrami, `kod`, **podebljano** i poveznice.
 * Mermaid se učitava s CDN-a, pa za crtanje dijagrama treba internet.
 */
if (PHP_SAPI !== 'cli') {
    exit('Samo za naredbeni redak.');
}

const DOCS = [
    'DIJAGRAMI.md'        => ['dijagrami.html', 'QuizHub – dijagrami'],
    'OBJASNJENJE-KODA.md' => ['objasnjenje-koda.html', 'QuizHub – objašnjenje koda'],
    'ER-dijagram.md'      => ['er-dijagram.html', 'QuizHub – baza podataka'],
];

$root = dirname(__DIR__);
foreach (DOCS as $source => [$target, $title]) {
    $html = convert((string) file_get_contents("$root/docs/$source"), $title);
    file_put_contents("$root/docs/$target", $html);
    echo "Izrađeno: docs/$target\n";
}

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function inline(string $s): string
{
    $s = h($s);
    $s = preg_replace('/`([^`]+)`/', '<code>$1</code>', $s);
    $s = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $s);
    $s = preg_replace('/(?<![\w*])\*([^*\s][^*]*?)\*(?![\w*])/u', '<em>$1</em>', $s);
    $s = preg_replace_callback('/\[([^\]]+)\]\(([^)\s]+)\)/', static function (array $m): string {
        // Poveznice među dokumentima vode na njihove HTML verzije, ako postoje.
        $href = html_entity_decode($m[2]);
        $target = DOCS[$href][0] ?? $href;
        return '<a href="' . h($target) . '">' . $m[1] . '</a>';
    }, $s);
    return $s;
}

function anchor(string $text): string
{
    $ascii = iconv('UTF-8', 'ASCII//TRANSLIT', $text) ?: $text;
    return trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($ascii)), '-');
}

function convert(string $markdown, string $title): string
{
    $lines = preg_split('/\R/', $markdown);
    $out = $toc = $para = [];
    $flush = static function () use (&$para, &$out): void {
        if ($para !== []) {
            $out[] = '<p>' . inline(implode(' ', $para)) . '</p>';
            $para = [];
        }
    };

    for ($i = 0, $n = count($lines); $i < $n; $i++) {
        $line = $lines[$i];

        if (str_starts_with(ltrim($line), '```')) {                 // blok koda ili dijagram
            $flush();
            $lang = trim(substr(ltrim($line), 3));
            $code = [];
            while (++$i < $n && !str_starts_with(ltrim($lines[$i]), '```')) {
                $code[] = $lines[$i];
            }
            $body = h(implode("\n", $code));
            $out[] = $lang === 'mermaid'
                ? "<div class=\"diagram\"><pre class=\"mermaid\">$body</pre></div>"
                : "<pre class=\"code\"><code>$body</code></pre>";
            continue;
        }
        if (preg_match('/^(#{1,4})\s+(.*)$/', $line, $m)) {         // naslovi
            $flush();
            $level = strlen($m[1]);
            $id = anchor($m[2]);
            if ($level === 2) {
                $toc[] = "<a href=\"#$id\">" . inline($m[2]) . '</a>';
            }
            $out[] = "<h$level id=\"$id\">" . inline($m[2]) . "</h$level>";
            continue;
        }
        if (str_starts_with($line, '|')) {                          // tablica
            $flush();
            $rows = [];
            for (; $i < $n && str_starts_with($lines[$i], '|'); $i++) {
                $rows[] = array_map('trim', explode('|', trim($lines[$i], '|')));
            }
            $i--;
            $html = '<div class="table"><table><thead><tr>';
            foreach ($rows[0] as $c) {
                $html .= '<th>' . inline($c) . '</th>';
            }
            $html .= '</tr></thead><tbody>';
            foreach (array_slice($rows, 2) as $r) {
                $html .= '<tr>' . implode('', array_map(static fn ($c) => '<td>' . inline($c) . '</td>', $r)) . '</tr>';
            }
            $out[] = $html . '</tbody></table></div>';
            continue;
        }
        if (preg_match('/^(-|\d+\.)\s+/', $line)) {                 // lista (+ jedna razina ugniježđene)
            $flush();
            $tag = $line[0] === '-' ? 'ul' : 'ol';
            $items = [];
            for (; $i < $n; $i++) {
                if (preg_match('/^(-|\d+\.)\s+(.*)$/', $lines[$i], $mm)) {
                    $items[] = ['text' => inline($mm[2]), 'sub' => []];
                } elseif (preg_match('/^\s{2,}-\s+(.*)$/', $lines[$i], $mm) && $items !== []) {
                    $items[count($items) - 1]['sub'][] = inline($mm[1]);
                } else {
                    break;
                }
            }
            $i--;
            $html = "<$tag>";
            foreach ($items as $item) {
                $html .= '<li>' . $item['text'];
                if ($item['sub'] !== []) {
                    $html .= '<ul><li>' . implode('</li><li>', $item['sub']) . '</li></ul>';
                }
                $html .= '</li>';
            }
            $out[] = $html . "</$tag>";
            continue;
        }
        if (trim($line) === '---') {
            $flush();
            $out[] = '<hr>';
            continue;
        }
        if (trim($line) === '') {
            $flush();
            continue;
        }
        $para[] = trim($line);
    }
    $flush();

    // Prva numerirana lista u dokumentu je sadržaj: zamjenjuje se poveznicama na poglavlja.
    $body = preg_replace('#<ol>.*?</ol>#s', '<nav class="toc"><ol><li>' . implode('</li><li>', $toc) . '</li></ol></nav>',
        implode("\n", $out), 1);
    $mermaid = str_contains($body, 'class="mermaid"')
        ? "<script type=\"module\">\nimport mermaid from 'https://cdn.jsdelivr.net/npm/mermaid@11.4.1/dist/mermaid.esm.min.mjs';\n"
          . "mermaid.initialize({ startOnLoad: true, theme: 'default', securityLevel: 'strict' });\n</script>"
        : '';
    $title = h($title);

    return <<<HTML
<!doctype html>
<html lang="hr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>$title</title>
<!-- Izrađeno naredbom: php bin/docs-html.php (ne uređivati ručno; izvor je .md datoteka u docs/) -->
<style>
:root { --bg: #f6f7fb; --card: #fff; --text: #1f2430; --muted: #5b6275; --line: #dfe2ec; --accent: #4f46e5; --code: #f0f1f6; }
@media (prefers-color-scheme: dark) { :root { --bg: #14161f; --card: #1c1f2b; --text: #e6e8ef; --muted: #a3a9bd; --line: #2e3243; --accent: #8b85ff; --code: #232737; } }
* { box-sizing: border-box; }
body { margin: 0; background: var(--bg); color: var(--text); font: 16px/1.6 system-ui, -apple-system, "Segoe UI", sans-serif; }
main { max-width: 1100px; margin: 0 auto; padding: 32px 16px 64px; }
h1 { font-size: 2rem; margin: 0 0 .5rem; }
h2 { margin: 2.5rem 0 .75rem; padding-top: 1rem; border-top: 1px solid var(--line); }
h3 { margin: 1.75rem 0 .5rem; }
a { color: var(--accent); }
code { background: var(--code); border-radius: 4px; padding: 0 .3em; font-size: .9em; }
pre.code { background: var(--code); border: 1px solid var(--line); border-radius: 10px; padding: 14px 16px; overflow-x: auto; }
pre.code code { padding: 0; background: none; }
.diagram { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 16px; margin: 1rem 0; overflow-x: auto; }
.diagram pre { margin: 0; text-align: center; }
.table { overflow-x: auto; }
table { border-collapse: collapse; width: 100%; background: var(--card); margin: .75rem 0; }
th, td { border: 1px solid var(--line); padding: .5rem .65rem; text-align: left; vertical-align: top; }
th { background: var(--bg); }
li { margin: .2rem 0; }
.toc { background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: .5rem 1rem; }
.toc ol { columns: 2; margin: .5rem 0; padding-left: .25rem; list-style: none; }   /* naslovi već imaju broj */
@media (max-width: 700px) { .toc ol { columns: 1; } }
</style>
</head>
<body>
<main>
$body
</main>
$mermaid
</body>
</html>
HTML;
}
