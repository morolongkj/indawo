<?php

namespace App\Modules\Resources\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Resources\Services\ResourceTypeService;
use CodeIgniter\HTTP\ResponseInterface;

final class ResourceTypesController extends ApiController
{
    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'permit_empty';

        return [
            'name'                 => "{$req}|string|min_length[2]|max_length[100]",
            'description'          => 'permit_empty|string|max_length[255]',
            'icon'                 => 'permit_empty|string|max_length[64]',
            'category'             => 'permit_empty|in_list[' . implode(',', ResourceTypeService::CATEGORIES) . ']',
            'default_booking_mode' => 'permit_empty|in_list[hourly,daily,nightly,multi_day,quantity,flexible]',
            'custom_fields'        => 'permit_empty|is_array_value',
            'is_active'            => 'permit_empty|bool_like',
            'sort_order'           => 'permit_empty|integer',
        ];
    }

    private function service(): ResourceTypeService
    {
        return new ResourceTypeService(service('audit'));
    }

    public function index(): ResponseInterface
    {
        return $this->ok($this->service()->all());
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules(true))), 'Resource type created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules(false))), 'Resource type updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Resource type deleted.');
    }
}
