<?php

namespace App\Platform\Controllers;

use App\Models\TenantModel;
use CodeIgniter\HTTP\ResponseInterface;

final class TenantsController extends PlatformController
{
    public function index(): ResponseInterface
    {
        return $this->paginated($this->tenants()->paginate($this->listParams(), [
            'status' => $this->request->getGet('status'),
        ]));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->tenants()->find($id));
    }

    public function create(): ResponseInterface
    {
        $data = $this->validated([
            'name'           => 'required|string|min_length[2]|max_length[191]',
            'slug'           => 'permit_empty|alpha_dash|min_length[3]|max_length[60]',
            'email'          => 'permit_empty|valid_email',
            'phone'          => 'permit_empty|string|max_length[50]',
            'country'        => 'permit_empty|alpha|exact_length[2]',
            'currency'       => 'permit_empty|alpha|exact_length[3]',
            'timezone'       => 'permit_empty|timezone',
            'plan_id'        => 'required|is_uuid',
            'trial_days'     => 'permit_empty|is_natural|less_than_equal_to[365]',
            'branch_name'    => 'permit_empty|string|max_length[150]',
            'admin_name'     => 'required|string|min_length[2]|max_length[150]',
            'admin_email'    => 'required|valid_email',
            'admin_password' => 'required|string|min_length[10]|max_length[128]',
        ]);

        $result = $this->provisioning()->provision([
            ...array_intersect_key($data, array_flip(['name', 'email', 'phone', 'country', 'currency', 'timezone', 'plan_id', 'branch_name'])),
            ...(empty($data['slug']) ? [] : ['slug' => strtolower($data['slug'])]),
            ...(isset($data['trial_days']) && $data['trial_days'] !== '' ? ['trial_days' => (int) $data['trial_days']] : []),
            'admin' => ['name' => $data['admin_name'], 'email' => $data['admin_email'], 'password' => $data['admin_password']],
        ]);

        return $this->created($this->tenants()->find($result['tenant']['id']), 'Organisation created.');
    }

    public function update(string $id): ResponseInterface
    {
        $data = $this->validated([
            'name'       => 'permit_empty|string|min_length[2]|max_length[191]',
            'legal_name' => 'permit_empty|string|max_length[191]',
            'email'      => 'permit_empty|valid_email',
            'phone'      => 'permit_empty|string|max_length[50]',
            'website'    => 'permit_empty|valid_url_strict',
            'country'    => 'permit_empty|alpha|exact_length[2]',
            'currency'   => 'permit_empty|alpha|exact_length[3]',
            'timezone'   => 'permit_empty|timezone',
        ]);

        return $this->ok($this->tenants()->update($id, $data), 'Organisation updated.');
    }

    public function changeStatus(string $id): ResponseInterface
    {
        $data = $this->validated([
            'status' => 'required|in_list[' . implode(',', TenantModel::STATUSES) . ']',
            'reason' => 'permit_empty|string|max_length[255]',
        ]);

        return $this->ok($this->tenants()->changeStatus($id, $data['status'], $data['reason'] ?? null), 'Status updated.');
    }

    public function changeSubscription(string $id): ResponseInterface
    {
        $data = $this->validated([
            'plan_id'             => 'required|is_uuid',
            'trial_days'          => 'permit_empty|is_natural|less_than_equal_to[365]',
            'billing_cycle'       => 'permit_empty|in_list[monthly,yearly]',
            'notes'               => 'permit_empty|string|max_length[1000]',
            'enable_plan_modules' => 'permit_empty|bool_like',
        ]);

        return $this->ok($this->tenants()->changeSubscription($id, $data), 'Subscription updated.');
    }

    public function updateLimits(string $id): ResponseInterface
    {
        $data = $this->validated([
            'users'                => 'permit_empty|is_natural',
            'branches'             => 'permit_empty|is_natural',
            'storage_mb'           => 'permit_empty|is_natural',
            'monthly_transactions' => 'permit_empty|is_natural',
        ]);
        // Empty string clears an override (back to plan value); keys left out are cleared too.
        $overrides = array_map('intval', array_filter($data, static fn ($v) => $v !== '' && $v !== null));

        return $this->ok($this->tenants()->updateLimits($id, $overrides), 'Limits updated.');
    }

    public function modules(string $id): ResponseInterface
    {
        return $this->ok(service('moduleService')->catalogFor($id));
    }

    public function enableModule(string $id, string $key): ResponseInterface
    {
        $data = $this->validated([
            'with_dependencies' => 'permit_empty|bool_like',
            'outside_plan'      => 'permit_empty|bool_like',
        ]);

        return $this->ok($this->tenants()->enableModule(
            $id,
            $key,
            filter_var($data['with_dependencies'] ?? false, FILTER_VALIDATE_BOOLEAN),
            filter_var($data['outside_plan'] ?? false, FILTER_VALIDATE_BOOLEAN),
        ), 'Module enabled.');
    }

    public function disableModule(string $id, string $key): ResponseInterface
    {
        $data = $this->validated(['cascade' => 'permit_empty|bool_like']);

        return $this->ok($this->tenants()->disableModule($id, $key, filter_var($data['cascade'] ?? false, FILTER_VALIDATE_BOOLEAN)), 'Module disabled.');
    }
}
