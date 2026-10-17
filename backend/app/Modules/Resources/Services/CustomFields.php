<?php

namespace App\Modules\Resources\Services;

use App\Core\Exceptions\ValidationException;

/**
 * Configurable custom fields on resource types: definitions are validated
 * when a type is saved; values are validated when a resource is saved.
 *
 *   {"key":"layout","label":"Layout","type":"select","required":false,"options":["Theatre","Classroom"]}
 */
final class CustomFields
{
    public const TYPES = ['text', 'textarea', 'number', 'boolean', 'select', 'date'];

    /** @return list<array> normalised definitions */
    public static function validateDefinitions(mixed $definitions): array
    {
        if ($definitions === null || $definitions === '') {
            return [];
        }
        if (! is_array($definitions) || count($definitions) > 30) {
            throw new ValidationException('Custom fields must be a list (max 30).', ['custom_fields' => 'Invalid custom fields.']);
        }

        $out  = [];
        $keys = [];
        foreach (array_values($definitions) as $i => $field) {
            $key   = is_array($field) ? strtolower(trim((string) ($field['key'] ?? ''))) : '';
            $label = is_array($field) ? trim((string) ($field['label'] ?? '')) : '';
            $type  = is_array($field) ? (string) ($field['type'] ?? 'text') : '';

            if (! preg_match('/^[a-z][a-z0-9_]{0,39}$/', $key) || $label === '' || ! in_array($type, self::TYPES, true)) {
                throw new ValidationException("Custom field #" . ($i + 1) . ' is invalid.', ['custom_fields' => 'Each field needs a key (snake_case), a label and a valid type.']);
            }
            if (isset($keys[$key])) {
                throw new ValidationException("Duplicate custom field key '{$key}'.", ['custom_fields' => "Duplicate key '{$key}'."]);
            }
            $keys[$key] = true;

            $options = [];
            if ($type === 'select') {
                $options = array_values(array_filter(array_map(static fn ($o) => trim((string) $o), (array) ($field['options'] ?? []))));
                if ($options === []) {
                    throw new ValidationException("Select field '{$key}' needs options.", ['custom_fields' => "Select field '{$key}' needs options."]);
                }
            }

            $out[] = [
                'key'      => $key,
                'label'    => mb_substr($label, 0, 80),
                'type'     => $type,
                'required' => (bool) ($field['required'] ?? false),
                'options'  => $options,
            ];
        }

        return $out;
    }

    /**
     * Validate and coerce attribute values against definitions. Unknown keys
     * are dropped.
     */
    public static function validateValues(array $definitions, mixed $values): array
    {
        $values = is_array($values) ? $values : [];
        $errors = [];
        $out    = [];

        foreach ($definitions as $field) {
            $key   = $field['key'];
            $value = $values[$key] ?? null;
            $empty = $value === null || $value === '' || $value === [];

            if ($empty) {
                if ($field['required'] && $field['type'] !== 'boolean') {
                    $errors["attributes.{$key}"] = "{$field['label']} is required.";
                }

                continue;
            }

            switch ($field['type']) {
                case 'number':
                    if (! is_numeric($value)) {
                        $errors["attributes.{$key}"] = "{$field['label']} must be a number.";

                        continue 2;
                    }
                    $value = $value + 0;
                    break;
                case 'boolean':
                    $value = filter_var($value, FILTER_VALIDATE_BOOLEAN);
                    break;
                case 'select':
                    if (! in_array((string) $value, $field['options'], true)) {
                        $errors["attributes.{$key}"] = "{$field['label']} must be one of: " . implode(', ', $field['options']) . '.';

                        continue 2;
                    }
                    break;
                case 'date':
                    if (! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
                        $errors["attributes.{$key}"] = "{$field['label']} must be a date.";

                        continue 2;
                    }
                    break;
                default:
                    $value = mb_substr(trim((string) $value), 0, $field['type'] === 'textarea' ? 5000 : 255);
            }
            $out[$key] = $value;
        }

        if ($errors !== []) {
            throw new ValidationException('Some resource details are invalid.', $errors);
        }

        return $out;
    }
}
