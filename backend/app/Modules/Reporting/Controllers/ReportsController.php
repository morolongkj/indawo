<?php

namespace App\Modules\Reporting\Controllers;

use App\Core\Http\ApiController;
use App\Modules\Reporting\Services\ReportExporter;
use App\Modules\Reporting\Services\ReportService;
use CodeIgniter\HTTP\ResponseInterface;

final class ReportsController extends ApiController
{
    public function index(): ResponseInterface
    {
        return $this->ok(ReportService::make()->available());
    }

    public function show(string $key): ResponseInterface
    {
        return $this->ok(ReportService::make()->run($key, $this->filters()));
    }

    public function export(string $key): ResponseInterface
    {
        $format = $this->request->getGet('format') === 'pdf' ? 'pdf' : 'csv';
        $report = ReportService::make()->run($key, $this->filters());
        service('audit')->log('report.exported', 'report', null, null, ['report' => $key, 'format' => $format, 'period' => $report['period']]);
        $name = "{$key}-report-{$report['period']['from']}-to-{$report['period']['to']}.{$format}";

        return $format === 'pdf'
            ? $this->download(ReportExporter::pdf($report), $name)
            : $this->download(ReportExporter::csv($report), $name, 'text/csv; charset=utf-8');
    }

    private function filters(): array
    {
        return array_filter($this->validated([
            'from' => 'permit_empty|valid_date[Y-m-d]', 'to' => 'permit_empty|valid_date[Y-m-d]', 'branch_id' => 'permit_empty|is_uuid',
            'resource_id' => 'permit_empty|is_uuid', 'source' => 'permit_empty|alpha_dash', 'status' => 'permit_empty|alpha_dash',
        ], $this->request->getGet() ?? []), static fn ($v) => $v !== null && $v !== '');
    }
}
