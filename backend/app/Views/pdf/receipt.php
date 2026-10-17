<?php
/**
 * @var array $org
 * @var array $receipt  receipt_number, issued_at, amount, currency, balance_after, snapshot
 */
use App\Core\Support\Money;

$s = $receipt['snapshot'];
$currency = $receipt['currency'];
?><!doctype html>
<html><head><meta charset="utf-8"><?= view('pdf/_styles', ['org' => $org]) ?></head>
<body>
<?= view('pdf/_header', ['org' => $org, 'title' => 'Receipt', 'number' => $receipt['receipt_number'], 'status' => 'paid']) ?>

<table class="section">
    <tr>
        <td style="width: 55%; vertical-align: top">
            <h2>Received from</h2>
            <strong><?= esc($s['customer_name'] ?? '') ?></strong><br>
            <?php if (! empty($s['customer_email'])): ?><span class="muted"><?= esc($s['customer_email']) ?></span><?php endif ?>
        </td>
        <td style="vertical-align: top">
            <table>
                <tr><td class="muted">Date</td><td class="right"><strong><?= esc(substr((string) $receipt['issued_at'], 0, 10)) ?></strong></td></tr>
                <tr><td class="muted">Payment reference</td><td class="right"><strong><?= esc($s['payment_number'] ?? '') ?></strong></td></tr>
                <?php if (! empty($s['external_reference'])): ?><tr><td class="muted">Your reference</td><td class="right"><?= esc($s['external_reference']) ?></td></tr><?php endif ?>
                <?php if (! empty($s['invoice_number'])): ?><tr><td class="muted">Invoice</td><td class="right"><strong><?= esc($s['invoice_number']) ?></strong></td></tr><?php endif ?>
                <tr><td class="muted">Method</td><td class="right"><?= esc($s['method_label'] ?? '') ?></td></tr>
            </table>
        </td>
    </tr>
</table>

<div class="section box" style="text-align: center">
    <div class="muted">Amount received</div>
    <div style="font-size: 24px; font-weight: bold; margin-top: 4px"><?= esc(Money::format($receipt['amount'], $currency)) ?></div>
    <?php if ($receipt['balance_after'] !== null): ?>
        <div class="muted" style="margin-top: 6px">Remaining balance on invoice: <strong><?= esc(Money::format($receipt['balance_after'], $currency)) ?></strong></div>
    <?php endif ?>
</div>

<p class="section muted small">Thank you for your payment. This receipt was generated electronically by <?= esc($org['name']) ?>.</p>
</body></html>
