<?php

namespace App\Core\Support;

final class Input
{
    /** Normalise true/false/"1"/"0"/"true"/"false" to 0|1 for TINYINT columns. */
    public static function flag(mixed $value): int
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN) ? 1 : 0;
    }

    /**
     * Normalise the given keys of $data (when present) to 0|1.
     */
    public static function flags(array $data, array $keys): array
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = self::flag($data[$key]);
            }
        }

        return $data;
    }
}
