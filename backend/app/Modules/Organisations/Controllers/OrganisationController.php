<?php

namespace App\Modules\Organisations\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Organisations\Services\OrganisationService;
use CodeIgniter\HTTP\ResponseInterface;

final class OrganisationController extends ApiController
{
    private function service(): OrganisationService
    {
        return new OrganisationService($this->context(), service('audit'));
    }

    public function show(): ResponseInterface
    {
        return $this->ok($this->service()->current());
    }

    public function update(): ResponseInterface
    {
        $data = $this->validated([
            'name'                => 'permit_empty|string|min_length[2]|max_length[191]',
            'legal_name'          => 'permit_empty|string|max_length[191]',
            'email'               => 'permit_empty|valid_email|max_length[191]',
            'phone'               => 'permit_empty|string|max_length[50]',
            'website'             => 'permit_empty|valid_url_strict|max_length[191]',
            'country'             => 'permit_empty|alpha|exact_length[2]',
            'currency'            => 'permit_empty|alpha|exact_length[3]',
            'timezone'            => 'permit_empty|timezone',
            'locale'              => 'permit_empty|string|max_length[10]',
            'address'             => 'permit_empty',
            'tax_number'          => 'permit_empty|string|max_length[64]',
            'registration_number' => 'permit_empty|string|max_length[64]',
        ]);

        return $this->ok($this->service()->update($data), 'Organisation updated.');
    }

    public function updateBranding(): ResponseInterface
    {
        $data = $this->validated([
            'primary_color'   => 'permit_empty|regex_match[/^#[0-9a-fA-F]{6}$/]',
            'secondary_color' => 'permit_empty|regex_match[/^#[0-9a-fA-F]{6}$/]',
            'banner_url'      => 'permit_empty|valid_url_strict[https]|max_length[500]',
            'tagline'         => 'permit_empty|string|max_length[150]',
            'about'           => 'permit_empty|string|max_length[5000]',
            'contact_email'   => 'permit_empty|valid_email',
            'contact_phone'   => 'permit_empty|string|max_length[50]',
            'whatsapp'        => 'permit_empty|string|max_length[50]',
            'facebook'        => 'permit_empty|valid_url_strict[https]',
            'instagram'       => 'permit_empty|valid_url_strict[https]',
        ]);

        return $this->ok($this->service()->updateBranding($data), 'Branding updated.');
    }

    public function uploadHero(): ResponseInterface
    {
        return $this->ok($this->service()->uploadHero($this->request->getFile('hero')), 'Header image uploaded.');
    }

    public function removeHero(): ResponseInterface
    {
        return $this->ok($this->service()->removeHero(), 'Header image removed.');
    }

    public function uploadLogo(): ResponseInterface
    {
        return $this->ok($this->service()->uploadLogo($this->request->getFile('logo')), 'Logo uploaded.');
    }
}
