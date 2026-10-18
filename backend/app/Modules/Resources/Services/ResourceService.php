<?php

namespace App\Modules\Resources\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Input;
use App\Core\Support\Paginator;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Resources\Models\AmenityModel;
use App\Modules\Resources\Models\ResourceAmenityModel;
use App\Modules\Resources\Models\ResourceModel;
use App\Modules\Resources\Models\ResourceTypeModel;
use CodeIgniter\HTTP\Files\UploadedFile;

final class ResourceService
{
    private const WEEKDAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];
    private const MAX_IMAGES = 12;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new ResourceModel();
        foreach (['branch_id', 'resource_type_id', 'status', 'booking_mode'] as $f) {
            if (! empty($filters[$f])) {
                $model->where($f, $filters[$f]);
            }
        }
        if (isset($filters['publicly_bookable']) && $filters['publicly_bookable'] !== '') {
            $model->where('publicly_bookable', Input::flag($filters['publicly_bookable']));
        }

        $page          = Paginator::paginate($model, $params, ['name', 'code', 'description'], ['name', 'code', 'capacity', 'price', 'created_at', 'sort_order'], 'name');
        $page['items'] = $this->presentMany($page['items']);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)])[0];
    }

    public function create(array $data): array
    {
        $type = $this->type($data['resource_type_id']);
        $this->assertBranch($data['branch_id']);
        $data['code'] = strtoupper($data['code']);
        $this->assertUniqueCode($data['code']);

        $row = $this->columns(['attributes' => [], ...$data], $type); // enforce required custom fields
        $row['booking_mode'] ??= $type['default_booking_mode'];
        $row['currency']     ??= $this->context->tenant()['currency'] ?? null;
        $row['status']       ??= 'active';
        $row['quantity']     ??= 1;
        $this->assertConsistent($row);

        $id = (new ResourceModel())->create($row);
        if (array_key_exists('amenity_ids', $data)) {
            $this->syncAmenities($id, $data['amenity_ids'] ?? []);
        }

        $this->audit->log('resource.created', 'resource', $id, null, ['name' => $row['name'], 'code' => $row['code'], 'booking_mode' => $row['booking_mode']]);

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $existing = $this->load($id);
        $type     = $this->type($data['resource_type_id'] ?? $existing['resource_type_id']);
        if (isset($data['branch_id']) && $data['branch_id'] !== $existing['branch_id']) {
            $this->assertBranch($data['branch_id']);
        }
        if (isset($data['code'])) {
            $data['code'] = strtoupper($data['code']);
            if ($data['code'] !== $existing['code']) {
                $this->assertUniqueCode($data['code']);
            }
        }
        // Re-validate attributes against the (possibly new) type.
        if (! array_key_exists('attributes', $data) && isset($data['resource_type_id'])) {
            $data['attributes'] = $existing['attributes'] ?? [];
        }

        $row = $this->columns($data, $type);
        $this->assertConsistent([...$existing, ...$row]);

        if ($row !== []) {
            (new ResourceModel())->update($id, $row);
        }
        if (array_key_exists('amenity_ids', $data)) {
            $this->syncAmenities($id, $data['amenity_ids'] ?? []);
        }

        $changed = array_intersect_key($row, array_flip(['name', 'code', 'status', 'price', 'booking_mode', 'branch_id', 'quantity', 'publicly_bookable']));
        $this->audit->log(
            isset($row['status']) && $row['status'] !== $existing['status'] ? 'resource.status_changed' : 'resource.updated',
            'resource',
            $id,
            array_intersect_key($existing, $changed),
            $changed,
        );

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $resource = $this->load($id);
        (new ResourceModel())->delete($id);
        $this->audit->log('resource.deleted', 'resource', $id, ['name' => $resource['name'], 'code' => $resource['code']]);
    }

    public function addImage(string $id, ?UploadedFile $file, int $maxKb): array
    {
        $resource = $this->load($id);
        $images   = $resource['images'] ?: [];
        if (count($images) >= self::MAX_IMAGES) {
            throw new ValidationException('A resource can have at most ' . self::MAX_IMAGES . ' images.', ['image' => 'Too many images.']);
        }
        if ($file === null || ! $file->isValid()) {
            throw new ValidationException('Please upload a valid image.', ['image' => 'Please upload a valid image.']);
        }
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $mime    = $file->getMimeType();
        if (! isset($allowed[$mime]) || @getimagesize($file->getTempName()) === false) {
            throw new ValidationException('Images must be PNG, JPG or WEBP.', ['image' => 'Images must be PNG, JPG or WEBP.']);
        }
        if ($file->getSizeByUnit('kb') > $maxKb) {
            throw new ValidationException("Images must be smaller than {$maxKb} KB.", ['image' => "Images must be smaller than {$maxKb} KB."]);
        }

        $dir  = 'uploads/tenants/' . $this->context->requireTenantId() . '/resources';
        $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        service('storage')->public()->putFile($dir . '/' . $name, $file->getTempName(), $mime);

        $images[] = $dir . '/' . $name;
        (new ResourceModel())->update($id, ['images' => $images]);
        $this->audit->log('resource.image_added', 'resource', $id, null, ['image' => $name]);

        return $this->find($id);
    }

    public function removeImage(string $id, int $index): array
    {
        $resource = $this->load($id);
        $images   = $resource['images'] ?: [];
        if (! isset($images[$index])) {
            throw new NotFoundException('Image not found.');
        }
        $path = $images[$index];
        array_splice($images, $index, 1);
        (new ResourceModel())->update($id, ['images' => $images]);

        // Only ever delete files inside this tenant's upload folder.
        $prefix = 'uploads/tenants/' . $this->context->requireTenantId() . '/';
        if (\App\Core\Storage\StoragePath::within($path, $prefix)) {
            service('storage')->public()->delete($path);
        }
        $this->audit->log('resource.image_removed', 'resource', $id);

        return $this->find($id);
    }

    /**
     * Reorders images by their current indexes; the first image becomes
     * the cover shown on cards and listings.
     *
     * @param list<int> $order
     */
    public function reorderImages(string $id, mixed $order): array
    {
        $resource = $this->load($id);
        $images   = $resource['images'] ?: [];
        $order    = is_array($order) ? array_map(static fn ($i) => is_numeric($i) ? (int) $i : -1, array_values($order)) : [];
        $expected = range(0, max(count($images) - 1, 0));
        $sorted   = $order;
        sort($sorted);
        if ($images === [] || $sorted !== $expected) {
            throw new ValidationException('The image order must list every image exactly once.', ['order' => 'Invalid image order.']);
        }

        (new ResourceModel())->update($id, ['images' => array_map(static fn ($i) => $images[$i], $order)]);
        $this->audit->log('resource.images_reordered', 'resource', $id);

        return $this->find($id);
    }

    /** Safe subset for the public organisation page. */
    public function publicCatalog(): array
    {
        $rows = (new ResourceModel())->where('publicly_bookable', 1)->where('status', 'active')
            ->orderBy('sort_order')->orderBy('name')->findAll(200);
        $items = $this->presentMany($rows);

        return array_map(static function ($r) {
            $public = array_intersect_key($r, array_flip([
                'id', 'name', 'description', 'capacity', 'quantity', 'booking_mode', 'price', 'currency', 'deposit', 'image_urls',
                'type', 'branch', 'amenities', 'requires_approval', 'minimum_duration', 'maximum_duration', 'check_in_time', 'check_out_time',
            ]));
            $configuration = $r['configuration'];
            $public['accommodation_inventory'] = (bool) (is_array($configuration)
                ? ($configuration['accommodation_inventory'] ?? false)
                : ($configuration->accommodation_inventory ?? false));

            return $public;
        }, $items);
    }

    // ------------------------------------------------------------------

    private function load(string $id): array
    {
        return (new ResourceModel())->find($id) ?? throw new NotFoundException('Resource not found.');
    }

    private function type(string $id): array
    {
        return (new ResourceTypeModel())->find($id) ?? throw new ValidationException('Unknown resource type.', ['resource_type_id' => 'Unknown resource type.']);
    }

    private function assertBranch(string $branchId): void
    {
        if (! $this->context->canAccessBranch($branchId)) {
            throw new ForbiddenException('You do not have access to this branch.');
        }
        if ((new BranchModel())->find($branchId) === null) {
            throw new ValidationException('Unknown branch.', ['branch_id' => 'Unknown branch.']);
        }
    }

    private function assertUniqueCode(string $code): void
    {
        // Codes are unique across the organisation, including other branches.
        $taken = (new ResourceModel())->forTenant($this->context->requireTenantId())->withDeleted()->where('code', $code)->countAllResults();
        if ($taken > 0) {
            throw new ConflictException('A resource with this code already exists.', ['code' => 'Code is already in use.'], 'RESOURCE_CODE_TAKEN');
        }
    }

    private function columns(array $data, array $type): array
    {
        $cols = array_intersect_key($data, array_flip([
            'branch_id', 'resource_type_id', 'name', 'code', 'description', 'capacity', 'quantity', 'booking_mode', 'status',
            'price', 'currency', 'deposit', 'minimum_duration', 'maximum_duration', 'buffer_before', 'buffer_after',
            'check_in_time', 'check_out_time', 'operating_hours', 'publicly_bookable', 'requires_approval', 'configuration', 'sort_order',
        ]));
        $cols = Input::flags($cols, ['publicly_bookable', 'requires_approval']);

        foreach (['capacity', 'minimum_duration', 'maximum_duration'] as $nullableInt) {
            if (array_key_exists($nullableInt, $cols)) {
                $cols[$nullableInt] = $cols[$nullableInt] === '' || $cols[$nullableInt] === null ? null : (int) $cols[$nullableInt];
            }
        }
        foreach (['quantity', 'buffer_before', 'buffer_after', 'sort_order'] as $int) {
            if (array_key_exists($int, $cols)) {
                $cols[$int] = (int) $cols[$int];
            }
        }
        if (isset($cols['currency'])) {
            $cols['currency'] = strtoupper($cols['currency']);
        }
        if (array_key_exists('operating_hours', $cols)) {
            $cols['operating_hours'] = $this->operatingHours($cols['operating_hours']);
        }
        if (array_key_exists('attributes', $data)) {
            $cols['attributes'] = CustomFields::validateValues($type['custom_fields'] ?: [], $data['attributes']);
        }

        return $cols;
    }

    private function assertConsistent(array $row): void
    {
        if (($row['booking_mode'] ?? '') !== 'quantity' && (int) ($row['quantity'] ?? 1) !== 1) {
            throw new ValidationException('Only quantity-based resources can have more than one unit.', ['quantity' => 'Use booking mode "quantity" for multiple units.']);
        }
        if (isset($row['minimum_duration'], $row['maximum_duration']) && $row['maximum_duration'] !== null
            && $row['minimum_duration'] !== null && (int) $row['maximum_duration'] < (int) $row['minimum_duration']) {
            throw new ValidationException('Maximum duration must be at least the minimum.', ['maximum_duration' => 'Must be ≥ minimum.']);
        }
    }

    /**
     * {"mon":{"open":"08:00","close":"22:00"},"sun":null}; null/empty = always open.
     */
    private function operatingHours(mixed $hours): ?array
    {
        if ($hours === null || $hours === '' || $hours === []) {
            return null;
        }
        if (! is_array($hours)) {
            throw new ValidationException('Invalid operating hours.', ['operating_hours' => 'Invalid operating hours.']);
        }

        $out = [];
        foreach (self::WEEKDAYS as $day) {
            if (! array_key_exists($day, $hours)) {
                continue;
            }
            $value = $hours[$day];
            if ($value === null || $value === false) {
                $out[$day] = null; // closed

                continue;
            }
            $open  = $value['open'] ?? '';
            $close = $value['close'] ?? '';
            if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $open) || ! preg_match('/^(([01]\d|2[0-3]):[0-5]\d|24:00)$/', $close) || $close <= $open) {
                throw new ValidationException("Invalid hours for {$day}.", ['operating_hours' => "Invalid hours for {$day} (HH:MM, close after open)."]);
            }
            $out[$day] = ['open' => $open, 'close' => $close];
        }

        return $out === [] ? null : $out;
    }

    private function syncAmenities(string $resourceId, array $amenityIds): void
    {
        $amenityIds = array_values(array_unique($amenityIds));
        if ($amenityIds !== [] && count((new AmenityModel())->whereIn('id', $amenityIds)->findAll()) !== count($amenityIds)) {
            throw new ValidationException('Unknown amenity.', ['amenity_ids' => 'One or more amenities are invalid.']);
        }
        (new ResourceAmenityModel())->where('resource_id', $resourceId)->delete();
        foreach ($amenityIds as $amenityId) {
            (new ResourceAmenityModel())->insert(['resource_id' => $resourceId, 'amenity_id' => $amenityId]);
        }
    }

    /** @param list<array> $rows */
    private function presentMany(array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $types     = array_column((new ResourceTypeModel())->withDeleted()->findAll(), null, 'id');
        $branches  = array_column((new BranchModel())->forTenant($this->context->requireTenantId())->withDeleted()->findAll(), null, 'id');
        $amenities = array_column((new AmenityModel())->findAll(), null, 'id');
        $links     = (new ResourceAmenityModel())->whereIn('resource_id', array_column($rows, 'id'))->findAll();

        return array_map(static function (array $r) use ($types, $branches, $amenities, $links) {
            $amenityIds = array_values(array_column(array_filter($links, static fn ($l) => $l['resource_id'] === $r['id']), 'amenity_id'));
            $type       = $types[$r['resource_type_id']] ?? null;
            unset($r['deleted_at']);

            return [
                ...$r,
                'capacity'          => $r['capacity'] === null ? null : (int) $r['capacity'],
                'quantity'          => (int) $r['quantity'],
                'price'             => (float) $r['price'],
                'deposit'           => (float) $r['deposit'],
                'minimum_duration'  => $r['minimum_duration'] === null ? null : (int) $r['minimum_duration'],
                'maximum_duration'  => $r['maximum_duration'] === null ? null : (int) $r['maximum_duration'],
                'buffer_before'     => (int) $r['buffer_before'],
                'buffer_after'      => (int) $r['buffer_after'],
                'sort_order'        => (int) $r['sort_order'],
                'publicly_bookable' => (bool) (int) $r['publicly_bookable'],
                'requires_approval' => (bool) (int) $r['requires_approval'],
                'images'            => $r['images'] ?: [],
                'image_urls'        => array_map(static fn ($p) => service('storage')->publicUrl($p), $r['images'] ?: []),
                'attributes'        => $r['attributes'] ?: (object) [],
                'configuration'     => $r['configuration'] ?: (object) [],
                'operating_hours'   => $r['operating_hours'] ?: null,
                'type'              => $type ? ['id' => $type['id'], 'name' => $type['name'], 'icon' => $type['icon'], 'category' => $type['category'], 'custom_fields' => $type['custom_fields'] ?: []] : null,
                'branch'            => isset($branches[$r['branch_id']]) ? ['id' => $r['branch_id'], 'name' => $branches[$r['branch_id']]['name']] : null,
                'amenity_ids'       => $amenityIds,
                'amenities'         => array_values(array_map(static fn ($id) => ['id' => $id, 'name' => $amenities[$id]['name'] ?? '', 'icon' => $amenities[$id]['icon'] ?? null], $amenityIds)),
            ];
        }, $rows);
    }
}
