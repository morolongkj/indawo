<?php

namespace App\Modules\Organisations\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ValidationException;
use App\Core\Tenancy\TenantContext;
use App\Models\TenantModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Indawo;

/**
 * The current tenant's own organisation profile. Always operates on the
 * tenant in context — there is no way to address another organisation here.
 */
final class OrganisationService
{
    private const PROFILE_FIELDS = [
        'name', 'legal_name', 'email', 'phone', 'website', 'country', 'currency', 'timezone', 'locale',
        'address', 'tax_number', 'registration_number',
    ];

    private const BRANDING_FIELDS = [
        'primary_color', 'secondary_color', 'banner_url', 'tagline', 'about',
        'contact_email', 'contact_phone', 'whatsapp', 'facebook', 'instagram',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
    ) {
    }

    public function current(): array
    {
        return self::present($this->load());
    }

    public function update(array $data): array
    {
        $tenant = $this->load();
        $data   = array_intersect_key($data, array_flip(self::PROFILE_FIELDS));
        if (isset($data['address']) && ! is_array($data['address'])) {
            unset($data['address']);
        }
        if (isset($data['country'])) {
            $data['country'] = strtoupper(trim($data['country']));
        }
        if (isset($data['currency'])) {
            $data['currency'] = strtoupper(trim($data['currency']));
        }

        (new TenantModel())->update($tenant['id'], $data);
        $this->audit->log('organisation.updated', 'tenant', $tenant['id'], array_intersect_key($tenant, $data), $data);

        return $this->current();
    }

    public function updateBranding(array $data): array
    {
        $tenant   = $this->load();
        $old      = $tenant['branding'] ?? [];
        $branding = array_replace($old, array_intersect_key($data, array_flip(self::BRANDING_FIELDS)));

        (new TenantModel())->update($tenant['id'], ['branding' => $branding]);
        $this->audit->log('organisation.branding_updated', 'tenant', $tenant['id'], $old, $branding);

        return $this->current();
    }

    /**
     * Stores an uploaded logo. Raster images only (SVG is rejected because it
     * can carry scripts). Files get random names under public/uploads.
     */
    public function uploadLogo(?UploadedFile $file): array
    {
        $tenant = $this->load();
        $maxKb  = config(Indawo::class)->maxBrandingUploadKb;

        if ($file === null || ! $file->isValid()) {
            throw new ValidationException('Please upload a valid image.', ['logo' => 'Please upload a valid image.']);
        }
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];
        $mime    = $file->getMimeType(); // detected from content, not the client
        if (! isset($allowed[$mime]) || @getimagesize($file->getTempName()) === false) {
            throw new ValidationException('Logo must be a PNG, JPG or WEBP image.', ['logo' => 'Logo must be a PNG, JPG or WEBP image.']);
        }
        if ($file->getSizeByUnit('kb') > $maxKb) {
            throw new ValidationException("Logo must be smaller than {$maxKb} KB.", ['logo' => "Logo must be smaller than {$maxKb} KB."]);
        }

        $relativeDir = 'uploads/tenants/' . $tenant['id'] . '/branding';
        $name        = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
        $file->move(FCPATH . $relativeDir, $name);

        $path = $relativeDir . '/' . $name;
        (new TenantModel())->update($tenant['id'], ['logo_path' => $path]);
        $this->audit->log('organisation.logo_updated', 'tenant', $tenant['id'], ['logo_path' => $tenant['logo_path']], ['logo_path' => $path]);

        return $this->current();
    }

    /**
     * Client-safe representation of an organisation.
     */
    public static function present(?array $tenant): ?array
    {
        if ($tenant === null) {
            return null;
        }

        return [
            'id'                  => $tenant['id'],
            'name'                => $tenant['name'],
            'legal_name'          => $tenant['legal_name'],
            'slug'                => $tenant['slug'],
            'email'               => $tenant['email'],
            'phone'               => $tenant['phone'],
            'website'             => $tenant['website'],
            'country'             => $tenant['country'],
            'currency'            => $tenant['currency'],
            'timezone'            => $tenant['timezone'],
            'locale'              => $tenant['locale'] ?? 'en',
            'address'             => $tenant['address'] ?: (object) [],
            'tax_number'          => $tenant['tax_number'],
            'registration_number' => $tenant['registration_number'],
            'logo_url'            => $tenant['logo_path'] ? base_url($tenant['logo_path']) : null,
            'branding'            => $tenant['branding'] ?: (object) [],
            'status'              => $tenant['status'],
            'trial_ends_at'       => $tenant['trial_ends_at'],
            'public_url'          => '/' . $tenant['slug'],
        ];
    }

    /** Public page subset (no tax/registration numbers, no status). */
    public static function presentPublic(array $tenant): array
    {
        $full = self::present($tenant);

        return array_intersect_key($full, array_flip(['name', 'slug', 'email', 'phone', 'website', 'country', 'currency', 'timezone', 'address', 'logo_url', 'branding']));
    }

    private function load(): array
    {
        // Re-read so responses reflect the latest saved values.
        return (new TenantModel())->find($this->context->requireTenantId());
    }
}
