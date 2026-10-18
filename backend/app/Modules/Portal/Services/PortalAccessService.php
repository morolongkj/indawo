<?php

namespace App\Modules\Portal\Services;

use App\Core\Auth\JwtService;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Mail\Mailer;
use App\Core\Tenancy\TenantContext;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Portal\Models\PortalTokenModel;
use CodeIgniter\Events\Events;
use Config\Indawo;

/**
 * Passwordless customer access.
 *
 *  - login links: requested by email, single use, 30 minutes, full access
 *    to everything the customer owns at this organisation;
 *  - record links: returned by public booking/ticket flows, reusable for 30
 *    days, limited to that one record and its documents.
 *
 * Only token hashes are stored.
 */
final class PortalAccessService
{
    public function __construct(private readonly TenantContext $context, private readonly Indawo $config)
    {
    }

    public static function make(): self
    {
        return new self(service('tenantContext'), config(Indawo::class));
    }

    /** Record-scoped link for a customer, e.g. after a public booking. */
    public function linkFor(string $customerId, ?string $scope = null): string
    {
        $token = $this->issue($customerId, 'record', $scope, '+30 days');

        return $this->url($token);
    }

    /** Emails a login link when the address belongs to a customer. Silent otherwise (no enumeration). */
    public function requestLoginLink(string $email): void
    {
        $customer = (new CustomerModel())->where('email', strtolower(trim($email)))->where('status !=', 'blocked')->orderBy('created_at')->first();
        if ($customer === null) {
            return;
        }
        $recent = (new PortalTokenModel())->where('customer_id', $customer['id'])->where('purpose', 'login')
            ->where('created_at >=', date('Y-m-d H:i:s', strtotime('-2 minutes')))->countAllResults();
        if ($recent > 0) {
            return; // throttle repeated requests for the same customer
        }
        $url = $this->url($this->issue($customer['id'], 'login', null, '+30 minutes'));
        $tenant = $this->context->tenant();
        $name = CustomerService::present($customer)['display_name'];
        $html = '<p>Hello ' . esc($name) . ',</p><p>Use the secure link below to view your bookings, invoices, payments and tickets with '
            . esc($tenant['name'] ?? 'us') . '. The link expires in 30 minutes and can be used once.</p>'
            . '<p><a href="' . esc($url, 'attr') . '">Open my customer portal</a></p><p>If you did not request this, you can ignore this email.</p>';
        (new Mailer())->send($customer['email'], 'Your ' . ($tenant['name'] ?? 'customer') . ' portal link', $html, $tenant['name'] ?? null, $tenant['email'] ?? null);
        Events::trigger('portal.linkSent', ['customer_id' => $customer['id']]);
    }

    /** Exchanges a link token for a portal session. */
    public function exchange(string $token): array
    {
        $row = (new PortalTokenModel())->where('token_hash', hash('sha256', $token))->first();
        if ($row === null || $row['expires_at'] < date('Y-m-d H:i:s') || ($row['purpose'] === 'login' && $row['used_at'] !== null)) {
            throw new UnauthorizedException('This link has expired. Request a new one.', [], 'PORTAL_LINK_EXPIRED');
        }
        $customer = (new CustomerModel())->find($row['customer_id']);
        if ($customer === null || $customer['status'] === 'blocked') {
            throw new UnauthorizedException('This link is no longer valid.', [], 'PORTAL_LINK_EXPIRED');
        }
        if ($row['purpose'] === 'login') {
            $updated = db_connect()->table('customer_portal_tokens')->where('id', $row['id'])->where('used_at', null)->update(['used_at' => date('Y-m-d H:i:s')]);
            if (! $updated || db_connect()->affectedRows() !== 1) {
                throw new UnauthorizedException('This link has already been used.', [], 'PORTAL_LINK_EXPIRED');
            }
        }
        return $this->startSession($customer, $row['scope'], 'link');
    }

    /** Whether "Sign in with Google" is offered on this organisation's portal. */
    public function googleEnabled(): bool
    {
        return service('googleTokenVerifier')->enabled()
            && service('featureService')->isEnabled('customer_google_sign_in', $this->context->requireTenantId());
    }

    /**
     * Signs a customer in with a verified Google ID token. The verified email
     * finds the organisation's existing customer; when there is none, a new
     * customer is created (sign-up). Always a full-access session.
     */
    public function googleSignIn(string $credential): array
    {
        if (! $this->googleEnabled()) {
            throw new UnauthorizedException('Google sign-in is not available here.', [], 'GOOGLE_SIGNIN_DISABLED');
        }
        $identity = service('googleTokenVerifier')->verify($credential);
        $existing = (new CustomerModel())->where('email', $identity['email'])->orderBy('created_at')->first();
        if ($existing !== null && $existing['status'] === 'blocked') {
            throw new UnauthorizedException('We cannot sign you in. Please contact the organisation.', [], 'CUSTOMER_BLOCKED');
        }
        $customer = $existing ?? (new CustomerModel())->find(
            (new CustomerService($this->context, service('audit')))->create([
                'type' => 'individual', 'name' => mb_substr($identity['name'], 0, 150), 'email' => $identity['email'],
                'source' => 'portal', 'status' => 'active',
            ])['id'],
        );

        return [...$this->startSession($customer, null, 'google'), 'created' => $existing === null];
    }

    private function startSession(array $customer, ?string $scope, string $method): array
    {
        $claims = $scope !== null ? ['scp' => $scope] : [];
        $session = service('jwt')->issue(JwtService::TYPE_CUSTOMER, $customer['id'], $this->context->requireTenantId(), $claims, $this->config->customerSessionTtl);
        service('audit')->log('portal.session_started', 'customer', $customer['id'], null, ['scope' => $scope, 'method' => $method], actorType: TenantContext::ACTOR_CUSTOMER, actor: ['id' => null, 'name' => $customer['name']]);

        return [
            'access_token' => $session['token'],
            'expires_in' => $session['expires_in'],
            'scope' => $scope,
            'customer' => ['name' => CustomerService::present($customer)['display_name'], 'email' => $customer['email']],
        ];
    }

    private function issue(string $customerId, string $purpose, ?string $scope, string $ttl): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        (new PortalTokenModel())->create([
            'customer_id' => $customerId, 'token_hash' => hash('sha256', $token), 'purpose' => $purpose, 'scope' => $scope,
            'expires_at' => date('Y-m-d H:i:s', strtotime($ttl)), 'created_at' => date('Y-m-d H:i:s'),
        ]);

        return $token;
    }

    private function url(string $token): string
    {
        // Links use the organisation's primary custom domain once verified.
        $domain = \App\Modules\Organisations\Services\DomainResolver::primaryFor($this->context->requireTenantId());
        $base = $domain !== null ? 'https://' . $domain : rtrim($this->config->frontendUrl, '/');

        return $base . '/' . rawurlencode($this->context->tenant()['slug'] ?? '') . '/portal?token=' . $token;
    }
}
