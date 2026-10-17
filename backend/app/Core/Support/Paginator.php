<?php

namespace App\Core\Support;

use CodeIgniter\Model;

/**
 * Consistent search / sort / paginate for list endpoints. Sorting is limited
 * to a whitelist of columns so user input never reaches ORDER BY directly.
 */
final class Paginator
{
    /**
     * @param array{page:int, per_page:int, search:?string, sort:?string, direction:string} $params
     * @param list<string> $searchColumns
     * @param list<string> $sortable
     *
     * @return array{items:list<array>, total:int, page:int, per_page:int}
     */
    public static function paginate(
        Model $model,
        array $params,
        array $searchColumns = [],
        array $sortable = [],
        string $defaultSort = 'created_at',
        ?callable $present = null,
    ): array {
        if ($params['search'] !== null && $searchColumns !== []) {
            $model->groupStart();
            foreach ($searchColumns as $i => $column) {
                $i === 0 ? $model->like($column, $params['search']) : $model->orLike($column, $params['search']);
            }
            $model->groupEnd();
        }

        $total = $model->countAllResults(false);

        $sort = in_array($params['sort'], $sortable, true) ? $params['sort'] : $defaultSort;
        $model->orderBy($sort, $params['sort'] === $sort ? $params['direction'] : ($defaultSort === 'created_at' ? 'desc' : 'asc'));

        $items = $model->findAll($params['per_page'], ($params['page'] - 1) * $params['per_page']);
        if ($present !== null) {
            $items = array_map($present, $items);
        }

        return ['items' => $items, 'total' => $total, 'page' => $params['page'], 'per_page' => $params['per_page']];
    }
}
