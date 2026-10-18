<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Http\ApiController;
use App\Core\Support\Money;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Models\QuotationModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Headline receivables for the Finance overview cards. */
final class FinanceSummaryController extends ApiController
{
    public function index(): ResponseInterface
    {
        $sum = static fn (InvoiceModel|QuotationModel $m, string $column): float => Money::round(array_sum(array_column($m->select($column)->findAll(), $column)));
        $tenantId = $this->context()->requireTenantId();
        $today = date('Y-m-d');
        $monthStart = date('Y-m-01');
        $lastMonthStart = date('Y-m-01', strtotime('first day of last month'));
        $issued = static fn () => (new InvoiceModel())->whereNotIn('status', ['draft', 'cancelled']);

        $oldestOverdue = (new InvoiceModel())->select('due_date')->where('status', 'overdue')->where('due_date IS NOT NULL')->orderBy('due_date')->first();

        // Cash received this month, net of refunds (only when Payments is enabled).
        $collected = null;
        if (service('moduleService')->isEnabled('payments', $tenantId)) {
            $rows = db_connect()->table('payments')->select('amount, amount_refunded')
                ->where('tenant_id', $tenantId)->whereIn('status', ['completed', 'partially_refunded', 'refunded'])
                ->where('received_at >=', $monthStart . ' 00:00:00')->get()->getResultArray();
            $collected = Money::amount(array_sum(array_map(static fn ($r) => Money::cents($r['amount']) - Money::cents($r['amount_refunded']), $rows)));
        }

        return $this->ok([
            'currency' => $this->context()->tenant()['currency'] ?? 'LSL',
            'outstanding' => $sum((new InvoiceModel())->whereIn('status', InvoiceModel::RECEIVABLE_STATUSES), 'balance_due'),
            'outstanding_count' => (new InvoiceModel())->whereIn('status', InvoiceModel::RECEIVABLE_STATUSES)->countAllResults(),
            'overdue' => $sum((new InvoiceModel())->where('status', 'overdue'), 'balance_due'),
            'overdue_count' => (new InvoiceModel())->where('status', 'overdue')->countAllResults(),
            'oldest_overdue_days' => $oldestOverdue ? (int) ((strtotime($today) - strtotime($oldestOverdue['due_date'])) / 86400) : null,
            'issued_this_month' => $sum($issued()->where('issue_date >=', $monthStart), 'total'),
            'issued_this_month_count' => $issued()->where('issue_date >=', $monthStart)->countAllResults(),
            // Same number of days into last month, so early-month comparisons are fair.
            'issued_last_month_to_date' => $sum($issued()->where('issue_date >=', $lastMonthStart)->where('issue_date <=', date('Y-m-d', strtotime($lastMonthStart . ' +' . (date('j') - 1) . ' days'))), 'total'),
            'collected_this_month' => $collected,
            'open_quotations' => (new QuotationModel())->whereIn('status', QuotationModel::OPEN_STATUSES)->countAllResults(),
            'open_quotation_value' => $sum((new QuotationModel())->whereIn('status', QuotationModel::OPEN_STATUSES), 'total'),
            'quotations_expiring_soon' => (new QuotationModel())->whereIn('status', QuotationModel::OPEN_STATUSES)
                ->where('valid_until >=', $today)->where('valid_until <=', date('Y-m-d', strtotime('+7 days')))->countAllResults(),
            'draft_invoices' => (new InvoiceModel())->where('status', 'draft')->countAllResults(),
        ]);
    }
}
