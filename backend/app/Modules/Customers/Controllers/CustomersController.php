<?php

namespace App\Modules\Customers\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerMergeService;
use App\Modules\Customers\Services\CustomerService;
use CodeIgniter\HTTP\ResponseInterface;

final class CustomersController extends ApiController
{
    private function service(): CustomerService
    {
        return new CustomerService($this->context(), service('audit'));
    }

    private function rules(bool $create): array
    {
        $required = $create ? 'required' : 'permit_empty';

        return [
            'type'                => $required . '|in_list[' . implode(',', CustomerModel::TYPES) . ']',
            'name'                => $required . '|string|min_length[2]|max_length[150]',
            'organisation_name'   => 'permit_empty|string|max_length[191]',
            'email'               => 'permit_empty|valid_email|max_length[191]',
            'phone'               => 'permit_empty|string|max_length[50]',
            'alternate_phone'     => 'permit_empty|string|max_length[50]',
            'id_number'           => 'permit_empty|string|max_length[80]',
            'registration_number' => 'permit_empty|string|max_length[100]',
            'tax_number'          => 'permit_empty|string|max_length[100]',
            'address'             => 'permit_empty|is_array_value',
            'billing_address'     => 'permit_empty|is_array_value',
            'notes'               => 'permit_empty|string|max_length[5000]',
            'status'              => 'permit_empty|in_list[' . implode(',', CustomerModel::STATUSES) . ']',
            'source'              => 'permit_empty|in_list[internal,walk_in,phone,public_booking_page,marketplace,api,portal]',
        ];
    }

    public function index(): ResponseInterface
    {
        return $this->paginated($this->service()->paginate($this->listParams(), [
            'type' => $this->request->getGet('type'),
            'status' => $this->request->getGet('status'),
            'source' => $this->request->getGet('source'),
        ]));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated($this->rules(true))), 'Customer created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated($this->rules(false))), 'Customer updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Customer deleted.');
    }

    public function duplicates(): ResponseInterface
    {
        return $this->ok($this->mergeService()->duplicates());
    }

    public function mergePreview(string $id, string $sourceId): ResponseInterface
    {
        return $this->ok($this->mergeService()->preview($id, $sourceId));
    }

    public function merge(string $id): ResponseInterface
    {
        $data = $this->validated([
            'source_id' => 'required|is_uuid',
            'fields' => 'permit_empty|string_list',
        ]);
        $fields = is_array($data['fields'] ?? null) ? array_values($data['fields']) : [];

        return $this->ok($this->mergeService()->merge($id, $data['source_id'], $fields), 'Customers merged.');
    }

    private function mergeService(): CustomerMergeService
    {
        return new CustomerMergeService($this->context(), service('audit'));
    }
}
