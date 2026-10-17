<?php

namespace App\Core\Validation;

use App\Core\Exceptions\ValidationException;

/**
 * Wraps CodeIgniter validation: validates an array against rules, throws a
 * ValidationException (422) with field errors on failure, and returns only
 * the keys that were declared in the rules (mass-assignment protection).
 */
final class Validator
{
    public static function validate(array $data, array $rules, array $messages = []): array
    {
        $validation = service('validation', null, false);
        $validation->setRules($rules, $messages);

        if (! $validation->run($data)) {
            throw new ValidationException('The given data was invalid.', $validation->getErrors());
        }

        $out = [];
        foreach (array_keys($rules) as $field) {
            // Only top-level keys; nested "a.*" rules keep the parent key.
            $key = explode('.', $field)[0];
            if (array_key_exists($key, $data)) {
                $out[$key] = $data[$key];
            }
        }

        return $out;
    }
}
