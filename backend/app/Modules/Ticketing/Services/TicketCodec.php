<?php

namespace App\Modules\Ticketing\Services;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Config\Indawo;

/**
 * Ticket QR payloads: IDW1.<code>.<signature>
 *
 * - code: 20 random base32 chars (100 bits) stored on the ticket; it is
 *   never derived from a database id, so tickets cannot be enumerated.
 * - signature: HMAC-SHA256(tenant_id|code), so a forged or cross-tenant
 *   code is rejected before any lookup.
 */
final class TicketCodec
{
    private const PREFIX = 'IDW1';
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function newCode(): string
    {
        $bytes = random_bytes(20);
        $code = '';
        for ($i = 0; $i < 20; $i++) {
            $code .= self::ALPHABET[ord($bytes[$i]) % 32];
        }

        return $code;
    }

    public static function payload(string $tenantId, string $code): string
    {
        return self::PREFIX . '.' . $code . '.' . self::sign($tenantId, $code);
    }

    /** Returns the ticket code when the payload is authentic for this tenant, otherwise null. */
    public static function verify(string $tenantId, string $payload): ?string
    {
        $parts = explode('.', strtoupper(trim($payload)));
        if (count($parts) !== 3 || $parts[0] !== self::PREFIX || ! preg_match('/^[A-Z2-9]{20}$/', $parts[1])) {
            return null;
        }

        return hash_equals(self::sign($tenantId, $parts[1]), $parts[2]) ? $parts[1] : null;
    }

    /**
     * QR code as a data URI for <img> tags (portal and ticket PDF). PNG when
     * PHP's GD extension is available; otherwise SVG, which browsers and
     * dompdf render without any image extension.
     */
    public static function qrDataUri(string $payload): string
    {
        $png = extension_loaded('gd');
        $options = new QROptions([
            'outputType' => $png ? QROutputInterface::GDIMAGE_PNG : QROutputInterface::MARKUP_SVG,
            'eccLevel' => EccLevel::M,
            'scale' => 6,
            'outputBase64' => true,
            // SVG: one path per colour and no light modules keeps the file small and dompdf-friendly.
            'connectPaths' => true,
            'drawLightModules' => false,
        ]);

        return (new QRCode($options))->render($payload);
    }

    private static function sign(string $tenantId, string $code): string
    {
        return strtoupper(substr(hash_hmac('sha256', $tenantId . '|' . $code, config(Indawo::class)->signingKey('ticket-qr')), 0, 24));
    }
}
