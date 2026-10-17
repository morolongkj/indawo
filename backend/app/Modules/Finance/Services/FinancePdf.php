<?php

namespace App\Modules\Finance\Services;

use App\Core\Pdf\PdfRenderer;

/** Maps finance documents onto the shared branded commercial PDF layout. */
final class FinancePdf
{
    public static function quotation(array $q): string
    {
        $settings = FinanceSettings::current();

        return self::render('Quotation', $q['quotation_number'], $q['status'], $q, [
            'Date' => $q['issue_date'],
            'Valid until' => $q['valid_until'] ?? '—',
            'Version' => 'v' . $q['current_version'],
        ], [
            'Subtotal' => $q['subtotal'],
            $settings->get('tax_label') => $q['tax_total'],
            'Total' => $q['total'],
        ], $q['terms'] ?? null);
    }

    public static function invoice(array $i): string
    {
        $settings = FinanceSettings::current();
        $totals = ['Subtotal' => $i['subtotal'], $settings->get('tax_label') => $i['tax_total'], 'Total' => $i['total']];
        if ((float) $i['amount_credited'] > 0) {
            $totals = ['Subtotal' => $i['subtotal'], $settings->get('tax_label') => $i['tax_total'], 'Invoice total' => $i['total'], 'Credited' => -$i['amount_credited']];
        }
        if ((float) $i['amount_paid'] > 0) {
            $totals['Paid'] = -((float) $i['amount_paid'] - (float) $i['amount_refunded']);
        }
        $totals['Balance due'] = $i['balance_due'];
        $meta = ['Issue date' => $i['issue_date'] ?? '—', 'Due date' => $i['due_date'] ?? '—'];
        if ((float) $i['deposit_amount'] > 0) {
            $meta['Deposit required'] = \App\Core\Support\Money::format($i['deposit_amount'], $i['currency']);
        }

        return self::render('Invoice', $i['invoice_number'] ?? 'DRAFT', $i['status'], $i, $meta, $totals, $i['terms'] ?? null, $settings->get('invoice_footer'));
    }

    public static function creditNote(array $note, array $invoice): string
    {
        $line = ['description' => 'Credit against invoice ' . $invoice['invoice_number'], 'detail' => $note['reason'], 'quantity' => 1, 'unit_price' => $note['amount'], 'tax' => 0, 'total' => $note['amount']];

        return self::render('Credit note', $note['credit_note_number'], $note['status'], [...$invoice, 'items' => [$line], 'notes' => null], [
            'Date' => substr((string) $note['issued_at'], 0, 10),
            'Invoice' => $invoice['invoice_number'],
        ], ['Credit total' => $note['amount']], null);
    }

    private static function render(string $title, string $number, ?string $status, array $doc, array $meta, array $totals, ?string $terms, ?string $footer = null): string
    {
        $customer = $doc['customer'] ?? [];
        $address = is_array($customer['billing_address'] ?? null) ? $customer['billing_address'] : (is_array($customer['address'] ?? null) ? $customer['address'] : []);

        return (new PdfRenderer())->render('commercial', [
            'org' => PdfRenderer::organisation(service('tenantContext')->tenant() ?? []),
            'title' => $title,
            'number' => $number,
            'status' => $status,
            'party' => [
                'name' => $customer['display_name'] ?? ($customer['name'] ?? ''),
                'lines' => array_values(array_filter([
                    $customer['email'] ?? null, $customer['phone'] ?? null,
                    implode(', ', array_filter(array_map(static fn ($v) => is_string($v) ? $v : null, $address))) ?: null,
                    ! empty($customer['tax_number']) ? 'Tax no. ' . $customer['tax_number'] : null,
                ])),
            ],
            'meta' => $meta,
            'lines' => $doc['items'] ?? [],
            'totals' => $totals,
            'currency' => $doc['currency'],
            'notes' => $doc['notes'] ?? null,
            'terms' => $terms,
            'footer' => $footer,
        ]);
    }
}
