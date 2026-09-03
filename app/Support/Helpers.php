<?php

namespace App\Support;

use Illuminate\Http\Request;

class Helpers
{
    /**
     * Same rules as the Node backend (utils/helpers.js paginate()):
     * page >= 1, limit clamped to [1, 100].
     *
     * @return array{0:int, 1:int, 2:int} [page, limit, offset]
     */
    public static function paginate(Request $request): array
    {
        $page = max((int) ($request->query('page') ?: 1), 1);
        $limit = min(max((int) ($request->query('limit') ?: 20), 1), 100);

        return [$page, $limit, ($page - 1) * $limit];
    }

    /**
     * Response envelope identical to the Node backend's paginatedResponse().
     */
    public static function paginated(iterable $rows, int $count, int $page, int $limit): array
    {
        return [
            'success' => true,
            'data' => $rows,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => $count,
                'totalPages' => (int) (ceil($count / $limit)) ?: 1,
            ],
        ];
    }
}
