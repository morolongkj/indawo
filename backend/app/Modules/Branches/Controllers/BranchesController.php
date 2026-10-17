<?php

namespace App\Modules\Branches\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Branches\Services\BranchService;
use CodeIgniter\HTTP\ResponseInterface;

final class BranchesController extends ApiController
{
    private const RULES = [
        'name'            => 'required|string|min_length[2]|max_length[150]',
        'code'            => 'required|alpha_dash|max_length[20]',
        'email'           => 'permit_empty|valid_email|max_length[191]',
        'phone'           => 'permit_empty|string|max_length[50]',
        'address_line1'   => 'permit_empty|string|max_length[191]',
        'address_line2'   => 'permit_empty|string|max_length[191]',
        'city'            => 'permit_empty|string|max_length[100]',
        'region'          => 'permit_empty|string|max_length[100]',
        'postal_code'     => 'permit_empty|string|max_length[20]',
        'country'         => 'permit_empty|alpha|exact_length[2]',
        'timezone'        => 'permit_empty|timezone',
        'latitude'        => 'permit_empty|decimal',
        'longitude'       => 'permit_empty|decimal',
        'operating_hours' => 'permit_empty',
        'is_main'         => 'permit_empty|bool_like',
        'is_active'       => 'permit_empty|bool_like',
    ];

    private function service(): BranchService
    {
        return new BranchService($this->context(), service('subscriptionService'), service('audit'));
    }

    public function index(): ResponseInterface
    {
        return $this->paginated($this->service()->paginate($this->listParams(), [
            'is_active' => $this->request->getGet('is_active'),
        ]));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated(self::RULES)), 'Branch created.');
    }

    public function update(string $id): ResponseInterface
    {
        $rules = array_map(static fn ($r) => str_replace('required|', 'permit_empty|', $r), self::RULES);

        return $this->ok($this->service()->update($id, $this->validated($rules)), 'Branch updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Branch deleted.');
    }
}
