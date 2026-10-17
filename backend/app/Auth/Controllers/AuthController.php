<?php

namespace App\Auth\Controllers;

use App\Core\Exceptions\ForbiddenException;
use App\Core\Http\ApiController;
use App\Models\PlatformSettingModel;
use App\Platform\Services\TenantProvisioningService;
use CodeIgniter\HTTP\ResponseInterface;

final class AuthController extends ApiController
{
    public function login(): ResponseInterface
    {
        $data = $this->validated([
            'email'        => 'required|valid_email',
            'password'     => 'required|string|max_length[128]',
            'organisation' => 'permit_empty|alpha_dash|max_length[100]',
        ]);

        $tokens = service('authService')->login($data['email'], $data['password'], $data['organisation'] ?? null);

        return $this->ok($tokens, 'Signed in.');
    }

    /**
     * Self-service organisation signup (starts a free trial on the default plan).
     */
    public function register(): ResponseInterface
    {
        if (! (new PlatformSettingModel())->get('signup_enabled')) {
            throw new ForbiddenException('Self-service signup is currently disabled.', [], 'SIGNUP_DISABLED');
        }

        $data = $this->validated([
            'organisation_name' => 'required|string|min_length[2]|max_length[191]',
            'slug'              => 'permit_empty|alpha_dash|min_length[3]|max_length[60]',
            'name'              => 'required|string|min_length[2]|max_length[150]',
            'email'             => 'required|valid_email|max_length[191]',
            'password'          => 'required|string|min_length[10]|max_length[128]',
            'phone'             => 'permit_empty|string|max_length[50]',
            'country'           => 'permit_empty|alpha|exact_length[2]',
        ]);

        $provisioning = new TenantProvisioningService(service('subscriptionService'), service('moduleService'), $this->context(), service('audit'));
        $result       = $provisioning->provision([
            'name'    => $data['organisation_name'],
            ...(empty($data['slug']) ? [] : ['slug' => strtolower($data['slug'])]),
            'email'   => $data['email'],
            'phone'   => $data['phone'] ?? null,
            'country' => strtoupper($data['country'] ?? 'LS'),
            'admin'   => ['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password']],
        ]);

        $tokens = service('authService')->login($data['email'], $data['password'], $result['tenant']['slug']);

        return $this->created([...$tokens, 'organisation' => ['slug' => $result['tenant']['slug']]], 'Organisation created. Your free trial has started.');
    }

    public function refresh(): ResponseInterface
    {
        $data = $this->validated(['refresh_token' => 'required|string|max_length[255]']);

        return $this->ok(service('authService')->refresh($data['refresh_token']));
    }

    public function logout(): ResponseInterface
    {
        $data = $this->input();
        service('authService')->logout(is_string($data['refresh_token'] ?? null) ? $data['refresh_token'] : null);

        return $this->ok(null, 'Signed out.');
    }

    public function me(): ResponseInterface
    {
        return $this->ok(service('sessionService')->tenantProfile());
    }

    public function changePassword(): ResponseInterface
    {
        $data = $this->validated([
            'current_password' => 'required|string',
            'new_password'     => 'required|string|min_length[10]|max_length[128]|differs[current_password]',
        ]);
        service('authService')->changePassword($data['current_password'], $data['new_password']);

        return $this->ok(null, 'Password changed. Please sign in again on your other devices.');
    }

    public function platformLogin(): ResponseInterface
    {
        $data = $this->validated([
            'email'    => 'required|valid_email',
            'password' => 'required|string|max_length[128]',
        ]);

        return $this->ok(service('authService')->platformLogin($data['email'], $data['password']), 'Signed in.');
    }

    public function platformMe(): ResponseInterface
    {
        return $this->ok(service('sessionService')->platformProfile());
    }
}
