<?php
declare(strict_types=1);

namespace App\Core;

final class Paginator
{
    /** @return array{page:int,pages:int,perPage:int,offset:int,total:int} */
    public static function make(int $total, int $perPage): array
    {
        $pages = max(1, (int) ceil($total / $perPage));
        $page  = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
        return ['page' => $page, 'pages' => $pages, 'perPage' => $perPage, 'offset' => ($page - 1) * $perPage, 'total' => $total];
    }
}
