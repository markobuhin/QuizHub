<?php
declare(strict_types=1);

/**
 * Demonstracija provjere JSON Scheme (pokreće se iz naredbenog retka):
 *   php bin/validate-schema.php docs/schemas/quiz-create.schema.json docs/examples/quiz-valid.json
 *   php bin/validate-schema.php docs/schemas/quiz-create.schema.json docs/examples/quiz-invalid.json
 * Koristi istu klasu (App\Core\JsonSchema) kojom API provjerava zahtjeve.
 */

if (PHP_SAPI !== 'cli') {
    exit('Samo za naredbeni redak.');
}
if ($argc !== 3) {
    fwrite(STDERR, "Upotreba: php bin/validate-schema.php <shema.json> <podaci.json>\n");
    exit(2);
}

require dirname(__DIR__) . '/src/Core/JsonSchema.php';

try {
    $data = json_decode((string) file_get_contents($argv[2]), true, 32, JSON_THROW_ON_ERROR);
} catch (JsonException $e) {
    echo "NEVALJANO: datoteka nije ispravan JSON ({$e->getMessage()})\n";
    exit(1);
}

$errors = App\Core\JsonSchema::fromFile($argv[1])->validate($data);
if ($errors === []) {
    echo "VALJANO: {$argv[2]} odgovara shemi {$argv[1]}\n";
    exit(0);
}
echo "NEVALJANO: {$argv[2]}\n";
foreach ($errors as $field => $message) {
    echo "  - $field: $message\n";
}
exit(1);
