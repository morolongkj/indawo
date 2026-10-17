<?php

namespace App\Models;

use App\Core\Models\BaseModel;

class PlatformSettingModel extends BaseModel
{
    protected $table          = 'platform_settings';
    protected $primaryKey     = 'setting_key';
    protected array $immutableFields = ['setting_key'];
    protected $allowedFields  = ['value'];

    /** Typed defaults; stored values override them. */
    public const DEFAULTS = [
        'platform_name'      => 'Indawo',
        'support_email'      => 'support@indawo.com',
        'signup_enabled'     => true,
        'default_plan_code'  => 'starter',
        'default_trial_days' => 14,
        'past_due_grace_days'=> 7,
        // Commission % by booking source; 0 disables. Marketplace also takes an optional fixed fee per booking.
        'commission_rates'   => ['internal' => 0, 'walk_in' => 0, 'phone' => 0, 'public_booking_page' => 0, 'marketplace' => 5, 'api' => 0],
        'commission_platform_fee' => 0,
        // Whether a suspended organisation's public page stays visible (bookings are always blocked).
        'suspended_public_profile' => false,
    ];

    public function all(): array
    {
        $values = self::DEFAULTS;
        foreach ($this->findAll() as $row) {
            $values[$row['setting_key']] = json_decode((string) $row['value'], true);
        }

        return $values;
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function put(string $key, mixed $value): void
    {
        $encoded = json_encode($value);
        if ($this->find($key) !== null) {
            $this->update($key, ['value' => $encoded]);
        } else {
            $this->insert(['setting_key' => $key, 'value' => $encoded]);
        }
    }
}
