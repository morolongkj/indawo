<?php

namespace App\Modules\Catering\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Modules\Catering\Models\MealPackageModel;
use App\Modules\Catering\Models\MenuItemModel;
use App\Modules\Catering\Models\MenuModel;

/** Menus, their dishes and sellable meal packages. */
final class MenuService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public static function make(): self
    {
        return new self(service('audit'));
    }

    public function menus(array $filters = []): array
    {
        $model = new MenuModel();
        if (! empty($filters['meal_type'])) {
            $model->where('meal_type', $filters['meal_type']);
        }
        $menus = $model->orderBy('meal_type')->orderBy('name')->findAll();
        $items = $menus === [] ? [] : (new MenuItemModel())->whereIn('menu_id', array_column($menus, 'id'))->orderBy('sort_order')->findAll();

        return array_map(static fn ($m) => [...array_diff_key($m, ['deleted_at' => 1]), 'items' => array_values(array_filter($items, static fn ($i) => $i['menu_id'] === $m['id']))], $menus);
    }

    public function saveMenu(array $data, ?string $id = null): array
    {
        $row = array_intersect_key($data, array_flip(['name', 'description', 'meal_type', 'active']));
        if (isset($row['active'])) {
            $row['active'] = filter_var($row['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if ($id !== null) {
            (new MenuModel())->find($id) ?? throw new NotFoundException('Menu not found.');
            (new MenuModel())->update($id, $row);
        } else {
            $id = (new MenuModel())->create($row);
        }
        if (array_key_exists('items', $data) && is_array($data['items'])) {
            (new MenuItemModel())->where('menu_id', $id)->delete();
            foreach (array_values($data['items']) as $i => $item) {
                $name = trim((string) ($item['name'] ?? ''));
                if ($name === '') {
                    throw new ValidationException('Each dish needs a name.', ["items.{$i}.name" => 'Name is required.']);
                }
                (new MenuItemModel())->insert([
                    'menu_id' => $id, 'name' => mb_substr($name, 0, 150), 'description' => isset($item['description']) ? mb_substr((string) $item['description'], 0, 500) : null,
                    'dietary_tags' => array_values(array_filter(array_map(static fn ($t) => preg_replace('/[^a-z_]/', '', strtolower((string) $t)), (array) ($item['dietary_tags'] ?? [])))),
                    'sort_order' => $i, 'active' => 1,
                ]);
            }
        }
        $this->audit->log('catering.menu_saved', 'menu', $id, null, ['name' => $row['name'] ?? null]);

        return current(array_filter($this->menus(), static fn ($m) => $m['id'] === $id)) ?: throw new NotFoundException('Menu not found.');
    }

    public function packages(bool $activeOnly = false): array
    {
        $model = new MealPackageModel();
        if ($activeOnly) {
            $model->where('active', 1);
        }

        return array_map(static fn ($p) => array_diff_key($p, ['deleted_at' => 1]), $model->orderBy('meal_type')->orderBy('name')->findAll());
    }

    public function savePackage(array $data, ?string $id = null): array
    {
        $row = array_intersect_key($data, array_flip(['menu_id', 'name', 'description', 'meal_type', 'pricing_type', 'minimum_quantity', 'active']));
        if (array_key_exists('price', $data)) {
            $row['price'] = Money::round($data['price']);
        }
        if (isset($row['active'])) {
            $row['active'] = filter_var($row['active'], FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
        }
        if (! empty($row['menu_id']) && (new MenuModel())->find($row['menu_id']) === null) {
            throw new ValidationException('Unknown menu.', ['menu_id' => 'Unknown menu.']);
        }
        if ($id !== null) {
            $before = (new MealPackageModel())->find($id) ?? throw new NotFoundException('Meal package not found.');
            (new MealPackageModel())->update($id, $row);
            $this->audit->log('catering.package_updated', 'meal_package', $id, array_intersect_key($before, $row), $row);
        } else {
            $row['currency'] = service('tenantContext')->tenant()['currency'] ?? 'LSL';
            $id = (new MealPackageModel())->create($row);
            $this->audit->log('catering.package_created', 'meal_package', $id, null, $row);
        }

        return (new MealPackageModel())->find($id);
    }
}
