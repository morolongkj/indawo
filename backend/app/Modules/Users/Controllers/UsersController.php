<?php

namespace App\Modules\Users\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Users\Services\RoleService;
use App\Modules\Users\Services\UserService;
use CodeIgniter\HTTP\ResponseInterface;

final class UsersController extends ApiController
{
    private function service(): UserService
    {
        return new UserService(
            $this->context(),
            service('subscriptionService'),
            service('permissionService'),
            new RoleService(service('permissionService'), service('audit')),
            service('tokenService'),
            service('audit'),
        );
    }

    public function index(): ResponseInterface
    {
        return $this->paginated($this->service()->paginate($this->listParams(), [
            'status'    => $this->request->getGet('status'),
            'role_id'   => $this->request->getGet('role_id'),
            'branch_id' => $this->request->getGet('branch_id'),
        ]));
    }

    public function show(string $id): ResponseInterface
    {
        return $this->ok($this->service()->find($id));
    }

    public function create(): ResponseInterface
    {
        $data = $this->validated([
            'name'         => 'required|string|min_length[2]|max_length[150]',
            'email'        => 'required|valid_email|max_length[191]',
            'phone'        => 'permit_empty|string|max_length[50]',
            'job_title'    => 'permit_empty|string|max_length[100]',
            'password'     => 'required|string|min_length[10]|max_length[128]',
            'status'       => 'permit_empty|in_list[active,disabled]',
            'role_ids'     => 'permit_empty|uuid_list',
            'all_branches' => 'permit_empty|bool_like',
            'branch_ids'   => 'permit_empty|uuid_list',
        ]);

        return $this->created($this->service()->create($data), 'User created.');
    }

    public function update(string $id): ResponseInterface
    {
        $data = $this->validated([
            'name'         => 'permit_empty|string|min_length[2]|max_length[150]',
            'email'        => 'permit_empty|valid_email|max_length[191]',
            'phone'        => 'permit_empty|string|max_length[50]',
            'job_title'    => 'permit_empty|string|max_length[100]',
            'password'     => 'permit_empty|string|min_length[10]|max_length[128]',
            'status'       => 'permit_empty|in_list[active,disabled]',
            'role_ids'     => 'permit_empty|uuid_list',
            'all_branches' => 'permit_empty|bool_like',
            'branch_ids'   => 'permit_empty|uuid_list',
        ]);

        return $this->ok($this->service()->update($id, $data), 'User updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'User deleted.');
    }
}
