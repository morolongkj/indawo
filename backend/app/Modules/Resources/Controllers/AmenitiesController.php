<?php

namespace App\Modules\Resources\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Resources\Services\AmenityService;
use CodeIgniter\HTTP\ResponseInterface;

final class AmenitiesController extends ApiController
{
    private function service(): AmenityService
    {
        return new AmenityService(service('audit'));
    }

    public function index(): ResponseInterface
    {
        return $this->ok($this->service()->all());
    }

    public function create(): ResponseInterface
    {
        return $this->created($this->service()->create($this->validated([
            'name' => 'required|string|min_length[2]|max_length[100]',
            'icon' => 'permit_empty|string|max_length[64]',
        ])), 'Amenity created.');
    }

    public function update(string $id): ResponseInterface
    {
        return $this->ok($this->service()->update($id, $this->validated([
            'name' => 'permit_empty|string|min_length[2]|max_length[100]',
            'icon' => 'permit_empty|string|max_length[64]',
        ])), 'Amenity updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->delete($id);

        return $this->ok(null, 'Amenity deleted.');
    }
}
