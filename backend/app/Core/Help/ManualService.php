<?php

namespace App\Core\Help;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Pdf\PdfRenderer;
use App\Core\Tenancy\TenantContext;
use Config\Indawo;

/**
 * Builds user manuals as branded PDFs.
 *
 *  - role manuals: the full guide for one staff role (Config\Indawo templates);
 *  - "my manual": every section the signed-in user can actually use, given
 *    their permissions and the organisation's enabled modules;
 *  - platform and customer manuals.
 *
 * Inside an organisation, sections for modules it has not enabled are left
 * out. Offline (indawo:manuals) every section is included.
 */
final class ManualService
{
    private const STAFF_EXCLUDED = ['platform', 'customer-booking', 'customer-portal'];

    /** Address printed in offline manuals (indawo:manuals --url); null = the configured frontend URL. */
    private ?string $offlineUrl = null;

    public function __construct(private readonly TenantContext $context, private readonly Indawo $config)
    {
    }

    public function withOfflineUrl(?string $url): self
    {
        $this->offlineUrl = $url;

        return $this;
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), config(Indawo::class));
    }

    /**
     * Manuals the current staff user may download: their own roles' manuals,
     * or every role manual for people who manage roles.
     *
     * @return list<array{key: string, title: string, audience: string}>
     */
    public function available(): array
    {
        $all = service('permissionService')->has('role.view');
        $mine = $this->userRoleSlugs();
        $out = [];
        foreach (array_keys(ManualCatalog::ROLES) as $key) {
            if ($all || in_array($key, $mine, true)) {
                $manual = ManualCatalog::manual($key);
                $out[] = ['key' => $key, 'title' => $manual['title'], 'audience' => $manual['audience'], 'yours' => in_array($key, $mine, true)];
            }
        }

        return $out;
    }

    /** PDF of one staff role's manual, trimmed to the organisation's enabled modules. */
    public function rolePdf(string $role): array
    {
        $manual = ManualCatalog::manual($role);
        if ($manual === null || ! isset(ManualCatalog::ROLES[$role])) {
            throw new NotFoundException('Manual not found.');
        }
        if (! service('permissionService')->has('role.view') && ! in_array($role, $this->userRoleSlugs(), true)) {
            throw new ForbiddenException('You can download the manual for your own role.');
        }

        return $this->pdf($manual, $this->sectionsFor($manual['sections'], false));
    }

    /** PDF of everything the signed-in user can use (permissions + enabled modules). */
    public function personalPdf(): array
    {
        $user = $this->context->user() ?? throw new ForbiddenException('Sign in to download your manual.');
        $keys = array_values(array_diff(array_keys(ManualCatalog::SECTIONS), self::STAFF_EXCLUDED));
        $manual = [
            'key' => 'my-manual', 'title' => 'Your guide',
            'audience' => 'Written for ' . trim((string) ($user['name'] ?? $user['email'] ?? 'you')) . ', covering exactly the screens you can use.',
            'sections' => $keys,
        ];

        return $this->pdf($manual, $this->sectionsFor($keys, true));
    }

    /** Platform or customer manual (no organisation filtering). */
    public function specialPdf(string $key): array
    {
        $manual = isset(ManualCatalog::SPECIAL[$key]) ? ManualCatalog::manual($key) : throw new NotFoundException('Manual not found.');

        return $this->pdf($manual, $this->sectionsFor($manual['sections'], false));
    }

    /**
     * Renders any manual with every section (used by indawo:manuals to
     * write the offline set).
     *
     * @return array{0: string, 1: string} bytes, filename
     */
    public function offlinePdf(string $key): array
    {
        $manual = ManualCatalog::manual($key) ?? throw new NotFoundException('Manual not found.');
        $sections = [];
        foreach ($manual['sections'] as $sectionKey) {
            $sections[] = $this->section($sectionKey);
        }

        return $this->pdf($manual, $sections);
    }

    // ---------------------------------------------------------------------

    /** @return list<array{key: string, title: string, html: string}> */
    private function sectionsFor(array $keys, bool $byPermission): array
    {
        $tenantId = $this->context->tenantId();
        $out = [];
        foreach ($keys as $key) {
            [, $permissions, $module] = ManualCatalog::SECTIONS[$key];
            if ($tenantId !== null && $module !== null && ! service('moduleService')->isEnabled($module, $tenantId)) {
                continue;
            }
            if ($byPermission && $permissions !== [] && ! service('permissionService')->hasAny($permissions)) {
                continue;
            }
            $out[] = $this->section($key);
        }

        return $out;
    }

    private function section(string $key): array
    {
        $title = ManualCatalog::SECTIONS[$key][0] ?? throw new NotFoundException('Unknown manual section.');
        $tenant = $this->context->tenant();

        return ['key' => $key, 'title' => $title, 'html' => view('manuals/sections/' . $key, [
            'org' => $tenant['name'] ?? 'your organisation',
            'appUrl' => rtrim($this->offlineUrl ?? $this->appUrl(), '/'),
            'slug' => $tenant['slug'] ?? 'your-organisation',
        ], ['saveData' => false])];
    }

    /** @return array{0: string, 1: string} bytes, filename */
    private function pdf(array $manual, array $sections): array
    {
        $tenant = $this->context->tenant();
        $bytes = (new PdfRenderer())->render('manual', [
            'manual' => $manual,
            'sections' => $sections,
            'org' => $tenant !== null ? PdfRenderer::organisation($tenant) : null,
            'generated' => date('j F Y'),
        ]);
        $name = 'indawo-user-manual-' . str_replace('_', '-', $manual['key']) . '.pdf';

        return [$bytes, $name];
    }

    /** The organisation's primary custom domain when verified, else the app URL. */
    private function appUrl(): string
    {
        $tenantId = $this->context->tenantId();
        $domain = $tenantId !== null ? \App\Modules\Organisations\Services\DomainResolver::primaryFor($tenantId) : null;

        return $domain !== null ? 'https://' . $domain : $this->config->frontendUrl;
    }

    /** @return list<string> slugs of the signed-in user's roles */
    private function userRoleSlugs(): array
    {
        $userId = $this->context->userId();
        if ($userId === null) {
            return [];
        }

        return array_column(db_connect()->table('user_roles ur')->select('r.slug')->join('roles r', 'r.id = ur.role_id')
            ->where('ur.user_id', $userId)->where('r.tenant_id', $this->context->requireTenantId())->get()->getResultArray(), 'slug');
    }
}
