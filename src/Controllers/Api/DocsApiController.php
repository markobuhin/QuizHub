<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\View;

/**
 * Interaktivna dokumentacija API-ja (OpenAPI 3.1 + Swagger UI).
 *   GET /api/v1/openapi.json  specifikacija (docs/openapi.json)
 *   GET /api/docs             Swagger UI stranica
 */
final class DocsApiController
{
    /** Specifikacija s točnom adresom poslužitelja i shemama iz docs/schemas (jedan izvor istine za validaciju i dokumentaciju). */
    public function spec(): void
    {
        $spec = $this->readJson(ROOT_PATH . '/docs/openapi.json');
        if ($spec === null) {
            ApiResponse::error(500, 'Specifikacija API-ja nije dostupna.');
        }

        $spec['servers'] = [['url' => absolute_url('/api/v1'), 'description' => 'Ovaj poslužitelj']];
        foreach (['QuizCreate' => 'quiz-create.schema.json', 'QuizUpdate' => 'quiz-update.schema.json'] as $name => $file) {
            $schema = $this->readJson(ROOT_PATH . '/docs/schemas/' . $file);
            if ($schema !== null) {
                unset($schema['$schema'], $schema['$id']);   // unutar OpenAPI dokumenta nisu potrebni
                $spec['components']['schemas'][$name] = $schema;
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');   // da je mogu učitati i vanjski alati (npr. editor.swagger.io)
        echo json_encode($spec, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function ui(): void
    {
        View::render('api/docs', ['specUrl' => url('/api/v1/openapi.json')], null);
    }

    private function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $data = json_decode((string) file_get_contents($path), true);
        return is_array($data) ? $data : null;
    }
}
