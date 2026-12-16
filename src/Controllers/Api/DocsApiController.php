<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Core\View;

final class DocsApiController
{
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
                unset($schema['$schema'], $schema['$id']);
                $spec['components']['schemas'][$name] = $schema;
            }
        }

        header('Content-Type: application/json; charset=utf-8');
        header('Access-Control-Allow-Origin: *');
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
