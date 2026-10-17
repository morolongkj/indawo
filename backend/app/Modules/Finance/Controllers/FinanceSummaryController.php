<?php

namespace App\Modules\Finance\Controllers;

use App\Core\Http\ApiController;
use App\Core\Support\Money;
use App\Modules\Finance\Models\InvoiceModel;
use App\Modules\Finance\Models\QuotationModel;
use CodeIgniter\HTTP\ResponseInterface;

/** Headline receivables for the Finance overview. */
final class FinanceSummaryController extends ApiController
{
    public function index(): ResponseInterface
    {
        $sum = static fn (InvoiceModel $m, string $column): float => Money::round(array_sum(array_column($m->select($column)->findAll(), $column)));

        return $this->ok([
            'outstanding' => $sum((new InvoiceModel())->whereIn('status', InvoiceModel::RECEIVABLE_STATUSES), 'balance_due'),
            'overdue' => $sum((new InvoiceModel())->where('status', 'overdue'), 'balance_due'),
            'overdue_count' => (new InvoiceModel())->where('status', 'overdue')->countAllResults(),
            'issued_this_month' => $sum((new InvoiceModel())->whereNotIn('status', ['draft', 'cancelled'])->where('issue_date >=', date('Y-m-01')), 'total'),
            'open_quotations' => (new QuotationModel())->whereIn('status', QuotationModel::OPEN_STATUSES)->countAllResults(),
            'open_quotation_value' => Money::round(array_sum(array_column((new QuotationModel())->select('total')->whereIn('status', QuotationModel::OPEN_STATUSES)->findAll(), 'total'))),
            'currency' => $this->context()->tenant()['currency'] ?? 'LSL',
        ]);
    }
}
