<?php
/**
 * @var array $org
 * @var array $report
 * @var callable $format
 */
?><!doctype html>
<html><head><meta charset="utf-8"><?= view('pdf/_styles', ['org' => $org]) ?></head>
<body>
<?= view('pdf/_header', ['org' => $org, 'title' => $report['title'], 'number' => $report['period']['from'] . ' – ' . $report['period']['to'], 'status' => null]) ?>
<table class="section">
    <tr>
        <?php foreach ($report['summary'] as $i => $metric): ?>
            <?php if ($i > 0 && $i % 4 === 0): ?></tr><tr><?php endif ?>
            <td class="box" style="width: 25%"><div class="muted small"><?= esc($metric['label']) ?></div><div style="font-size: 15px; font-weight: bold"><?= esc($format($metric['value'], $metric['format'] ?? null)) ?></div></td>
        <?php endforeach ?>
    </tr>
</table>
<?php foreach ($report['tables'] as $table): ?>
    <h2 class="section"><?= esc($table['title']) ?></h2>
    <?php if ($table['rows'] === []): ?>
        <p class="muted">No data for this period.</p>
    <?php else: ?>
    <table class="lines">
        <thead><tr><?php foreach ($table['columns'] as $c): ?><th class="<?= isset($c['format']) ? 'right' : '' ?>"><?= esc($c['label']) ?></th><?php endforeach ?></tr></thead>
        <tbody>
        <?php foreach ($table['rows'] as $row): ?>
            <tr><?php foreach ($table['columns'] as $c): ?><td class="<?= isset($c['format']) ? 'right' : '' ?>"><?= esc($format($row[$c['key']] ?? '', $c['format'] ?? null)) ?></td><?php endforeach ?></tr>
        <?php endforeach ?>
        </tbody>
    </table>
    <?php endif ?>
<?php endforeach ?>
<p class="section muted small">Generated <?= esc(date('Y-m-d H:i')) ?> by Indawo.</p>
</body></html>
