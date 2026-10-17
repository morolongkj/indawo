<?php

namespace App\Platform\Services;

use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\Money;
use App\Core\Support\Transaction;
use App\Models\SubscriptionPaymentModel;
use App\Models\SubscriptionPlanModel;
use App\Models\TenantModel;
use App\Models\TenantSubscriptionModel;

/**
 * Manual SaaS billing (EFT/cash/card at the office) until a recurring
 * gateway is connected. Recording a payment renews the current period and
 * reactivates past-due or suspended organisations. Data is never deleted.
 */
final class SubscriptionBillingService
{
    public function record(string $tenantId, array $data, ?string $adminId): array
    {
        $tenant = (new TenantModel())->find($tenantId) ?? throw new NotFoundException('Organisation not found.');
        if ($tenant['status'] === 'cancelled') {
            throw new ConflictException('Reactivate a cancelled organisation by changing its plan first.', [], 'TENANT_CANCELLED');
        }
        $subscriptions = (new TenantSubscriptionModel())->forTenant($tenantId);
        $current = $subscriptions->current() ?? throw new ConflictException('This organisation has no subscription.', [], 'NO_SUBSCRIPTION');
        $plan = (new SubscriptionPlanModel())->find($current['plan_id']);
        $cycle = in_array($data['billing_cycle'] ?? null, ['monthly', 'yearly'], true) ? $data['billing_cycle'] : $current['billing_cycle'];
        $expected = (float) ($cycle === 'yearly' ? $plan['price_yearly'] : $plan['price_monthly']);
        $amount = isset($data['amount']) ? Money::round($data['amount']) : $expected;
        if ($amount <= 0) {
            throw new ValidationException('Enter the amount received.', ['amount' => 'Amount is required.']);
        }
        $reference = isset($data['reference']) && trim((string) $data['reference']) !== '' ? mb_substr(trim((string) $data['reference']), 0, 100) : null;
        if ($reference !== null && (new SubscriptionPaymentModel())->forTenant($tenantId)->where('reference', $reference)->first() !== null) {
            throw new ConflictException('A payment with this reference is already recorded.', [], 'DUPLICATE_REFERENCE');
        }

        return Transaction::run(function () use ($tenant, $subscriptions, $current, $plan, $cycle, $amount, $reference, $data, $adminId): array {
            $periodStart = max(date('Y-m-d H:i:s'), (string) ($current['current_period_end'] ?? date('Y-m-d H:i:s')));
            $periodEnd = date('Y-m-d H:i:s', strtotime($periodStart . ($cycle === 'yearly' ? ' +1 year' : ' +1 month')));
            $paymentId = (new SubscriptionPaymentModel())->forTenant($tenant['id'])->create([
                'subscription_id' => $current['id'], 'plan_id' => $plan['id'], 'amount' => $amount, 'currency' => $plan['currency'],
                'billing_cycle' => $cycle, 'period_start' => $periodStart, 'period_end' => $periodEnd,
                'method' => in_array($data['method'] ?? 'bank_transfer', ['bank_transfer', 'cash', 'card', 'mobile_money', 'other'], true) ? ($data['method'] ?? 'bank_transfer') : 'other',
                'reference' => $reference, 'received_at' => date('Y-m-d H:i:s'), 'recorded_by' => $adminId,
                'notes' => isset($data['notes']) ? mb_substr((string) $data['notes'], 0, 500) : null,
            ]);
            $subscriptions->update($current['id'], ['status' => 'active', 'billing_cycle' => $cycle, 'current_period_end' => $periodEnd, 'trial_ends_at' => $current['trial_ends_at']]);
            if (in_array($tenant['status'], ['trial', 'past_due', 'suspended'], true)) {
                (new TenantModel())->update($tenant['id'], ['status' => 'active', 'suspended_at' => null]);
            }
            service('subscriptionService')->forget($tenant['id']);
            service('audit')->log('subscription.payment_recorded', 'subscription_payment', $paymentId, ['status' => $tenant['status'], 'period_end' => $current['current_period_end']], ['status' => 'active', 'period_end' => $periodEnd, 'amount' => $amount], tenantId: $tenant['id']);

            return ['payment_id' => $paymentId, 'period_end' => $periodEnd, 'tenant_status' => 'active'];
        });
    }

    public function history(string $tenantId): array
    {
        return (new SubscriptionPaymentModel())->forTenant($tenantId)->orderBy('received_at', 'desc')->findAll();
    }

    /** Estimated monthly recurring revenue by currency from active, paying subscriptions. */
    public static function mrr(): array
    {
        $rows = db_connect()->table('tenant_subscriptions ts')->select('sp.currency, ts.billing_cycle, sp.price_monthly, sp.price_yearly')
            ->join('subscription_plans sp', 'sp.id = ts.plan_id')->join('tenants t', 't.id = ts.tenant_id')
            ->where('ts.status', 'active')->whereIn('t.status', ['active', 'past_due'])->where('t.deleted_at', null)->get()->getResultArray();
        $mrr = [];
        foreach ($rows as $row) {
            $monthly = $row['billing_cycle'] === 'yearly' ? Money::cents($row['price_yearly']) / 12 : Money::cents($row['price_monthly']);
            $mrr[$row['currency']] = ($mrr[$row['currency']] ?? 0) + $monthly;
        }

        return array_map(static fn ($c, $v) => ['currency' => $c, 'amount' => Money::amount((int) round($v))], array_keys($mrr), $mrr);
    }
}
