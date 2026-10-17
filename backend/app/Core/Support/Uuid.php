<?php

namespace App\Core\Support;

/**
 * UUID generation. We use UUIDv7 (time-ordered) so primary keys stay
 * index-friendly in MySQL InnoDB while remaining non-guessable.
 */
final class Uuid
{
    public static function v7(): string
    {
        $ms    = (int) floor(microtime(true) * 1000);
        $bytes = random_bytes(16);

        // 48-bit big-endian millisecond timestamp
        $bytes[0] = chr(($ms >> 40) & 0xFF);
        $bytes[1] = chr(($ms >> 32) & 0xFF);
        $bytes[2] = chr(($ms >> 24) & 0xFF);
        $bytes[3] = chr(($ms >> 16) & 0xFF);
        $bytes[4] = chr(($ms >> 8) & 0xFF);
        $bytes[5] = chr($ms & 0xFF);

        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x70); // version 7
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80); // RFC 4122 variant

        $hex = bin2hex($bytes);

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($hex, 0, 8),
            substr($hex, 8, 4),
            substr($hex, 12, 4),
            substr($hex, 16, 4),
            substr($hex, 20, 12),
        );
    }

    public static function isValid(?string $value): bool
    {
        return $value !== null
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $value) === 1;
    }
}
