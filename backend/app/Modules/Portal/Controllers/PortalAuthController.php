<?php

namespace App\Modules\Portal\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Portal\Services\PortalAccessService;
use CodeIgniter\HTTP\ResponseInterface;

/** Public, slug-scoped endpoints that start a customer portal session. */
final class PortalAuthController extends ApiController
{
    public function requestLink(string $slug): ResponseInterface
    {
        $data = $this->validated(['email' => 'required|valid_email|max_length[191]']);
        PortalAccessService::make()->requestLoginLink($data['email']);

        return $this->ok(null, 'If we have your email on file, a secure portal link is on its way.');
    }

    /** Sign-in options for the portal screen (Google client ID when offered). */
    public function options(string $slug): ResponseInterface
    {
        $service = PortalAccessService::make();

        return $this->ok(['google_client_id' => $service->googleEnabled() ? service('googleTokenVerifier')->clientId() : null]);
    }

    public function google(string $slug): ResponseInterface
    {
        $data = $this->validated(['credential' => 'required|string|min_length[20]|max_length[4096]']);
        $session = PortalAccessService::make()->googleSignIn($data['credential']);

        return $this->ok($session, $session['created'] ? 'Welcome! Your customer account has been created.' : 'Signed in with Google.');
    }

    public function session(string $slug): ResponseInterface
    {
        $data = $this->validated(['token' => 'required|string|min_length[20]|max_length[100]']);

        return $this->ok(PortalAccessService::make()->exchange($data['token']));
    }
}
