<?php

namespace App\Core\Validation;

use App\Core\Support\Uuid;

/**
 * Extra validation rules registered in Config\Validation.
 */
final class IndawoRules
{
    /** Accepts JSON booleans and their common string/int forms. */
    public function bool_like($value = null): bool
    {
        return in_array($value, [true, false, 0, 1, '0', '1', 'true', 'false'], true);
    }

    public function is_uuid($value = null): bool
    {
        return is_string($value) && Uuid::isValid($value);
    }

    /** An array whose every element is a UUID. */
    public function uuid_list($value = null): bool
    {
        if (! is_array($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (! is_string($item) || ! Uuid::isValid($item)) {
                return false;
            }
        }

        return true;
    }

    /** An array of non-empty strings (e.g. permission keys). */
    public function string_list($value = null): bool
    {
        if (! is_array($value)) {
            return false;
        }
        foreach ($value as $item) {
            if (! is_string($item) || $item === '' || strlen($item) > 100) {
                return false;
            }
        }

        return true;
    }

    public function is_array_value($value = null): bool
    {
        return is_array($value);
    }
}
