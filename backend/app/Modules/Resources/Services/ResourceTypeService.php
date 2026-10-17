<?php

namespace App\Modules\Resources\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Support\Input;
use App\Modules\Resources\Models\AmenityModel;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Models\ResourceTypeModel;

final class ResourceTypeService
{
    public const CATEGORIES = ['venue', 'room', 'accommodation', 'equipment', 'vehicle', 'outdoor', 'other'];

    /** Seeded into each organisation when the Resources module is first enabled. */
    public const DEFAULT_TYPES = [
        ['Conference Hall', 'venue', 'hourly', 'bi-easel', [
            ['key' => 'layout', 'label' => 'Default layout', 'type' => 'select', 'options' => ['Theatre', 'Classroom', 'Banquet', 'U-shape', 'Cocktail']],
            ['key' => 'has_stage', 'label' => 'Stage', 'type' => 'boolean'],
        ]],
        ['Meeting Room', 'venue', 'hourly', 'bi-people', [['key' => 'has_screen', 'label' => 'Screen / TV', 'type' => 'boolean']]],
        ['Kitchen', 'venue', 'daily', 'bi-cup-hot', []],
        ['Guest Room', 'accommodation', 'nightly', 'bi-door-closed', [
            ['key' => 'bed_configuration', 'label' => 'Bed configuration', 'type' => 'text'],
            ['key' => 'floor', 'label' => 'Floor', 'type' => 'number'],
        ]],
        ['Chalet', 'accommodation', 'nightly', 'bi-house', [['key' => 'bedrooms', 'label' => 'Bedrooms', 'type' => 'number']]],
        ['Auditorium', 'venue', 'hourly', 'bi-mic', []],
        ['Sports Ground', 'outdoor', 'hourly', 'bi-dribbble', [
            ['key' => 'surface', 'label' => 'Surface', 'type' => 'select', 'options' => ['Grass', 'Artificial turf', 'Court', 'Gravel']],
            ['key' => 'floodlights', 'label' => 'Floodlights', 'type' => 'boolean'],
        ]],
        ['Equipment', 'equipment', 'quantity', 'bi-tools', []],
        ['Vehicle', 'vehicle', 'daily', 'bi-truck', [
            ['key' => 'registration', 'label' => 'Registration', 'type' => 'text', 'required' => true],
            ['key' => 'seats', 'label' => 'Seats', 'type' => 'number'],
        ]],
    ];

    public const DEFAULT_AMENITIES = [
        ['Wi-Fi', 'bi-wifi'], ['Projector', 'bi-projector'], ['Sound system', 'bi-speaker'], ['Air conditioning', 'bi-snow'],
        ['Parking', 'bi-p-square'], ['Wheelchair access', 'bi-universal-access'], ['Natural light', 'bi-sun'], ['Catering available', 'bi-cup-straw'],
    ];

    public function __construct(private readonly AuditService $audit)
    {
    }

    /** Idempotent: only adds what is missing (current tenant context). */
    public static function seedDefaults(): void
    {
        foreach (self::DEFAULT_TYPES as $i => [$name, $category, $mode, $icon, $fields]) {
            $slug = self::slugify($name);
            if ((new ResourceTypeModel())->withDeleted()->where('slug', $slug)->countAllResults() === 0) {
                (new ResourceTypeModel())->create([
                    'name' => $name, 'slug' => $slug, 'category' => $category, 'default_booking_mode' => $mode, 'icon' => $icon,
                    'custom_fields' => CustomFields::validateDefinitions($fields), 'is_active' => 1, 'sort_order' => $i,
                ]);
            }
        }
        foreach (self::DEFAULT_AMENITIES as [$name, $icon]) {
            if ((new AmenityModel())->where('name', $name)->countAllResults() === 0) {
                (new AmenityModel())->create(['name' => $name, 'icon' => $icon]);
            }
        }
    }

    public function all(bool $includeInactive = true): array
    {
        $model = new ResourceTypeModel();
        if (! $includeInactive) {
            $model->where('is_active', 1);
        }
        $types  = $model->orderBy('sort_order')->orderBy('name')->findAll();
        $counts = array_count_values(array_column(self::resourcesAllBranches()->select('resource_type_id')->findAll(), 'resource_type_id'));

        return array_map(static fn ($t) => self::present($t, $counts[$t['id']] ?? 0), $types);
    }

    public function find(string $id): array
    {
        $type = (new ResourceTypeModel())->find($id) ?? throw new NotFoundException('Resource type not found.');

        return self::present($type, self::resourcesAllBranches()->where('resource_type_id', $id)->countAllResults());
    }

    public function create(array $data): array
    {
        $slug = self::slugify($data['name']);
        if ((new ResourceTypeModel())->withDeleted()->where('slug', $slug)->countAllResults() > 0) {
            throw new ConflictException('A resource type with this name already exists.', ['name' => 'Name already in use.']);
        }

        $id = (new ResourceTypeModel())->create([
            ...$this->columns($data),
            'slug' => $slug,
        ]);
        $this->audit->log('resource_type.created', 'resource_type', $id, null, ['name' => $data['name']]);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $before = $this->find($id);
        $cols   = $this->columns($data);
        if ($cols !== []) {
            (new ResourceTypeModel())->update($id, $cols);
        }
        $this->audit->log('resource_type.updated', 'resource_type', $id, array_intersect_key($before, $cols), $cols);

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $type = $this->find($id);
        if ($type['resources_count'] > 0) {
            throw new ConflictException('This type is used by resources. Deactivate it instead.', [], 'TYPE_IN_USE');
        }
        (new ResourceTypeModel())->delete($id);
        $this->audit->log('resource_type.deleted', 'resource_type', $id, ['name' => $type['name']]);
    }

    private function columns(array $data): array
    {
        $cols = array_intersect_key($data, array_flip(['name', 'description', 'icon', 'category', 'default_booking_mode', 'is_active', 'sort_order']));
        if (array_key_exists('custom_fields', $data)) {
            $cols['custom_fields'] = CustomFields::validateDefinitions($data['custom_fields']);
        }

        return Input::flags($cols, ['is_active']);
    }

    public static function present(array $type, int $resourceCount = 0): array
    {
        unset($type['deleted_at']);

        return [
            ...$type,
            'is_active'       => (bool) (int) $type['is_active'],
            'sort_order'      => (int) $type['sort_order'],
            'custom_fields'   => $type['custom_fields'] ?: [],
            'resources_count' => $resourceCount,
        ];
    }

    /** Type usage must count resources in every branch, not just the caller's. */
    private static function resourcesAllBranches(): ResourceModel
    {
        return (new ResourceModel())->forTenant(service('tenantContext')->requireTenantId());
    }

    public static function slugify(string $name): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', '-', strtolower($name)) ?? '', '-') ?: 'type';
    }
}
