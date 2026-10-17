<?php
/**
 * Branded notification email. $body is pre-rendered from a template whose
 * variables were HTML-escaped; only paragraph breaks are added here.
 *
 * @var array $tenant
 * @var string $subject
 * @var string $body
 */
$branding = is_array($tenant['branding'] ?? null) ? $tenant['branding'] : (json_decode((string) ($tenant['branding'] ?? ''), true) ?: []);
$color = preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($branding['primary_color'] ?? '')) ? $branding['primary_color'] : '#1f3a5f';
?><!doctype html>
<html><body style="margin:0;background:#f4f6fa;font-family:Arial,Helvetica,sans-serif;color:#1d2433">
<table width="100%" cellpadding="0" cellspacing="0" style="padding:24px 12px"><tr><td align="center">
<table width="100%" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;overflow:hidden">
<tr><td style="background:<?= esc($color, 'attr') ?>;color:#ffffff;padding:18px 24px;font-size:18px;font-weight:bold"><?= esc($tenant['name'] ?? 'Indawo') ?></td></tr>
<tr><td style="padding:24px;font-size:14px;line-height:1.6"><?= nl2br($body) ?></td></tr>
<tr><td style="padding:16px 24px;border-top:1px solid #e4e7ee;font-size:12px;color:#6b7385"><?= esc(implode(' · ', array_filter([$tenant['email'] ?? null, $tenant['phone'] ?? null]))) ?></td></tr>
</table></td></tr></table></body></html>
