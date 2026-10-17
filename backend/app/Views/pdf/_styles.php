<style>
    @page { margin: 28px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10.5px; color: #1d2433; }
    h1 { font-size: 20px; margin: 0; color: <?= esc($org['primary_color'], 'css') ?>; letter-spacing: .5px; }
    h2 { font-size: 12px; margin: 0 0 6px; text-transform: uppercase; letter-spacing: .6px; color: #6b7385; }
    table { width: 100%; border-collapse: collapse; }
    .header td { vertical-align: top; }
    .muted { color: #6b7385; }
    .right { text-align: right; }
    .lines th { background: <?= esc($org['primary_color'], 'css') ?>; color: #fff; font-weight: bold; padding: 6px; text-align: left; font-size: 9.5px; }
    .lines td { padding: 6px; border-bottom: 1px solid #e4e7ee; vertical-align: top; }
    .totals td { padding: 4px 6px; }
    .totals .grand td { font-size: 13px; font-weight: bold; border-top: 2px solid #1d2433; }
    .box { border: 1px solid #e4e7ee; border-radius: 4px; padding: 10px; }
    .badge { display: inline-block; padding: 2px 8px; border-radius: 10px; background: #eef1f6; font-size: 9px; text-transform: uppercase; }
    .section { margin-top: 18px; }
    .small { font-size: 9px; }
</style>
