<table class="header">
    <tr>
        <td style="width: 55%">
            <?php if ($org['logo']): ?><img src="<?= $org['logo'] ?>" style="max-height: 54px; max-width: 200px; margin-bottom: 6px"><br><?php endif ?>
            <strong style="font-size: 13px"><?= esc($org['legal_name'] ?: $org['name']) ?></strong><br>
            <?php if ($org['address']): ?><span class="muted"><?= esc($org['address']) ?></span><br><?php endif ?>
            <?php if ($org['phone'] || $org['email']): ?><span class="muted"><?= esc(implode(' · ', array_filter([$org['phone'], $org['email']]))) ?></span><br><?php endif ?>
            <?php if ($org['tax_number']): ?><span class="muted">Tax no. <?= esc($org['tax_number']) ?></span><?php endif ?>
        </td>
        <td class="right">
            <h1><?= esc($title) ?></h1>
            <div style="font-size: 12px; margin-top: 4px"><strong><?= esc($number) ?></strong></div>
            <?php if (! empty($status)): ?><div style="margin-top: 4px"><span class="badge"><?= esc(str_replace('_', ' ', $status)) ?></span></div><?php endif ?>
        </td>
    </tr>
</table>
