<?php

namespace App\Modules\Resources\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Modules\Resources\Models\AmenityModel;
use App\Modules\Resources\Models\ResourceAmenityModel;

final class AmenityService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function all(): array
    {
        $counts = array_count_values(array_column((new ResourceAmenityModel())->findAll(), 'amenity_id'));

        return array_map(
            static fn ($a) => [...$a, 'resources_count' => $counts[$a['id']] ?? 0],
            (new AmenityModel())->orderBy('name')->findAll(),
        );
    }

    public function create(array $data): array
    {
        $this->assertUnique($data['name']);
        $id = (new AmenityModel())->create(['name' => trim($data['name']), 'icon' => $data['icon'] ?? null]);
        $this->audit->log('amenity.created', 'amenity', $id, null, ['name' => $data['name']]);

        return (new AmenityModel())->find($id);
    }

    public function update(string $id, array $data): array
    {
        $amenity = (new AmenityModel())->find($id) ?? throw new NotFoundException('Amenity not found.');
        if (isset($data['name']) && trim($data['name']) !== $amenity['name']) {
            $this->assertUnique($data['name']);
        }
        (new AmenityModel())->update($id, array_intersect_key($data, array_flip(['name', 'icon'])));

        return (new AmenityModel())->find($id);
    }

    public function delete(string $id): void
    {
        $amenity = (new AmenityModel())->find($id) ?? throw new NotFoundException('Amenity not found.');
        (new AmenityModel())->delete($id); // links cascade
        $this->audit->log('amenity.deleted', 'amenity', $id, ['name' => $amenity['name']]);
    }

    private function assertUnique(string $name): void
    {
        if ((new AmenityModel())->where('name', trim($name))->countAllResults() > 0) {
            throw new ConflictException('This amenity already exists.', ['name' => 'Already exists.']);
        }
    }
}
