<?php

namespace App\Modules\Organisations\Controllers;

use App\Core\Exceptions\NotFoundException;
use App\Core\Http\ApiController;
use App\Modules\Organisations\Services\DomainResolver;
use App\Modules\Organisations\Services\DomainService;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Indawo;

final class DomainsController extends ApiController
{
    private function service(): DomainService
    {
        return new DomainService($this->context(), service('audit'), service('domainVerifier'), config(Indawo::class));
    }

    public function index(): ResponseInterface
    {
        return $this->ok($this->service()->list());
    }

    public function create(): ResponseInterface
    {
        $data = $this->validated(['domain' => 'required|string|max_length[253]']);

        return $this->created($this->service()->add($data['domain']), 'Domain added. Create the DNS record, then verify.');
    }

    public function verify(string $id): ResponseInterface
    {
        $domain = $this->service()->verify($id);

        return $this->ok($domain, $domain['status'] === 'verified' ? 'Domain verified.' : 'Domain not verified yet.');
    }

    public function primary(string $id): ResponseInterface
    {
        return $this->ok($this->service()->makePrimary($id), 'Primary domain updated.');
    }

    public function delete(string $id): ResponseInterface
    {
        $this->service()->remove($id);

        return $this->ok(null, 'Domain removed.');
    }

    /** Public: which organisation a custom domain belongs to (used by the SPA on boot). */
    public function resolve(): ResponseInterface
    {
        $host = (string) ($this->request->getGet('host') ?? '');
        $tenant = DomainResolver::resolve($host) ?? throw new NotFoundException('Unknown domain.');

        return $this->ok($tenant);
    }
}
