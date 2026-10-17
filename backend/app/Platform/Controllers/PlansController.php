<?php

namespace App\Platform\Controllers;

use CodeIgniter\HTTP\ResponseInterface;

final class PlansController extends PlatformController
{
    private const RULES = [
        'code'                     => 'required|alpha_dash|max_length[50]',
        'name'                     => 'required|string|max_length[100]',
        'description'              => 'permit_empty|string|max_length[2000]',
        'price_monthly'            => 'permit_empty|decimal|greater_than_equal_to[0]',
        'price_yearly'             => 'permit_empty|decimal|greater_than_equal_to[0]',
        'currency'                 => 'permit_empty|alpha|exact_length[3]',
        'trial_days'               => 'permit_empty|is_natural|less_than_equal_to[365]',
        'max_users'                => 'permit_empty|is_natural',
        'max_branches'             => 'permit_empty|is_natural',
        'max_storage_mb'           => 'permit_empty|is_natural',
        'max_monthly_transactions' => 'permit_empty|is_natural',
        'is_public'                => 'permit_empty|bool_like',
        'is_active'                => 'permit_empty|bool_like',
        'sort_order'               => 'permit_empty|integer',
        'modules'                  => 'permit_empty|string_list',
        'features'                 => 'permit_empty|is_array_value',
    ];

    public function index(): ResponseInterface
    {
        return $this->ok($this->plans()->all());
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->plans()->find($id));
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->plans()->create($this->validated(self::RULES)), 'Plan created.');
    }

    public function update(string $id): ResponseInterface
    {
        $rules = self::RULES;
        unset($rules['code']);
        $rules['name'] = 'permit_empty|string|max_length[100]';

        return $this->ok($this->plans()->update($id, $this->validated($rules)), 'Plan updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->plans()->delete($id);

        return $this->ok(null, 'Plan deleted.');
    }
}
