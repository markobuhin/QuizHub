<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Core\ApiResponse;
use App\Models\Category;

/** GET /api/v1/kategorije — javno; broji samo objavljene kvizove. */
final class CategoryApiController extends ApiController
{
    public function index(): void
    {
        $rows = array_map(static fn (array $c): array => [
            'id'              => (int) $c['id'],
            'name'            => $c['name'],
            'slug'            => $c['slug'],
            'description'     => $c['description'],
            'published_count' => (int) $c['published_count'],
        ], Category::allWithPublishedCounts());
        ApiResponse::ok($rows, 200, ['total' => count($rows)]);
    }
}
