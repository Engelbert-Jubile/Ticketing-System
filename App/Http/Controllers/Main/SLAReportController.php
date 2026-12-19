<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Services\ReportExportService;
use App\Services\SLAReportService;
use App\Support\UnitVisibility;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class SLAReportController extends Controller
{
    public function __construct(
        private readonly SLAReportService $service,
        private readonly ReportExportService $reportExport
    ) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $result = $this->service->fetch($filters['type'], $filters, true);
        /** @var \Illuminate\Contracts\Pagination\LengthAwarePaginator|\Illuminate\Support\Collection $records */
        $records = $result['records'];
        /** @var array<string, int|float> $stats */
        $stats = $result['stats'];
        $today = now()->startOfDay();
        $endDate = $today->toDateString();

        return Inertia::render('Reports/Sla', [
            'type' => $filters['type'],
            'filters' => [
                'from' => $filters['from'] ?? '',
                'to' => $filters['to'] ?? '',
                'sla_status' => $filters['sla_status'] ?? '',
                'q' => $filters['q'] ?? '',
                'per_page' => $filters['per_page'],
            ],
            'stats' => $stats,
            'typeLabel' => $this->types()[$filters['type']],
            'statusOptions' => $this->statusOptions(),
            'datePresets' => [
                ['label' => 'All dates', 'from' => '', 'to' => ''],
                ['label' => 'Last 7 days', 'from' => $today->copy()->subDays(6)->toDateString(), 'to' => $endDate],
                ['label' => 'Last 30 days', 'from' => $today->copy()->subDays(29)->toDateString(), 'to' => $endDate],
                ['label' => 'This month', 'from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $endDate],
            ],
            'downloadParams' => $this->downloadParams($filters),
            'records' => $records,
        ]);
    }

    public function download(Request $request)
    {
        $filters = $this->filters($request);
        $format = $request->query('format', 'csv');
        $filters['per_page'] = 0; // fetch method ignores per_page when exporting

        $result = $this->service->fetch($filters['type'], $filters, false, limitExport: $format !== 'pdf');
        /** @var \Illuminate\Support\Collection $records */
        $records = $result['records'];

        $filename = sprintf('sla-%s-%s.%s', $filters['type'], now()->format('Ymd-His'), $format);

        if ($format === 'pdf') {
            return $this->reportExport->downloadViewPdf('reports.pdf.sla-list', [
                'title' => __('report_pdf.sla_title'),
                'type' => $filters['type'],
                'typeLabel' => $this->types()[$filters['type']],
                'records' => $records,
                'stats' => $result['stats'],
                'filters' => [
                    __('report_pdf.period') => $this->formatRangeFilter($filters['from'], $filters['to']),
                    __('report_pdf.sla_result') => $this->resolveSlaStatusLabel($filters['sla_status']),
                    __('report_pdf.keyword') => filled($filters['q']) ? $filters['q'] : __('report_pdf.all'),
                ],
            ], $filename, orientation: 'landscape');
        }

        return response()->streamDownload(function () use ($filters, $records) {
            $handle = fopen('php://output', 'w');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, [config('app.name'), config('app.tagline')]);
            fputcsv($handle, $this->csvHeaders($filters['type']));

            foreach ($records as $row) {
                $rowArray = is_array($row) ? $row : (array) $row;
                fputcsv($handle, $this->csvRow($filters['type'], $rowArray));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function downloadDetail(Request $request, string $locale, string $type, int $id)
    {
        $allowedTypes = array_keys($this->types());
        if (! in_array($type, $allowedTypes, true)) {
            $type = 'ticket';
        }

        $detail = $this->service->findDetail($type, $id, $request->user());
        if (! $detail) {
            abort(404);
        }

        $summary = $detail['summary'] ?? [];
        $filename = sprintf(
            'sla-%s-%s-detail.pdf',
            $type,
            Str::slug((string) ($summary['number'] ?? $id))
        );

        $description = $detail['description'] ?? null;
        if (trim(strip_tags((string) $description)) === '' && ! str_contains((string) $description, '<img ')) {
            $description = null;
        }

        return $this->reportExport->downloadViewPdf('reports.pdf.sla-detail', [
            'title' => __('report_pdf.sla_detail_title'),
            'type' => $type,
            'typeLabel' => $this->types()[$type],
            'summary' => $summary,
            'detail' => $detail,
            'description' => $description,
        ], $filename);
    }

    protected function filters(Request $request): array
    {
        $viewer = $request->user();
        $type = $request->route('workspaceType') ?? (string) $request->query('type', 'ticket');
        $allowed = array_keys($this->types());
        if (! in_array($type, $allowed, true)) {
            $type = 'ticket';
        }

        $filters = [
            'type' => $type,
            'from' => $this->normalizeDate($request->query('from')),
            'to' => $this->normalizeDate($request->query('to')),
            'sla_status' => $request->query('sla_status'),
            'q' => $request->query('q'),
            'per_page' => $this->resolvePerPage((int) $request->query('per_page', 25)),
            'viewer_id' => $viewer?->id,
        ];

        if (UnitVisibility::requiresRestriction($viewer)) {
            $unit = trim((string) ($viewer?->unit ?? ''));
            if ($unit !== '') {
                $filters['unit'] = $unit;
            }
        }

        return $filters;
    }

    /** @return array<string,string> */
    protected function types(): array
    {
        return [
            'ticket' => __('Tickets'),
            'task' => __('Tasks'),
            'project' => __('Projects'),
        ];
    }

    protected function csvHeaders(string $type): array
    {
        return match ($type) {
            'task' => ['Task No', 'Title', 'Status', 'Assignee', 'Deadline', 'Completed', 'SLA Status', 'SLA Detail'],
            'project' => ['Project No', 'Title', 'Status', 'Owner', 'Deadline', 'Completed', 'SLA Status', 'SLA Detail'],
            default => ['Ticket No', 'Title', 'Status', 'Priority', 'Assignee', 'Deadline', 'Completed', 'SLA Status', 'SLA Detail'],
        };
    }

    protected function csvRow(string $type, array $row): array
    {
        return match ($type) {
            'task' => [
                $row['number'] ?? null,
                $row['title'] ?? null,
                $row['status'] ?? null,
                $row['assignee'] ?? null,
                $row['deadline']['display'] ?? null,
                $row['completed_at']['display'] ?? null,
                $row['sla']['label'] ?? null,
                $row['sla']['delta_human'] ?? null,
            ],
            'project' => [
                $row['number'] ?? null,
                $row['title'] ?? null,
                $row['status'] ?? null,
                $row['owner'] ?? null,
                $row['deadline']['display'] ?? null,
                $row['completed_at']['display'] ?? null,
                $row['sla']['label'] ?? null,
                $row['sla']['delta_human'] ?? null,
            ],
            default => [
                $row['number'] ?? null,
                $row['title'] ?? null,
                $row['status'] ?? null,
                $row['priority'] ?? null,
                $row['assignee'] ?? null,
                $row['deadline']['display'] ?? null,
                $row['completed_at']['display'] ?? null,
                $row['sla']['label'] ?? null,
                $row['sla']['delta_human'] ?? null,
            ],
        };
    }

    /** @return array<int,array{value:string,label:string}> */
    private function statusOptions(): array
    {
        return [
            ['value' => '', 'label' => __('Semua status')],
            ['value' => 'met', 'label' => __('SLA met')],
            ['value' => 'pending', 'label' => __('Dalam Proses')],
            ['value' => 'breached', 'label' => __('Lewat SLA')],
            ['value' => 'missing', 'label' => __('SLA tidak diset')],
        ];
    }

    private function downloadParams(array $filters): array
    {
        return array_filter([
            'from' => $filters['from'] ?? null,
            'to' => $filters['to'] ?? null,
            'sla_status' => $filters['sla_status'] ?? null,
            'q' => $filters['q'] ?? null,
        ], fn ($value) => filled($value));
    }

    private function resolvePerPage(int $perPage): int
    {
        if ($perPage < 1) {
            return 15;
        }

        return min($perPage, 100);
    }

    private function normalizeDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            // Older links carry the date picker's day/month/year format.
            if (preg_match('/^\d{2}\/\d{2}\/\d{4}$/', $value)) {
                $date = Carbon::createFromFormat('!d/m/Y', $value);

                return $date && $date->format('d/m/Y') === $value ? $date->toDateString() : null;
            }

            return Carbon::parse($value)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    private function formatRangeFilter(?string $from, ?string $to): string
    {
        $parse = function (?string $value, bool $endOfDay = false): ?Carbon {
            if (! $value) {
                return null;
            }

            try {
                $dt = Carbon::parse($value);

                return $endOfDay ? $dt->endOfDay() : $dt->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        };

        return $this->reportExport->periodLabel($parse($from, false), $parse($to, true));
    }

    private function resolveSlaStatusLabel(?string $value): string
    {
        if (! in_array($value, ['met', 'pending', 'breached', 'missing'], true)) {
            return __('report_pdf.all');
        }

        return __('report_pdf.result.'.$value);
    }
}
