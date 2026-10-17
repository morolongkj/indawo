<?php

namespace App\Platform\Controllers;

use App\Models\PlatformSettingModel;
use CodeIgniter\HTTP\ResponseInterface;

final class SettingsController extends PlatformController
{
    public function index(): ResponseInterface
    {
        return $this->ok((new PlatformSettingModel())->all());
    }

    public function update(): ResponseInterface
    {
        $data = $this->validated([
            'platform_name'       => 'permit_empty|string|max_length[100]',
            'support_email'       => 'permit_empty|valid_email',
            'signup_enabled'      => 'permit_empty|bool_like',
            'default_plan_code'   => 'permit_empty|alpha_dash|max_length[50]',
            'default_trial_days'  => 'permit_empty|is_natural|less_than_equal_to[365]',
            'past_due_grace_days' => 'permit_empty|is_natural|less_than_equal_to[90]',
            'commission_rates' => 'permit_empty|is_array_value',
            'commission_platform_fee' => 'permit_empty|decimal|greater_than_equal_to[0]',
            'suspended_public_profile' => 'permit_empty|bool_like',
        ]);
        if (isset($data['commission_rates'])) {
            $rates = [];
            foreach (\App\Modules\Marketplace\Services\CommissionService::SOURCES as $source) {
                $value = $data['commission_rates'][$source] ?? ($model ?? new PlatformSettingModel())->get('commission_rates')[$source] ?? 0;
                if (! is_numeric($value) || $value < 0 || $value > 50) {
                    throw new \App\Core\Exceptions\ValidationException('Commission rates must be between 0 and 50%.', ['commission_rates' => 'Invalid rate.']);
                }
                $rates[$source] = round((float) $value, 2);
            }
            $data['commission_rates'] = $rates;
        }

        $model = new PlatformSettingModel();
        $old   = $model->all();
        foreach ($data as $key => $value) {
            $typed = match (gettype(PlatformSettingModel::DEFAULTS[$key])) {
                'boolean' => filter_var($value, FILTER_VALIDATE_BOOLEAN),
                'integer' => $key === 'commission_platform_fee' ? round((float) $value, 2) : (int) $value,
                'array'   => $value,
                default   => (string) $value,
            };
            $model->put($key, $typed);
        }
        service('audit')->log('platform.settings_changed', 'platform_settings', null, array_intersect_key($old, $data), $data, tenantId: null);

        return $this->ok($model->all(), 'Settings saved.');
    }
}
