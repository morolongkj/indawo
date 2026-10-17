<?php

namespace App\Auth\Services;

use App\Core\Audit\AuditService;
use App\Core\Auth\JwtService;
use App\Core\Exceptions\TenantInactiveException;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Exceptions\ValidationException;
use App\Core\Tenancy\TenantContext;
use App\Models\PlatformAdminModel;
use App\Models\TenantModel;
use App\Modules\Users\Models\UserModel;

/**
 * Credential checks and session lifecycle for tenant users and platform
 * administrators. Error messages are deliberately generic to avoid account
 * enumeration.
 */
final class AuthService
{
    private static ?string $dummyHash = null;

    public function __construct(
        private readonly TokenService $tokens,
        private readonly AuditService $audit,
        private readonly TenantContext $context,
    ) {
    }

    /** Verifying against a real hash keeps timing similar when the account does not exist. */
    private static function dummyHash(): string
    {
        return self::$dummyHash ??= self::hashPassword(bin2hex(random_bytes(16)));
    }

    public static function hashPassword(string $password): string
    {
        return password_hash($password, defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT);
    }

    /**
     * Tenant user login. The organisation slug is optional when the email is
     * unique across organisations.
     */
    public function login(string $email, string $password, ?string $organisation = null): array
    {
        $email   = strtolower(trim($email));
        $tenants = new TenantModel();

        if ($organisation !== null && $organisation !== '') {
            $tenant     = $tenants->findBySlug($organisation);
            $candidates = $tenant ? $this->usersByEmail($email, [$tenant['id']]) : [];
        } else {
            $candidates = $this->usersByEmail($email);
            if (count($candidates) > 1) {
                throw new ValidationException('This email belongs to more than one organisation. Please specify your organisation.', [
                    'organisation' => 'Organisation is required.',
                ], 'ORGANISATION_REQUIRED');
            }
        }

        $user = $candidates[0] ?? null;

        if ($user === null || ! password_verify($password, $user['password_hash'] ?? self::dummyHash())) {
            $this->audit->log('auth.login_failed', 'user', $user['id'] ?? null, null, null, ['email' => $email], tenantId: $user['tenant_id'] ?? null, actor: $user ? ['id' => $user['id'], 'name' => $user['name']] : null, actorType: TenantContext::ACTOR_USER);

            throw new UnauthorizedException('Invalid email or password.', [], 'INVALID_CREDENTIALS');
        }

        if ($user['status'] !== 'active') {
            throw new UnauthorizedException('Your account is disabled. Contact your administrator.', [], 'ACCOUNT_DISABLED');
        }

        $tenant = $tenants->find($user['tenant_id']);
        $this->assertTenantCanSignIn($tenant);

        $this->rehashIfNeeded($user, $password);
        (new UserModel())->forTenant($tenant['id'])->update($user['id'], ['last_login_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('auth.login', 'user', $user['id'], tenantId: $tenant['id'], actor: $user, actorType: TenantContext::ACTOR_USER);

        return $this->tokens->issuePair(JwtService::TYPE_USER, $user['id'], $tenant['id']);
    }

    public function platformLogin(string $email, string $password): array
    {
        $model = new PlatformAdminModel();
        $admin = $model->where('email', strtolower(trim($email)))->first();

        if ($admin === null || ! password_verify($password, $admin['password_hash'] ?? self::dummyHash()) || ! (int) $admin['is_active']) {
            $this->audit->log('platform.login_failed', 'platform_admin', $admin['id'] ?? null, metadata: ['email' => $email], actorType: TenantContext::ACTOR_PLATFORM);

            throw new UnauthorizedException('Invalid email or password.', [], 'INVALID_CREDENTIALS');
        }

        $model->update($admin['id'], ['last_login_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('platform.login', 'platform_admin', $admin['id'], actor: $admin, actorType: TenantContext::ACTOR_PLATFORM);

        return $this->tokens->issuePair(JwtService::TYPE_PLATFORM, $admin['id'], null);
    }

    public function refresh(string $refreshToken): array
    {
        $result = $this->tokens->rotate($refreshToken);
        $row    = $result['row'];

        // Re-check the subject is still allowed in on every refresh.
        if ($row['subject_type'] === JwtService::TYPE_USER) {
            $user = (new UserModel())->forTenant($row['tenant_id'])->find($row['subject_id']);
            if ($user === null || $user['status'] !== 'active') {
                $this->tokens->revoke($result['pair']['refresh_token']);
                throw new UnauthorizedException('Your account is no longer active.', [], 'ACCOUNT_DISABLED');
            }
            $this->assertTenantCanSignIn((new TenantModel())->find($row['tenant_id']));
        } else {
            $admin = (new PlatformAdminModel())->find($row['subject_id']);
            if ($admin === null || ! (int) $admin['is_active']) {
                $this->tokens->revoke($result['pair']['refresh_token']);
                throw new UnauthorizedException('Your account is no longer active.', [], 'ACCOUNT_DISABLED');
            }
        }

        return $result['pair'];
    }

    public function logout(?string $refreshToken): void
    {
        if ($refreshToken) {
            $this->tokens->revoke($refreshToken);
        }
        if ($this->context->userId()) {
            $this->audit->log('auth.logout', $this->context->isPlatformAdmin() ? 'platform_admin' : 'user', $this->context->userId());
        }
    }

    public function changePassword(string $current, string $new): void
    {
        $userId = $this->context->userId();
        $model  = new UserModel();
        $user   = $model->find($userId) ?? throw new UnauthorizedException();

        if (! password_verify($current, $user['password_hash'])) {
            throw new ValidationException('Current password is incorrect.', ['current_password' => 'Current password is incorrect.']);
        }

        $model->update($userId, ['password_hash' => self::hashPassword($new), 'password_changed_at' => date('Y-m-d H:i:s')]);
        $this->tokens->revokeAllFor(JwtService::TYPE_USER, $userId);
        $this->audit->log('auth.password_changed', 'user', $userId);
    }

    public function assertTenantCanSignIn(?array $tenant): void
    {
        if ($tenant === null || $tenant['deleted_at'] !== null) {
            throw new UnauthorizedException('Invalid email or password.', [], 'INVALID_CREDENTIALS');
        }
        if (! in_array($tenant['status'], TenantModel::OPERATIONAL_STATUSES, true)) {
            throw new TenantInactiveException(
                $tenant['status'] === 'suspended'
                    ? 'This organisation has been suspended. Please contact support.'
                    : 'This organisation account is no longer active.',
                ['status' => $tenant['status']],
            );
        }
    }

    /** @return list<array> */
    private function usersByEmail(string $email, ?array $tenantIds = null): array
    {
        // Login is the one place we look a user up before a tenant is known.
        // Query directly (read-only) and then use scoped models from here on.
        $builder = db_connect()->table('users')->where('email', $email)->where('deleted_at', null);
        if ($tenantIds !== null) {
            $builder->whereIn('tenant_id', $tenantIds);
        }

        return $builder->limit(5)->get()->getResultArray();
    }

    private function rehashIfNeeded(array $user, string $password): void
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        if (password_needs_rehash($user['password_hash'], $algo)) {
            (new UserModel())->forTenant($user['tenant_id'])->update($user['id'], ['password_hash' => self::hashPassword($password)]);
        }
    }
}
