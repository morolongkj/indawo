<?php

namespace App\Modules\Users\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Users\Services\RoleService;
use CodeIgniter\HTTP\ResponseInterface;

final class RolesController extends ApiController
{
    private function service(): RoleService
    {
        return new RoleService(service('permissionService'), service('audit'));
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
        $data = $this->validated([
            'name'        => 'required|string|min_length[2]|max_length[100]',
            'description' => 'permit_empty|string|max_length[255]',
            'permissions' => 'permit_empty|string_list',
        ]);

        return $this->created($this->service()->create($data), 'Role created.');
    }

    public function update(string $id): ResponseInterface
    {
        $data = $this->validated([
            'name'        => 'permit_empty|string|min_length[2]|max_length[100]',
            'description' => 'permit_empty|string|max_length[255]',
            'permissions' => 'permit_empty|string_list',
        ]);

        return $this->ok($this->service()->update($id, $data), 'Role updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Role deleted.');
    }

    /** Permission catalog for enabled modules (role editor). */
    public function permissions(): ResponseInterface
    {
        return $this->ok(service('permissionService')->catalog());
    }
}
