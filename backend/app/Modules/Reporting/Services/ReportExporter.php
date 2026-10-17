<?php

namespace App\Modules\Reporting\Services;

use App\Core\Pdf\PdfRenderer;
use App\Core\Support\Money;

/** CSV and PDF renderings of the uniform report structure. */
final class ReportExporter
{
    public static function csv(array $report): string
    {
        $out = fopen('php://temp', 'w+');
        fputcsv($out, [$report['title'], 'Period', $report['period']['from'] . ' to ' . $report['period']['to']], escape: '');
        fputcsv($out, [], escape: '');
        fputcsv($out, ['Metric', 'Value'], escape: '');
        foreach ($report['summary'] as $metric) {
            fputcsv($out, [$metric['label'], self::cell($metric['value'], $metric['format'] ?? null, $report['currency'], true)], escape: '');
        }
        foreach ($report['tables'] as $table) {
            fputcsv($out, [], escape: '');
            fputcsv($out, [$table['title']], escape: '');
            fputcsv($out, array_column($table['columns'], 'label'), escape: '');
            foreach ($table['rows'] as $row) {
                fputcsv($out, array_map(static fn ($c) => self::cell($row[$c['key']] ?? '', $c['format'] ?? null, $report['currency'], true), $table['columns']), escape: '');
            }
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        // UTF-8 BOM so spreadsheet apps detect the encoding.
        return "\xEF\xBB\xBF" . $csv;
    }

    public static function pdf(array $report): string
    {
        return (new PdfRenderer())->render('report', [
            'org' => PdfRenderer::organisation(service('tenantContext')->tenant() ?? []),
            'report' => $report,
            'format' => static fn ($value, ?string $format) => self::cell($value, $format, $report['currency'], false),
        ], 'landscape');
    }

    /** Formats a value; CSV keeps plain numbers, and neutralises spreadsheet formula injection. */
    public static function cell(mixed $value, ?string $format, string $currency, bool $csv): string
    {
        $text = match ($format) {
            'money' => $csv ? number_format((float) $value, 2, '.', '') : Money::format($value, $currency),
            'percent' => number_format((float) $value, 1) . '%',
            'number' => is_float($value) || (is_string($value) && str_contains($value, '.')) ? (string) round((float) $value, 2) : (string) $value,
            default => (string) $value,
        };

        return $csv && $text !== '' && in_array($text[0], ['=', '+', '-', '@'], true) && $format === null ? "'" . $text : $text;
    }
}
