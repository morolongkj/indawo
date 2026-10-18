<?php

namespace App\Core\Pdf;

use Dompdf\Dompdf;
use Dompdf\Options;

/**
 * Renders a PHP view (app/Views/pdf/*) into PDF bytes. Remote resources are
 * disabled so a document can never be used to make outbound requests; images
 * must be embedded as data URIs.
 */
final class PdfRenderer
{
    public function render(string $view, array $data, string $orientation = 'portrait'): string
    {
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setChroot([WRITEPATH . 'uploads']);
        $options->setTempDir(WRITEPATH . 'cache');
        $options->setFontCache(WRITEPATH . 'cache');

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml(view('pdf/' . $view, $data, ['saveData' => false]));
        $dompdf->setPaper('A4', $orientation);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** Organisation header data shared by every branded document. */
    public static function organisation(array $tenant): array
    {
        $branding = is_array($tenant['branding'] ?? null) ? $tenant['branding'] : (json_decode((string) ($tenant['branding'] ?? ''), true) ?: []);
        $address = is_array($tenant['address'] ?? null) ? $tenant['address'] : (json_decode((string) ($tenant['address'] ?? ''), true) ?: []);
        $logo = null;
        $path = $tenant['logo_path'] ?? null;
        if (is_string($path) && $path !== '' && ! str_contains($path, '..')) {
            try {
                $bytes = service('storage')->public()->read($path);
            } catch (\Throwable $e) {
                log_message('warning', 'PDF logo unavailable: {message}', ['message' => $e->getMessage()]);
                $bytes = null;
            }
            if ($bytes !== null && strlen($bytes) < 1_500_000) {
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/png';
                if (in_array($mime, ['image/png', 'image/jpeg', 'image/gif'], true)) {
                    $logo = 'data:' . $mime . ';base64,' . base64_encode($bytes);
                }
            }
        }

        return [
            'name' => $tenant['name'] ?? '',
            'legal_name' => $tenant['legal_name'] ?? null,
            'email' => $tenant['email'] ?? null,
            'phone' => $tenant['phone'] ?? null,
            'tax_number' => $tenant['tax_number'] ?? null,
            'registration_number' => $tenant['registration_number'] ?? null,
            'address' => implode(', ', array_filter([$address['line1'] ?? null, $address['line2'] ?? null, $address['city'] ?? null, $address['country'] ?? null])),
            'primary_color' => preg_match('/^#[0-9a-fA-F]{6}$/', (string) ($branding['primary_color'] ?? '')) ? $branding['primary_color'] : '#1f3a5f',
            'logo' => $logo,
        ];
    }
}
