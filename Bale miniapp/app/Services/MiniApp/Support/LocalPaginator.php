<?php

namespace App\Services\MiniApp\Support;

class LocalPaginator
{
    public function __construct(
        private readonly MemberResponseMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $response
     * @return array{items: array<int, array<string, mixed>>, pagination: array<string, mixed>}
     */
    public function paginateLocally(array $response, int $page, int $perPage): array
    {
        $extracted = $this->mapper->extractPaginatedList($response);

        if ($extracted['pagination']['last_page'] > 1 || $extracted['pagination']['total'] > $perPage) {
            return $extracted;
        }

        $items = $extracted['items'];
        $total = count($items);
        $perPage = max(1, $perPage);
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $offset = ($page - 1) * $perPage;

        return [
            'items' => array_slice($items, $offset, $perPage),
            'pagination' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $total,
            ],
        ];
    }
}
