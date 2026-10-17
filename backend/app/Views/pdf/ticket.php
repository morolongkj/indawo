<?php
/**
 * @var array $org
 * @var array $ticket ticket with event, ticket_type, qr_image
 */
?><!doctype html>
<html><head><meta charset="utf-8"><?= view('pdf/_styles', ['org' => $org]) ?></head>
<body>
<?= view('pdf/_header', ['org' => $org, 'title' => 'Ticket', 'number' => $ticket['ticket_number'], 'status' => $ticket['status']]) ?>
<table class="section box">
    <tr>
        <td style="vertical-align: top; width: 62%">
            <h2>Event</h2>
            <div style="font-size: 16px; font-weight: bold"><?= esc($ticket['event']['name'] ?? '') ?></div>
            <div class="muted" style="margin-top: 4px"><?= esc(substr((string) ($ticket['event']['starts_at'] ?? ''), 0, 16)) ?> – <?= esc(substr((string) ($ticket['event']['ends_at'] ?? ''), 0, 16)) ?></div>
            <?php if (! empty($ticket['event']['venue_name'])): ?><div class="muted"><?= esc(trim(($ticket['event']['venue_name'] ?? '') . ', ' . ($ticket['event']['city'] ?? ''), ', ')) ?></div><?php endif ?>
            <h2 style="margin-top: 16px">Admit</h2>
            <div style="font-size: 13px"><strong><?= esc($ticket['attendee_name'] ?? '') ?></strong></div>
            <div class="muted"><?= esc($ticket['ticket_type']['name'] ?? '') ?></div>
        </td>
        <td style="text-align: center; vertical-align: top">
            <img src="<?= $ticket['qr_image'] ?>" style="width: 190px; height: 190px">
            <div class="small muted"><?= esc($ticket['ticket_number']) ?></div>
        </td>
    </tr>
</table>
<p class="section muted small">Present this QR code at the entrance. Each ticket admits one person and can be scanned once. Do not share this ticket.</p>
</body></html>
