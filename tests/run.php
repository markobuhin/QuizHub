<?php
declare(strict_types=1);

/**
 * Automatizirani testovi ključne poslovne logike (bez baze i bez vanjskih biblioteka).
 * Pokretanje:  php tests/run.php
 *   - bodovanje odgovora (App\Models\Attempt::grade)
 *   - provjera JSON Scheme (App\Core\JsonSchema)
 *   - pretvaranje u XML (App\Core\ApiResponse::toXml)
 *   - provjera unosa pitanja (App\Services\QuestionInput)
 *   - sanitizacija HTML-a (App\Core\HtmlSanitizer)
 *   - tekst automatske novosti "Kviz dana" (App\Services\DailyAnnouncement::text)
 *   - vidljivost kviza "samo za prijatelje" (App\Models\Quiz::canView, dio bez baze)
 */

if (PHP_SAPI !== 'cli') {
    exit('Samo za naredbeni redak.');
}
define('ROOT_PATH', dirname(__DIR__));
spl_autoload_register(static function (string $class): void {
    $file = ROOT_PATH . '/src/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (str_starts_with($class, 'App\\') && is_file($file)) {
        require $file;
    }
});

use App\Core\ApiResponse;
use App\Core\HtmlSanitizer;
use App\Core\JsonSchema;
use App\Models\Attempt;
use App\Services\DailyAnnouncement;
use App\Services\QuestionInput;
use App\Services\QuizAnnouncement;

$passed = 0;
$failed = 0;
function check(string $name, bool $ok): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? "  OK    " : "  GREŠKA ") . $name . PHP_EOL;
}

// ---------- bodovanje ----------
echo "Bodovanje odgovora\n";
$single = ['type' => 'single_choice', 'answers' => [
    ['id' => 1, 'answer_text' => 'Augustus', 'is_correct' => 1],
    ['id' => 2, 'answer_text' => 'Neron', 'is_correct' => 0],
]];
check('jedan točan: točan odgovor', Attempt::grade($single, '1')[1] === true);
check('jedan točan: netočan odgovor', Attempt::grade($single, '2')[1] === false);
check('jedan točan: id odgovora iz drugog pitanja se ne priznaje', Attempt::grade($single, '99') === [null, false]);
check('jedan točan: bez odgovora', Attempt::grade($single, null) === [null, false]);
check('jedan točan: niz umjesto vrijednosti se odbija', Attempt::grade($single, ['1'])[1] === false);

$multi = ['type' => 'multiple_choice', 'answers' => [
    ['id' => 5, 'answer_text' => 'Hadrijan', 'is_correct' => 1],
    ['id' => 6, 'answer_text' => 'Trajan', 'is_correct' => 1],
    ['id' => 7, 'answer_text' => 'Hanibal', 'is_correct' => 0],
]];
check('više točnih: svi točni (bilo koji redoslijed)', Attempt::grade($multi, ['6', '5'])[1] === true);
check('više točnih: samo dio točnih nije točno', Attempt::grade($multi, ['5'])[1] === false);
check('više točnih: točni + netočan nije točno', Attempt::grade($multi, ['5', '6', '7'])[1] === false);
check('više točnih: duplikati se ignoriraju', Attempt::grade($multi, ['5', '5', '6'])[1] === true);

$fill = ['type' => 'fill_in', 'answers' => [
    ['id' => 9, 'answer_text' => 'Mliječna staza', 'is_correct' => 1],
    ['id' => 10, 'answer_text' => 'Mlijecna staza', 'is_correct' => 1],
]];
check('nadopunjavanje: velika/mala slova i razmaci', Attempt::grade($fill, '  MLIJEČNA   staza ')[1] === true);
check('nadopunjavanje: alternativni odgovor', Attempt::grade($fill, 'mlijecna staza')[1] === true);
check('nadopunjavanje: pogrešan odgovor', Attempt::grade($fill, 'Andromeda')[1] === false);
check('nadopunjavanje: prazan odgovor', Attempt::grade($fill, '   ') === [null, false]);

// ---------- JSON Schema ----------
echo "JSON Schema\n";
$schema = JsonSchema::fromFile(ROOT_PATH . '/docs/schemas/quiz-create.schema.json');
$valid = json_decode((string) file_get_contents(ROOT_PATH . '/docs/examples/quiz-valid.json'), true);
$invalid = json_decode((string) file_get_contents(ROOT_PATH . '/docs/examples/quiz-invalid.json'), true);
check('valjani primjer prolazi', $schema->validate($valid) === []);
$errors = $schema->validate($invalid);
check('nevaljani primjer: nedostaje summary', isset($errors['summary']));
check('nevaljani primjer: prekratak title', isset($errors['title']));
check('nevaljani primjer: category_id nije integer', isset($errors['category_id']));
check('nevaljani primjer: time_limit_seconds ispod minimuma', isset($errors['time_limit_seconds']));
check('nevaljani primjer: nedopušteno polje author_id', isset($errors['author_id']));
check('tijelo koje nije objekt se odbija', $schema->validate([1, 2]) !== []);
$update = JsonSchema::fromFile(ROOT_PATH . '/docs/schemas/quiz-update.schema.json');
check('PATCH: prazan objekt se odbija', $update->validate([]) !== []);
check('PATCH: nedopušten status se odbija', isset($update->validate(['status' => 'obrisan'])['status']));
check('PATCH: null za vremensko ograničenje je dopušten', $update->validate(['time_limit_seconds' => null]) === []);

// ---------- XML ----------
echo "XML izlaz\n";
$xml = ApiResponse::toXml(['data' => [['id' => 1, 'title' => 'A & <B>', 'image_url' => null]]]);
$doc = new DOMDocument();
check('XML je dobro oblikovan', $doc->loadXML($xml, LIBXML_NONET) === true);
check('posebni znakovi su escapirani', $doc->getElementsByTagName('title')->item(0)?->textContent === 'A & <B>');
check('null je označen atributom nil', $doc->getElementsByTagName('image_url')->item(0)?->getAttribute('nil') === 'true');

// ---------- provjera unosa pitanja (obrazac pitanja i obrazac "Novi kviz") ----------
echo "Provjera unosa pitanja\n";
$q = static fn (array $in): array => QuestionInput::parse($in + ['answers' => [], 'correct' => [], 'accepted' => '', 'approved' => true]);
[, $ans, $err] = $q(['type' => 'single_choice', 'question_text' => 'Najveći planet?', 'answers' => ['Mars', 'Jupiter', ''], 'correct' => ['1']]);
check('ispravno pitanje s jednim točnim odgovorom', $err === [] && count($ans) === 2 && $ans[1]['correct'] === true);
[, , $err] = $q(['type' => 'single_choice', 'question_text' => 'X?', 'answers' => ['A', 'B'], 'correct' => ['0', '1']]);
check('jedan točan: odbija dva označena odgovora', isset($err['answers']));
[, , $err] = $q(['type' => 'multiple_choice', 'question_text' => 'X?', 'answers' => ['A', 'B'], 'correct' => ['0', '1']]);
check('više točnih: odbija kad su svi označeni', isset($err['answers']));
[, $ans, $err] = $q(['type' => 'fill_in', 'question_text' => 'Naša zvijezda?', 'accepted' => "Sunce\nsunce\n\nSol"]);
check('nadopunjavanje: duplikati i prazni retci se uklanjaju', $err === [] && count($ans) === 2);
[, , $err] = $q(['type' => 'hack', 'question_text' => '']);
check('odbija nepoznatu vrstu i prazan tekst', isset($err['type'], $err['question_text']));
check('prazan blok pitanja se prepoznaje', QuestionInput::isBlank(['question_text' => ' ', 'answers' => ['', ' '], 'accepted' => '']));
check('blok s ijednim odgovorom nije prazan', !QuestionInput::isBlank(['question_text' => '', 'answers' => ['', 'A']]));

// ---------- tekst novosti "Kviz dana" ----------
echo "Novost Kviz dana\n";
$dt = DailyAnnouncement::text(['title' => 'Rim & <Kartaga>', 'summary' => 'Kratko.', 'category' => 'Povijest'], '2026-12-15');
check('naslov sadrži datum i naziv kviza', $dt['title'] === 'Kviz dana 15.12.2026.: Rim & <Kartaga>');
check('sadržaj escapea HTML iz naziva kviza', str_contains($dt['content'], 'Rim &amp; &lt;Kartaga&gt;') && !str_contains($dt['content'], '<Kartaga>'));
check('sadržaj navodi kategoriju i sažetak', str_contains($dt['content'], '(Povijest)') && str_contains($dt['content'], 'Kratko.'));
check('predugi naslov se skraćuje na 150 znakova', mb_strlen(DailyAnnouncement::text(['title' => str_repeat('a', 200)], '2026-12-15')['title']) === 150);

echo "Novost Novi kviz (objava administratora)\n";
$nt = QuizAnnouncement::text(['title' => 'Otoci <b>', 'summary' => 'Jadran.', 'category' => 'Geografija']);
check('naslov "Novi kviz: ..." bez escapeanja (escapea ga prikaz)', $nt['title'] === 'Novi kviz: Otoci <b>');
check('sadržaj escapea naziv i navodi kategoriju i sažetak', str_contains($nt['content'], 'Otoci &lt;b&gt;') && str_contains($nt['content'], '(Geografija)') && str_contains($nt['content'], 'Jadran.'));

// ---------- vidljivost kviza "samo za prijatelje" (dio bez baze) ----------
echo "Kviz samo za prijatelje\n";
$priv = ['friends_only' => 1, 'author_id' => 7];
check('javni kviz vide svi, i neprijavljeni', \App\Models\Quiz::canView(['friends_only' => 0, 'author_id' => 7], null));
check('kviz samo za prijatelje: neprijavljeni ga ne vidi', !\App\Models\Quiz::canView($priv, null));
check('kviz samo za prijatelje: autor ga vidi', \App\Models\Quiz::canView($priv, ['id' => 7, 'role' => 'creator']));
check('kviz samo za prijatelje: administrator ga vidi', \App\Models\Quiz::canView($priv, ['id' => 1, 'role' => 'admin']));

// ---------- sanitizacija ----------
echo "Sanitizacija HTML-a\n";
$clean = HtmlSanitizer::clean('<p onclick="x()">Hi<script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">l</a></p>');
check('uklanja <script>', !str_contains($clean, 'script'));
check('uklanja on* atribute', !str_contains($clean, 'onclick') && !str_contains($clean, 'onerror'));
check('uklanja javascript: poveznice', !str_contains(strtolower($clean), 'javascript:'));
check('zadržava dopuštene oznake', str_contains(HtmlSanitizer::clean('<p><strong>x</strong></p>'), '<strong>x</strong>'));

// ---------- OpenAPI specifikacija ----------
echo "OpenAPI specifikacija\n";
$spec = json_decode((string) file_get_contents(ROOT_PATH . '/docs/openapi.json'), true);
check('docs/openapi.json je ispravan JSON (OpenAPI 3.1)', is_array($spec) && ($spec['openapi'] ?? '') === '3.1.0');
// Svaka API ruta iz public/index.php mora biti dokumentirana (osim same specifikacije).
preg_match_all("#\\\$router->(get|post|patch|put|delete)\\('/api/v1(/[^']*)'#", (string) file_get_contents(ROOT_PATH . '/public/index.php'), $m, PREG_SET_ORDER);
$undocumented = [];
foreach ($m as [, $method, $path]) {
    if ($path !== '/openapi.json' && !isset($spec['paths'][$path][$method])) {
        $undocumented[] = strtoupper($method) . ' ' . $path;
    }
}
check('sve API rute su dokumentirane' . ($undocumented ? ' (nedostaje: ' . implode(', ', $undocumented) . ')' : ''), $m !== [] && $undocumented === []);
$broken = [];
array_walk_recursive($spec, static function ($v, $k) use ($spec, &$broken): void {
    if ($k === '$ref') {
        $node = $spec;
        foreach (explode('/', substr((string) $v, 2)) as $part) {
            if (!is_array($node) || !array_key_exists($part, $node)) { $broken[] = $v; return; }
            $node = $node[$part];
        }
    }
});
check('sve $ref reference u specifikaciji postoje', $broken === []);

echo PHP_EOL . "Prošlo: $passed, palo: $failed" . PHP_EOL;
exit($failed > 0 ? 1 : 0);
