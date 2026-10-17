<?php
/**
 * Quotation, invoice and credit-note layout.
 *
 * @var array $org
 * @var string $title
 * @var string $number
 * @var string|null $status
 * @var array $party  name, lines[]
 * @var array $meta   label => value
 * @var array $lines  description, quantity, unit_price, tax, total
 * @var array $totals label => amount (last one is the grand total)
 * @var string $currency
 */
use App\Core\Support\Money;

?><!doctype html>
<html><head><meta charset="utf-8"><?= view('pdf/_styles', ['org' => $org]) ?></head>
<body>
<?= view('pdf/_header', ['org' => $org, 'title' => $title, 'number' => $number, 'status' => $status ?? null]) ?>

<table class="section">
    <tr>
        <td style="width: 55%; vertical-align: top">
            <h2>Bill to</h2>
            <strong><?= esc($party['name']) ?></strong><br>
            <?php foreach ($party['lines'] ?? [] as $line): ?><span class="muted"><?= esc($line) ?></span><br><?php endforeach ?>
        </td>
        <td style="vertical-align: top">
            <table>
                <?php foreach ($meta as $label => $value): ?>
                    <tr><td class="muted"><?= esc($label) ?></td><td class="right"><strong><?= esc((string) $value) ?></strong></td></tr>
                <?php endforeach ?>
            </table>
        </td>
    </tr>
</table>

<table class="lines section">
    <thead><tr><th>Description</th><th class="right">Qty</th><th class="right">Unit price</th><th class="right">Tax</th><th class="right">Amount</th></tr></thead>
    <tbody>
    <?php foreach ($lines as $line): ?>
        <tr>
            <td><?= esc($line['description']) ?><?php if (! empty($line['detail'])): ?><br><span class="muted small"><?= esc($line['detail']) ?></span><?php endif ?></td>
            <td class="right"><?= esc(rtrim(rtrim(number_format((float) $line['quantity'], 2), '0'), '.')) ?></td>
            <td class="right"><?= esc(Money::format($line['unit_price'], $currency)) ?></td>
            <td class="right"><?= esc(Money::format($line['tax'] ?? 0, $currency)) ?></td>
            <td class="right"><?= esc(Money::format($line['total'], $currency)) ?></td>
        </tr>
    <?php endforeach ?>
    </tbody>
</table>

<table class="section">
    <tr>
        <td style="width: 55%"></td>
        <td>
            <table class="totals">
                <?php $keys = array_keys($totals); $last = end($keys); ?>
                <?php foreach ($totals as $label => $amount): ?>
                    <tr class="<?= $label === $last ? 'grand' : '' ?>"><td><?= esc($label) ?></td><td class="right"><?= esc(Money::format($amount, $currency)) ?></td></tr>
                <?php endforeach ?>
            </table>
        </td>
    </tr>
</table>

<?php if (! empty($notes)): ?><div class="section box"><h2>Notes</h2><?= nl2br(esc($notes)) ?></div><?php endif ?>
<?php if (! empty($terms)): ?><div class="section box"><h2>Terms</h2><?= nl2br(esc($terms)) ?></div><?php endif ?>
<?php if (! empty($footer)): ?><p class="section muted small"><?= nl2br(esc($footer)) ?></p><?php endif ?>
</body></html>
