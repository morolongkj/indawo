<?php
/**
 * @var array{key: string, title: string, audience: string} $manual
 * @var list<array{key: string, title: string, html: string}> $sections
 * @var array|null $org
 * @var string $generated
 */
$brand = $org['primary_color'] ?? '#1f3a5f';
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 22mm 18mm 20mm 18mm; }
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10.5px; line-height: 1.55; color: #1d2b26; }
    .footer { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 8.5px; color: #7a8580; border-top: 1px solid #dfe5e1; padding-top: 4px; }
    .footer .page:after { content: "Page " counter(page); }
    .cover { page-break-after: always; padding-top: 30mm; }
    .cover .kicker { color: <?= esc($brand, 'attr') ?>; font-size: 11px; letter-spacing: 2px; text-transform: uppercase; font-weight: bold; }
    .cover h1 { font-size: 34px; line-height: 1.15; margin: 8px 0 6px; color: #14251f; }
    .cover .audience { font-size: 13px; color: #44524c; max-width: 120mm; }
    .cover .bar { width: 60mm; border-top: 6px solid <?= esc($brand, 'attr') ?>; margin: 18px 0 26px; font-size: 1px; line-height: 1px; }
    .cover .meta { margin-top: 60mm; font-size: 10px; color: #66736e; }
    .cover img { max-height: 60px; max-width: 220px; margin-bottom: 16px; }
    .toc { }
    .toc h2 { font-size: 18px; }
    .toc ol { padding-left: 18px; font-size: 12px; }
    .toc li { margin: 5px 0; }
    .section { page-break-before: always; }
    h2 { font-size: 20px; color: #14251f; margin: 0 0 4px; }
    h2 .num { color: <?= esc($brand, 'attr') ?>; }
    h3 { font-size: 13px; margin: 16px 0 4px; color: #14251f; }
    h4 { font-size: 11px; margin: 10px 0 2px; }
    p { margin: 4px 0 8px; }
    ol, ul { margin: 4px 0 10px; padding-left: 18px; }
    li { margin: 2px 0; }
    .lead { font-size: 11.5px; color: #44524c; border-bottom: 1px solid #dfe5e1; padding-bottom: 8px; margin-bottom: 10px; }
    .ui { font-weight: bold; color: #14251f; }
    .tip, .note, .warn { border-left: 3px solid; padding: 6px 9px; margin: 10px 0; }
    .tip { border-color: #2f8a5b; background: #eef8f2; }
    .note { border-color: <?= esc($brand, 'attr') ?>; background: #f2f5f9; }
    .warn { border-color: #b3541e; background: #fdf3ec; }
    .tip b, .note b, .warn b { display: block; margin-bottom: 2px; }
    table.ref { width: 100%; border-collapse: collapse; margin: 6px 0 12px; }
    table.ref th { text-align: left; background: #f1f4f2; font-size: 9.5px; text-transform: uppercase; letter-spacing: .5px; }
    table.ref th, table.ref td { border: 1px solid #dfe5e1; padding: 5px 7px; vertical-align: top; }
    code { font-family: "DejaVu Sans Mono", monospace; font-size: 9.5px; background: #f1f4f2; padding: 0 3px; }
</style>
</head>
<body>
<div class="footer"><span><?= esc(($org['name'] ?? 'Indawo') . ' · ' . $manual['title'] . ' manual') ?></span><span class="page" style="float: right"></span></div>

<div class="cover">
    <?php if (! empty($org['logo'])): ?><img src="<?= $org['logo'] ?>" alt=""><br><?php endif ?>
    <div class="kicker"><?= esc($org['name'] ?? 'Indawo') ?> · User manual</div>
    <h1><?= esc($manual['title']) ?></h1>
    <table style="margin: 18px 0 26px; border-collapse: collapse"><tr><td style="width: 60mm; height: 6px; background: <?= esc($brand, 'attr') ?>; padding: 0; font-size: 1px">&nbsp;</td></tr></table>
    <p class="audience"><?= esc($manual['audience']) ?></p>
    <p class="audience">This guide walks you through the screens you use, step by step. Keep it handy, and use the contents page to jump to the task you need.</p>
    <div class="meta">Generated <?= esc($generated) ?> · Indawo hospitality, venue and booking platform</div>
</div>

<div class="toc">
    <h2>Contents</h2>
    <ol>
        <?php foreach ($sections as $section): ?><li><?= esc($section['title']) ?></li><?php endforeach ?>
    </ol>
    <p style="color: #66736e; margin-top: 14px">Screens and buttons are shown in <span class="ui">bold</span>. What you see depends on the modules your organisation uses and the permissions your administrator has given you.</p>
</div>

<?php foreach ($sections as $i => $section): ?>
<div class="section">
    <h2><span class="num"><?= $i + 1 ?>.</span> <?= esc($section['title']) ?></h2>
    <?= $section['html'] ?>
</div>
<?php endforeach ?>
</body>
</html>
