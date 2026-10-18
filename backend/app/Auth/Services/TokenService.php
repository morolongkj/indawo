<?php

namespace App\Auth\Services;

use App\Core\Auth\JwtService;
use App\Core\Exceptions\UnauthorizedException;
use App\Core\Support\Uuid;
use App\Models\RefreshTokenModel;
use Config\Indawo;

/**
 * Issues access + refresh token pairs.
 *
 * Refresh tokens are opaque "<id>.<secret>" strings; only a SHA-256 hash of
 * the secret is stored. Every refresh rotates the token. Presenting an
 * already-rotated token is treated as theft: the whole token family is
 * revoked and the user must log in again.
 */
final class TokenService
{
    public function __construct(
        private readonly JwtService $jwt,
        private readonly Indawo $config,
    ) {
    }

    /**
     * @return array{access_token:string, token_type:string, expires_in:int, refresh_token:string, refresh_expires_in:int}
     */
    public function issuePair(string $subjectType, string $subjectId, ?string $tenantId, ?string $familyId = null): array
    {
        $access  = $this->jwt->issue($subjectType, $subjectId, $tenantId);
        $refresh = $this->createRefreshToken($subjectType, $subjectId, $tenantId, $familyId ?? Uuid::v7());

        return [
            'access_token'       => $access['token'],
            'token_type'         => 'Bearer',
            'expires_in'         => $access['expires_in'],
            'refresh_token'      => $refresh['token'],
            'refresh_expires_in' => $this->config->refreshTokenTtl,
        ];
    }

    /**
     * Validates and rotates a refresh token.
     *
     * @return array{row: array, pair: array}
     */
    public function rotate(string $refreshToken): array
    {
        $model = new RefreshTokenModel();
        $row   = $this->lookup($refreshToken);

        if (strtotime($row['expires_at']) < time()) {
            throw new UnauthorizedException('Session expired. Please sign in again.', [], 'REFRESH_TOKEN_EXPIRED');
        }
        if ($row['revoked_at'] !== null) {
            if ($this->isBenignReuse($row)) {
                // Two tabs (or a retried request whose response was lost) refreshed with
                // the same token moments apart: keep the session going.
                return ['row' => $row, 'pair' => $this->issuePair($row['subject_type'], $row['subject_id'], $row['tenant_id'], $row['family_id'])];
            }
            if ($row['replaced_by'] !== null) {
                // A long-rotated token presented again: treat as theft and end the session family.
                $model->where('family_id', $row['family_id'])->where('revoked_at', null)
                    ->set(['revoked_at' => date('Y-m-d H:i:s')])->update();
            }

            throw new UnauthorizedException('Session is no longer valid. Please sign in again.', [], 'REFRESH_TOKEN_REUSED');
        }

        $pair  = $this->issuePair($row['subject_type'], $row['subject_id'], $row['tenant_id'], $row['family_id']);
        $newId = explode('.', $pair['refresh_token'])[0];
        // Atomic rotation: only one concurrent request can retire this token.
        $db = db_connect();
        $db->table('refresh_tokens')->where('id', $row['id'])->where('revoked_at', null)
            ->update(['revoked_at' => date('Y-m-d H:i:s'), 'replaced_by' => $newId]);
        if ($db->affectedRows() !== 1) {
            // Lost the race to a simultaneous refresh; the new pair is still valid (same family).
            log_message('info', 'Concurrent refresh for token family {family}', ['family' => $row['family_id']]);
        }

        return ['row' => $row, 'pair' => $pair];
    }

    /** Seconds after rotation during which the previous refresh token is still honoured. */
    public const REUSE_GRACE_SECONDS = 60;

    /**
     * A rotated (not logged-out) token presented again within the grace period
     * is a race between tabs or a lost response, not theft.
     */
    private function isBenignReuse(array $row): bool
    {
        return $row['replaced_by'] !== null
            && $row['revoked_at'] !== null
            && time() - strtotime($row['revoked_at']) <= self::REUSE_GRACE_SECONDS
            // The family must still be live (not ended by logout or theft detection).
            && (new RefreshTokenModel())->where('family_id', $row['family_id'])->where('revoked_at', null)->countAllResults() > 0;
    }

    public function revoke(string $refreshToken): void
    {
        try {
            $row = $this->lookup($refreshToken);
        } catch (UnauthorizedException) {
            return;
        }

        (new RefreshTokenModel())->where('family_id', $row['family_id'])->where('revoked_at', null)
            ->set(['revoked_at' => date('Y-m-d H:i:s')])->update();
    }

    public function revokeAllFor(string $subjectType, string $subjectId): void
    {
        (new RefreshTokenModel())->where('subject_type', $subjectType)->where('subject_id', $subjectId)
            ->where('revoked_at', null)->set(['revoked_at' => date('Y-m-d H:i:s')])->update();
    }

    /** @return array{token:string, id:string} */
    private function createRefreshToken(string $subjectType, string $subjectId, ?string $tenantId, string $familyId): array
    {
        $id      = Uuid::v7();
        $secret  = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        $request = service('request');

        (new RefreshTokenModel())->insert([
            'id'           => $id,
            'subject_type' => $subjectType,
            'subject_id'   => $subjectId,
            'tenant_id'    => $tenantId,
            'family_id'    => $familyId,
            'token_hash'   => hash('sha256', $secret),
            'expires_at'   => date('Y-m-d H:i:s', time() + $this->config->refreshTokenTtl),
            'ip_address'   => method_exists($request, 'getIPAddress') ? $request->getIPAddress() : null,
            'user_agent'   => method_exists($request, 'getUserAgent') ? mb_substr((string) $request->getUserAgent(), 0, 255) : null,
        ]);

        return ['token' => $id . '.' . $secret, 'id' => $id];
    }

    private function lookup(string $refreshToken): array
    {
        $parts = explode('.', $refreshToken, 2);
        if (count($parts) !== 2 || ! Uuid::isValid($parts[0])) {
            throw new UnauthorizedException('Invalid refresh token.', [], 'REFRESH_TOKEN_INVALID');
        }

        $row = (new RefreshTokenModel())->find($parts[0]);
        if ($row === null || ! hash_equals($row['token_hash'], hash('sha256', $parts[1]))) {
            throw new UnauthorizedException('Invalid refresh token.', [], 'REFRESH_TOKEN_INVALID');
        }

        return $row;
    }
}
