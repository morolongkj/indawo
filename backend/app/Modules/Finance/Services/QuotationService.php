<?php

namespace App\Modules\Finance\Services;

use App\Core\Audit\AuditService;
use App\Core\Exceptions\ConflictException;
use App\Core\Exceptions\ForbiddenException;
use App\Core\Exceptions\NotFoundException;
use App\Core\Exceptions\ValidationException;
use App\Core\Support\DocumentNumberService;
use App\Core\Support\Paginator;
use App\Core\Support\Transaction;
use App\Core\Support\Uuid;
use App\Core\Tenancy\TenantContext;
use App\Modules\Branches\Models\BranchModel;
use App\Modules\Customers\Models\CustomerModel;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Finance\Models\QuotationItemModel;
use App\Modules\Finance\Models\QuotationModel;
use App\Modules\Finance\Models\QuotationVersionModel;
use CodeIgniter\Events\Events;

/**
 * Quotation lifecycle:
 *
 *   draft → sent → viewed → accepted → converted
 *                ↘ rejected / expired → (revise) → draft (version + 1)
 *   any open state → cancelled
 *
 * Every send stores an immutable version snapshot, so revising a sent
 * quotation never overwrites what the customer saw. Accepted, converted and
 * cancelled quotations are read-only.
 */
final class QuotationService
{
    private const EDITABLE = ['draft'];
    private const REVISABLE = ['sent', 'viewed', 'rejected', 'expired'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditService $audit,
        private readonly DocumentNumberService $numbers,
        private readonly BookingLineService $bookingLines,
    ) {
    }

    public function paginate(array $params, array $filters = []): array
    {
        $model = new QuotationModel();
        foreach (['branch_id', 'customer_id', 'booking_id', 'event_id', 'status'] as $field) {
            if (! empty($filters[$field])) {
                // "open" = waiting for the customer's answer (sent or viewed).
                $field === 'status' && $filters[$field] === 'open'
                    ? $model->whereIn('status', QuotationModel::OPEN_STATUSES)
                    : $model->where($field, $filters[$field]);
            }
        }
        $page = Paginator::paginate($model, $params, ['quotation_number', 'title'], ['quotation_number', 'title', 'status', 'total', 'valid_until', 'created_at']);
        $page['items'] = $this->presentMany($page['items'], false);

        return $page;
    }

    public function find(string $id): array
    {
        return $this->presentMany([$this->load($id)], true)[0];
    }

    public function create(array $data): array
    {
        $settings = FinanceSettings::current();
        $booking = null;
        if (! empty($data['booking_id'])) {
            $booking = $this->bookingLines->booking((string) $data['booking_id']);
        }
        $customer = $this->customer($data['customer_id'] ?? $booking['customer_id'] ?? null);
        if ($booking !== null && $booking['customer_id'] !== $customer['id']) {
            throw new ValidationException('The booking belongs to a different customer.', ['customer_id' => 'Customer mismatch.']);
        }
        $branchId = $this->branch($data['branch_id'] ?? $booking['branch_id'] ?? null);

        $rawLines = $data['items'] ?? [];
        if ($booking !== null && filter_var($data['include_booking_lines'] ?? ($rawLines === []), FILTER_VALIDATE_BOOLEAN)) {
            $rawLines = [...$this->bookingLines->lines($booking), ...(is_array($rawLines) ? $rawLines : [])];
        }
        $lines = (new LineCalculator($settings))->lines($this->resolvePackages($rawLines));
        $id = Uuid::v7();
        $row = [
            'id' => $id,
            'branch_id' => $branchId,
            'customer_id' => $customer['id'],
            'booking_id' => $booking['id'] ?? null,
            'event_id' => $data['event_id'] ?? null,
            'title' => trim((string) ($data['title'] ?? $booking['title'] ?? 'Quotation for ' . $customer['name'])),
            'status' => 'draft',
            'current_version' => 1,
            'currency' => $booking['currency'] ?? ($this->context->tenant()['currency'] ?? 'LSL'),
            'issue_date' => date('Y-m-d'),
            'valid_until' => $this->validUntil($data['valid_until'] ?? null, $settings),
            'notes' => $data['notes'] ?? null,
            'terms' => $data['terms'] ?? $settings->get('quotation_terms'),
            'created_by' => $this->context->userId(),
            ...LineCalculator::totals($lines),
        ];

        Transaction::run(function () use ($row, $lines): void {
            $row['quotation_number'] = $this->numbers->next('QT');
            (new QuotationModel())->insert($row);
            $this->replaceItems($row['id'], $lines);
        });
        $this->audit->log('quotation.created', 'quotation', $id, null, $this->auditValues($this->load($id)));

        return $this->find($id);
    }

    public function update(string $id, array $data): array
    {
        $quotation = $this->load($id);
        if (! in_array($quotation['status'], self::EDITABLE, true)) {
            throw new ConflictException('Only draft quotations can be edited. Revise a sent quotation to create a new version.', [], 'QUOTATION_NOT_EDITABLE');
        }
        $settings = FinanceSettings::current();
        $update = array_intersect_key($data, array_flip(['title', 'notes', 'terms']));
        if (array_key_exists('valid_until', $data)) {
            $update['valid_until'] = $this->validUntil($data['valid_until'], $settings);
        }
        $lines = null;
        if (array_key_exists('items', $data)) {
            $lines = (new LineCalculator($settings))->lines($this->resolvePackages($data['items']));
            $update = [...$update, ...LineCalculator::totals($lines)];
        }

        Transaction::run(function () use ($id, $update, $lines): void {
            if ($update !== []) {
                (new QuotationModel())->update($id, $update);
            }
            if ($lines !== null) {
                $this->replaceItems($id, $lines);
            }
        });
        $this->audit->log('quotation.updated', 'quotation', $id, $this->auditValues($quotation), $this->auditValues($this->load($id)));

        return $this->find($id);
    }

    public function send(string $id): array
    {
        $quotation = $this->load($id);
        if ($quotation['status'] !== 'draft') {
            throw new ConflictException('Only draft quotations can be sent.', [], 'INVALID_QUOTATION_TRANSITION');
        }
        if ($quotation['valid_until'] !== null && $quotation['valid_until'] < date('Y-m-d')) {
            throw new ValidationException('The validity date has already passed.', ['valid_until' => 'Choose a future date.']);
        }

        Transaction::run(function () use ($quotation): void {
            $items = (new QuotationItemModel())->where('quotation_id', $quotation['id'])->orderBy('sort_order')->findAll();
            (new QuotationVersionModel())->insert([
                'quotation_id' => $quotation['id'],
                'version' => (int) $quotation['current_version'],
                'subtotal' => $quotation['subtotal'],
                'discount_total' => $quotation['discount_total'],
                'tax_total' => $quotation['tax_total'],
                'total' => $quotation['total'],
                'valid_until' => $quotation['valid_until'],
                'items' => array_map(static fn ($i) => array_diff_key($i, array_flip(['tenant_id', 'quotation_id', 'created_at', 'updated_at'])), $items),
                'notes' => $quotation['notes'],
                'terms' => $quotation['terms'],
                'created_by' => $this->context->userId(),
                'created_at' => date('Y-m-d H:i:s'),
            ]);
            (new QuotationModel())->update($quotation['id'], ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'), 'issue_date' => date('Y-m-d')]);
            if ($quotation['booking_id'] !== null && service('moduleService')->isEnabled('bookings')) {
                $booking = $this->bookingLines->booking($quotation['booking_id']);
                if (in_array($booking['status'], ['draft', 'pending'], true)) {
                    FinanceIntegration::bookings()->commercialTransition($booking['id'], 'quotation_sent', 'Quotation ' . $quotation['quotation_number'] . ' sent');
                }
            }
        });
        $this->audit->log('quotation.sent', 'quotation', $id, ['status' => 'draft'], ['status' => 'sent', 'version' => (int) $quotation['current_version'], 'total' => $quotation['total']]);
        Events::trigger('quotation.sent', ['quotation_id' => $id]);

        return $this->find($id);
    }

    /** Recorded the first time the customer opens a sent quotation. */
    public function markViewed(string $id): void
    {
        $quotation = $this->load($id);
        if ($quotation['status'] === 'sent') {
            (new QuotationModel())->update($id, ['status' => 'viewed', 'viewed_at' => date('Y-m-d H:i:s')]);
            $this->audit->log('quotation.viewed', 'quotation', $id, ['status' => 'sent'], ['status' => 'viewed']);
        }
    }

    /** Re-opens a sent/rejected/expired quotation as a new draft version. */
    public function revise(string $id, ?string $note = null): array
    {
        $quotation = $this->load($id);
        if (! in_array($quotation['status'], self::REVISABLE, true)) {
            throw new ConflictException('This quotation cannot be revised.', [], 'INVALID_QUOTATION_TRANSITION');
        }
        $next = (int) $quotation['current_version'] + 1;
        $settings = FinanceSettings::current();
        Transaction::run(function () use ($id, $next, $note, $settings, $quotation): void {
            (new QuotationModel())->update($id, [
                'status' => 'draft', 'current_version' => $next, 'viewed_at' => null, 'rejected_at' => null, 'rejection_reason' => null,
                'valid_until' => $quotation['valid_until'] !== null && $quotation['valid_until'] >= date('Y-m-d') ? $quotation['valid_until'] : $this->validUntil(null, $settings),
            ]);
            (new QuotationVersionModel())->where('quotation_id', $id)->where('version', $next - 1)->set(['change_note' => $note])->update();
        });
        $this->audit->log('quotation.revised', 'quotation', $id, ['status' => $quotation['status'], 'version' => $next - 1], ['status' => 'draft', 'version' => $next, 'note' => $note]);

        return $this->find($id);
    }

    /**
     * Customer (portal) or staff acceptance. Optionally converts straight to
     * an invoice and advances the linked booking to its payment stage.
     */
    public function accept(string $id, string $acceptedBy): array
    {
        $quotation = $this->load($id);
        if (! in_array($quotation['status'], QuotationModel::OPEN_STATUSES, true)) {
            throw new ConflictException('This quotation can no longer be accepted.', [], 'INVALID_QUOTATION_TRANSITION');
        }
        if ($quotation['valid_until'] !== null && $quotation['valid_until'] < date('Y-m-d')) {
            (new QuotationModel())->update($id, ['status' => 'expired']);
            throw new ConflictException('This quotation has expired.', [], 'QUOTATION_EXPIRED');
        }

        $settings = FinanceSettings::current();
        Transaction::run(function () use ($quotation, $acceptedBy, $settings): void {
            (new QuotationModel())->update($quotation['id'], ['status' => 'accepted', 'accepted_at' => date('Y-m-d H:i:s'), 'accepted_by' => mb_substr($acceptedBy, 0, 191)]);
            $this->audit->log('quotation.accepted', 'quotation', $quotation['id'], ['status' => $quotation['status']], ['status' => 'accepted', 'accepted_by' => $acceptedBy, 'total' => $quotation['total']]);
            if ($settings->get('auto_invoice_on_quotation_acceptance')) {
                $this->convertToInvoice($quotation['id']);
            }
            if ($quotation['booking_id'] !== null && service('moduleService')->isEnabled('bookings')) {
                FinanceIntegration::afterQuotationAccepted($quotation['booking_id']);
            }
        });
        Events::trigger('quotation.accepted', ['quotation_id' => $id]);

        return $this->find($id);
    }

    public function reject(string $id, ?string $reason): array
    {
        $quotation = $this->load($id);
        if (! in_array($quotation['status'], QuotationModel::OPEN_STATUSES, true)) {
            throw new ConflictException('This quotation can no longer be rejected.', [], 'INVALID_QUOTATION_TRANSITION');
        }
        (new QuotationModel())->update($id, ['status' => 'rejected', 'rejected_at' => date('Y-m-d H:i:s'), 'rejection_reason' => $reason !== null ? mb_substr(trim($reason), 0, 500) : null]);
        $this->audit->log('quotation.rejected', 'quotation', $id, ['status' => $quotation['status']], ['status' => 'rejected', 'reason' => $reason]);
        Events::trigger('quotation.rejected', ['quotation_id' => $id]);

        return $this->find($id);
    }

    public function cancel(string $id): array
    {
        $quotation = $this->load($id);
        if (in_array($quotation['status'], ['accepted', 'converted', 'cancelled'], true)) {
            throw new ConflictException('This quotation can no longer be cancelled.', [], 'INVALID_QUOTATION_TRANSITION');
        }
        (new QuotationModel())->update($id, ['status' => 'cancelled', 'cancelled_at' => date('Y-m-d H:i:s')]);
        $this->audit->log('quotation.cancelled', 'quotation', $id, ['status' => $quotation['status']], ['status' => 'cancelled']);

        return $this->find($id);
    }

    /** Idempotent: an already-converted quotation returns its invoice. */
    public function convertToInvoice(string $id): array
    {
        return Transaction::run(function () use ($id): array {
            $quotation = $this->load($id, true);
            $invoices = FinanceIntegration::invoices();
            if ($quotation['invoice_id'] !== null) {
                return $invoices->find($quotation['invoice_id']);
            }
            if ($quotation['status'] !== 'accepted') {
                throw new ConflictException('Only accepted quotations can be converted to an invoice.', [], 'INVALID_QUOTATION_TRANSITION');
            }
            $items = (new QuotationItemModel())->where('quotation_id', $id)->orderBy('sort_order')->findAll();
            $invoice = $invoices->createFromSnapshot([
                'branch_id' => $quotation['branch_id'],
                'customer_id' => $quotation['customer_id'],
                'booking_id' => $quotation['booking_id'],
                'quotation_id' => $quotation['id'],
                'source_type' => 'quotation',
                'source_id' => $quotation['id'],
                'generation_key' => 'quotation:' . $quotation['id'],
                'currency' => $quotation['currency'],
                'notes' => $quotation['notes'],
            ], $items);
            (new QuotationModel())->update($id, ['status' => 'converted', 'converted_at' => date('Y-m-d H:i:s'), 'invoice_id' => $invoice['id']]);
            $this->audit->log('quotation.converted', 'quotation', $id, ['status' => 'accepted'], ['status' => 'converted', 'invoice_id' => $invoice['id']]);

            return $invoice;
        });
    }

    /**
     * Creates a booking from the quotation's resource lines (lines carrying
     * resource_id/start/end metadata) and links it, so an accepted
     * quotation never needs to be re-typed as a reservation.
     */
    public function convertToBooking(string $id): array
    {
        $quotation = $this->load($id);
        if ($quotation['booking_id'] !== null) {
            return FinanceIntegration::bookings()->find($quotation['booking_id']);
        }
        if (! in_array($quotation['status'], ['accepted', 'converted'], true)) {
            throw new ConflictException('Only accepted quotations can be converted to a booking.', [], 'INVALID_QUOTATION_TRANSITION');
        }
        service('moduleService')->requireEnabled($this->context->tenantId(), 'bookings');
        $items = [];
        foreach ((new QuotationItemModel())->where('quotation_id', $id)->orderBy('sort_order')->findAll() as $line) {
            $meta = $line['metadata'] ?? [];
            if (! empty($meta['resource_id']) && ! empty($meta['start']) && ! empty($meta['end'])) {
                $items[] = ['resource_id' => $meta['resource_id'], 'start' => $meta['start'], 'end' => $meta['end'], 'quantity' => (int) ($meta['quantity'] ?? 1), 'description' => $line['description']];
            }
        }
        if ($items === []) {
            throw new ValidationException('This quotation has no resource lines with dates to reserve.', ['items' => 'No reservable lines.']);
        }

        return Transaction::run(function () use ($quotation, $items): array {
            $bookings = FinanceIntegration::bookings();
            $booking = $bookings->create([
                'branch_id' => $quotation['branch_id'], 'customer_id' => $quotation['customer_id'], 'title' => $quotation['title'],
                'source' => 'internal', 'notes' => $quotation['notes'], 'items' => $items,
            ]);
            $booking = $bookings->submit($booking['id']);
            (new QuotationModel())->update($quotation['id'], ['booking_id' => $booking['id']]);
            if ($quotation['invoice_id'] !== null) {
                (new \App\Modules\Finance\Models\InvoiceModel())->update($quotation['invoice_id'], ['booking_id' => $booking['id']]);
            }
            $this->audit->log('quotation.booking_created', 'quotation', $quotation['id'], null, ['booking_id' => $booking['id']]);

            return $booking;
        });
    }

    /** Scheduled: sent/viewed quotations past their validity date expire. */
    public function expireDue(): int
    {
        $due = (new QuotationModel())->whereIn('status', QuotationModel::OPEN_STATUSES)->where('valid_until <', date('Y-m-d'))->findAll();
        foreach ($due as $quotation) {
            (new QuotationModel())->update($quotation['id'], ['status' => 'expired']);
            $this->audit->log('quotation.expired', 'quotation', $quotation['id'], ['status' => $quotation['status']], ['status' => 'expired']);
        }

        return count($due);
    }

    public function versions(string $id): array
    {
        $this->load($id);

        return (new QuotationVersionModel())->where('quotation_id', $id)->orderBy('version', 'desc')->findAll();
    }

    public function pdf(string $id): array
    {
        $quotation = $this->find($id);
        $bytes = FinancePdf::quotation($quotation);

        return [$bytes, $quotation['quotation_number'] . '.pdf'];
    }

    public function load(string $id, bool $lock = false): array
    {
        if ($lock && db_connect()->DBDriver === 'MySQLi') {
            db_connect()->query('SELECT id FROM quotations WHERE id = ? AND tenant_id = ? FOR UPDATE', [$id, $this->context->requireTenantId()]);
        }

        return (new QuotationModel())->find($id) ?? throw new NotFoundException('Quotation not found.');
    }

    /** Package lines are priced from the package, never from the client. */
    private function resolvePackages(mixed $lines): mixed
    {
        if (! is_array($lines) || ! service('moduleService')->isEnabled('bookings')) {
            return $lines;
        }

        return \App\Modules\Bookings\Services\PackageService::make()->resolveLines($lines);
    }

    private function replaceItems(string $quotationId, array $lines): void
    {
        (new QuotationItemModel())->where('quotation_id', $quotationId)->delete();
        foreach ($lines as $line) {
            (new QuotationItemModel())->insert(['quotation_id' => $quotationId, ...$line]);
        }
    }

    private function customer(?string $id): array
    {
        if ($id === null || $id === '') {
            throw new ValidationException('Select a customer.', ['customer_id' => 'Customer is required.']);
        }

        return (new CustomerModel())->find($id) ?? throw new ValidationException('Unknown customer.', ['customer_id' => 'Unknown customer.']);
    }

    private function branch(?string $id): string
    {
        if ($id === null || $id === '') {
            $branch = (new BranchModel())->where('is_main', 1)->first() ?? (new BranchModel())->first();

            return $branch['id'] ?? throw new ValidationException('Select a branch.', ['branch_id' => 'Branch is required.']);
        }
        if (! $this->context->canAccessBranch($id) || (new BranchModel())->find($id) === null) {
            throw new ForbiddenException('Unknown or inaccessible branch.');
        }

        return $id;
    }

    private function validUntil(mixed $value, FinanceSettings $settings): string
    {
        if ($value === null || $value === '') {
            return date('Y-m-d', strtotime('+' . (int) $settings->get('quotation_validity_days') . ' days'));
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $value);
        if ($date === false || $date->format('Y-m-d') < date('Y-m-d')) {
            throw new ValidationException('The validity date must be today or later.', ['valid_until' => 'Invalid validity date.']);
        }

        return $date->format('Y-m-d');
    }

    private function presentMany(array $rows, bool $detail): array
    {
        if ($rows === []) {
            return [];
        }
        $customers = array_column((new CustomerModel())->whereIn('id', array_unique(array_column($rows, 'customer_id')))->findAll(), null, 'id');
        $ids = array_column($rows, 'id');
        $items = $detail ? (new QuotationItemModel())->whereIn('quotation_id', $ids)->orderBy('sort_order')->findAll() : [];
        $versions = $detail ? (new QuotationVersionModel())->whereIn('quotation_id', $ids)->orderBy('version', 'desc')->findAll() : [];

        return array_map(static function (array $q) use ($customers, $items, $versions, $detail): array {
            unset($q['deleted_at'], $q['created_by']);
            $q['customer'] = isset($customers[$q['customer_id']]) ? CustomerService::present($customers[$q['customer_id']]) : null;
            $q['is_expired'] = in_array($q['status'], QuotationModel::OPEN_STATUSES, true) && $q['valid_until'] !== null && $q['valid_until'] < date('Y-m-d');
            if ($detail) {
                $q['items'] = array_values(array_filter($items, static fn ($i) => $i['quotation_id'] === $q['id']));
                $q['versions'] = array_values(array_map(
                    static fn ($v) => array_intersect_key($v, array_flip(['id', 'version', 'subtotal', 'tax_total', 'total', 'valid_until', 'change_note', 'created_at'])),
                    array_filter($versions, static fn ($v) => $v['quotation_id'] === $q['id']),
                ));
            }

            return $q;
        }, $rows);
    }

    private function auditValues(array $q): array
    {
        return array_intersect_key($q, array_flip(['quotation_number', 'status', 'current_version', 'customer_id', 'booking_id', 'total', 'valid_until']));
    }
}
