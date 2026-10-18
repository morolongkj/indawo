<?php

namespace App\Platform\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Models\TenantModel;
use App\Modules\Marketplace\Models\AdvertModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Indawo;

/** Platform-level advert administration. Public visibility is applied by MarketplaceDiscoveryService. */
final class AdvertService
{
    public function __construct(private readonly AuditService $audit)
    {
    }

    public function all(): array
    {
        $rows = (new AdvertModel())->orderBy('priority', 'DESC')->orderBy('created_at', 'DESC')->findAll();

        return array_map([$this, 'present'], $rows);
    }

    public function find(string $id): array
    {
        return $this->present($this->load($id));
    }

    public function create(array $data, ?UploadedFile $image): array
    {
        $data = $this->normaliseSchedule($data);
        $this->validateRelationsAndSchedule($data);
        $data['image_path'] = $this->storeImage($image, 'image');
        $data['targeting'] ??= [];
        $id = (new AdvertModel())->create($data);
        $after = $this->load($id);
        $this->audit->log('advert.created', 'advert', $id, null, $after, tenantId: null);

        return $this->present($after);
    }

    public function update(string $id, array $data): array
    {
        $before = $this->load($id);
        $data = $this->normaliseSchedule($data);
        $merged = array_replace($before, $data);
        $this->validateRelationsAndSchedule($merged);
        (new AdvertModel())->update($id, $data);
        $after = $this->load($id);
        $this->audit->log('advert.updated', 'advert', $id, array_intersect_key($before, $data), $data, tenantId: null);

        return $this->present($after);
    }

    public function replaceImage(string $id, ?UploadedFile $image, bool $mobile = false): array
    {
        $before = $this->load($id);
        $field = $mobile ? 'mobile_image_path' : 'image_path';
        $path = $this->storeImage($image, $mobile ? 'mobile_image' : 'image');
        (new AdvertModel())->update($id, [$field => $path]);
        $this->removeManagedFile($before[$field] ?? null);
        $this->audit->log('advert.image_updated', 'advert', $id, [$field => $before[$field] ?? null], [$field => $path], tenantId: null);

        return $this->find($id);
    }

    public function delete(string $id): void
    {
        $advert = $this->load($id);
        (new AdvertModel())->delete($id);
        $this->removeManagedFile($advert['image_path'] ?? null);
        $this->removeManagedFile($advert['mobile_image_path'] ?? null);
        $this->audit->log('advert.deleted', 'advert', $id, ['title' => $advert['title']], null, tenantId: null);
    }

    private function load(string $id): array
    {
        return (new AdvertModel())->find($id) ?? throw new NotFoundException('Advert not found.');
    }

    private function validateRelationsAndSchedule(array $data): void
    {
        if (! empty($data['tenant_id']) && (new TenantModel())->find($data['tenant_id']) === null) {
            throw new ValidationException('The selected organisation does not exist.', ['tenant_id' => 'Select a valid organisation.']);
        }
        if (! empty($data['start_at']) && ! empty($data['end_at']) && strtotime($data['end_at']) <= strtotime($data['start_at'])) {
            throw new ValidationException('The advert end date must be after its start date.', ['end_at' => 'Choose a later end date.']);
        }
    }

    private function normaliseSchedule(array $data): array
    {
        foreach (['start_at', 'end_at'] as $field) {
            if (! array_key_exists($field, $data) || $data[$field] === null || $data[$field] === '') {
                continue;
            }
            $timestamp = strtotime((string) $data[$field]);
            if ($timestamp === false) {
                throw new ValidationException('Please provide valid advert dates.', [$field => 'Enter a valid date and time.']);
            }
            $data[$field] = date('Y-m-d H:i:s', $timestamp);
        }

        return $data;
    }

    private function storeImage(?UploadedFile $file, string $field): string
    {
        if ($file === null || ! $file->isValid()) {
            throw new ValidationException('Please upload a valid advert image.', [$field => 'Please upload an image.']);
        }
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $mime = $file->getMimeType();
        if (! isset($allowed[$mime]) || @getimagesize($file->getTempName()) === false) {
            throw new ValidationException('Advert images must be PNG, JPG or WEBP.', [$field => 'Use a PNG, JPG or WEBP image.']);
        }
        $maxKb = config(Indawo::class)->maxBrandingUploadKb * 2;
        if ($file->getSizeByUnit('kb') > $maxKb) {
            throw new ValidationException("Advert images must be smaller than {$maxKb} KB.", [$field => "Maximum size is {$maxKb} KB."]);
        }
        $dir = 'uploads/platform/adverts';
        $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        service('storage')->public()->putFile($dir . '/' . $name, $file->getTempName(), $mime);

        return $dir . '/' . $name;
    }

    private function removeManagedFile(?string $path): void
    {
        if (\App\Core\Storage\StoragePath::within($path, 'uploads/platform/adverts/')) {
            service('storage')->public()->delete($path);
        }
    }

    private function present(array $advert): array
    {
        $advert['image_url'] = service('storage')->publicUrl($advert['image_path']);
        $advert['mobile_image_url'] = service('storage')->publicUrl($advert['mobile_image_path']);
        $advert['click_through_rate'] = (int) ($advert['impressions'] ?? 0) > 0 ? round((int) $advert['clicks'] / (int) $advert['impressions'] * 100, 2) : 0;

        return $advert;
    }
}
