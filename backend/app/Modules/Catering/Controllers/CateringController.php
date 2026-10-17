<?php

namespace App\Modules\Catering\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Catering\Models\CateringOrderModel;
use App\Modules\Catering\Models\MealPackageModel;
use App\Modules\Catering\Models\MenuModel;
use App\Modules\Catering\Services\CateringOrderService;
use App\Modules\Catering\Services\MenuService;
use CodeIgniter\HTTP\ResponseInterface;

final class CateringController extends ApiController
{
    public function menus(): ResponseInterface
    {
        $filters = $this->validated(['meal_type' => 'permit_empty|in_list[' . implode(',', MenuModel::MEAL_TYPES) . ']'], $this->request->getGet() ?? []);

        return $this->ok(MenuService::make()->menus($filters));
    }

    public function saveMenu(?string $id = null): ResponseInterface
    {
        $data = $this->validated([
            'name' => ($id === null ? 'required' : 'permit_empty') . '|string|max_length[150]', 'description' => 'permit_empty|string|max_length[5000]',
            'meal_type' => 'permit_empty|in_list[' . implode(',', MenuModel::MEAL_TYPES) . ']', 'active' => 'permit_empty|bool_like', 'items' => 'permit_empty|is_array_value',
        ]);

        return $this->ok(MenuService::make()->saveMenu($data, $id), 'Menu saved.');
    }

    public function packages(): ResponseInterface
    {
        return $this->ok(MenuService::make()->packages());
    }

    public function savePackage(?string $id = null): ResponseInterface
    {
        $required = $id === null ? 'required' : 'permit_empty';
        $data = $this->validated([
            'name' => $required . '|string|max_length[150]', 'description' => 'permit_empty|string|max_length[5000]', 'menu_id' => 'permit_empty|is_uuid',
            'meal_type' => $required . '|in_list[' . implode(',', MenuModel::MEAL_TYPES) . ']',
            'pricing_type' => $required . '|in_list[' . implode(',', MealPackageModel::PRICING_TYPES) . ']',
            'price' => $required . '|decimal|greater_than_equal_to[0]', 'minimum_quantity' => 'permit_empty|is_natural_no_zero', 'active' => 'permit_empty|bool_like',
        ]);

        return $this->ok(MenuService::make()->savePackage($data, $id), 'Meal package saved.');
    }

    public function orders(): ResponseInterface
    {
        $filters = $this->validated([
            'branch_id' => 'permit_empty|is_uuid', 'booking_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid',
            'customer_id' => 'permit_empty|is_uuid', 'status' => 'permit_empty|in_list[' . implode(',', CateringOrderModel::STATUSES) . ']',
        ], $this->request->getGet() ?? []);

        return $this->paginated(CateringOrderService::make()->paginate($this->listParams(), $filters));
    }

    public function order(string $id): ResponseInterface
    {
        return $this->ok(CateringOrderService::make()->find($id));
    }

    public function createOrder(): ResponseInterface
    {
        return $this->created(CateringOrderService::make()->create($this->validated($this->orderRules())), 'Catering order created.');
    }

    public function updateOrder(string $id): ResponseInterface
    {
        return $this->ok(CateringOrderService::make()->update($id, $this->validated($this->orderRules())), 'Catering order updated.');
    }

    public function transition(string $id, string $action): ResponseInterface
    {
        $to = ['confirm' => 'confirmed', 'start' => 'in_preparation', 'complete' => 'completed', 'cancel' => 'cancelled', 'reopen' => 'draft'][$action]
            ?? throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound();

        return $this->ok(CateringOrderService::make()->transition($id, $to), 'Catering order updated.');
    }

    public function invoice(string $id): ResponseInterface
    {
        return $this->ok(CateringOrderService::make()->invoice($id), 'Invoice ready.');
    }

    public function kitchen(): ResponseInterface
    {
        $query = $this->validated([
            'date' => 'permit_empty|valid_date[Y-m-d]', 'branch_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid',
            'meal_type' => 'permit_empty|in_list[' . implode(',', MenuModel::MEAL_TYPES) . ']',
        ], $this->request->getGet() ?? []);

        return $this->ok(CateringOrderService::make()->kitchen($query['date'] ?? date('Y-m-d'), $query));
    }

    public function itemStatus(string $itemId): ResponseInterface
    {
        $data = $this->validated(['status' => 'required|in_list[pending,preparing,ready,served]']);

        return $this->ok(CateringOrderService::make()->updateItemStatus($itemId, $data['status']), 'Kitchen status updated.');
    }

    private function orderRules(): array
    {
        return [
            'title' => 'permit_empty|string|max_length[191]', 'branch_id' => 'permit_empty|is_uuid', 'customer_id' => 'permit_empty|is_uuid',
            'booking_id' => 'permit_empty|is_uuid', 'event_id' => 'permit_empty|is_uuid', 'guest_count' => 'permit_empty|is_natural_no_zero',
            'notes' => 'permit_empty|string|max_length[5000]', 'kitchen_notes' => 'permit_empty|string|max_length[5000]',
            'items' => 'permit_empty|is_array_value', 'dietary_requirements' => 'permit_empty|is_array_value',
        ];
    }
}
