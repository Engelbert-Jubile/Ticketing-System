<?php

namespace App\Services;

use App\Support\Branding;
use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\CarbonInterface;
use Illuminate\Http\Response;

class ReportExportService
{
    public function periodLabel(?CarbonInterface $from, ?CarbonInterface $to): string
    {
        $format = fn (CarbonInterface $date) => $date->copy()->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('d M Y');

        return match (true) {
            $from !== null && $to !== null => $format($from).' – '.$format($to),
            $from !== null => __('report_pdf.from', ['date' => $format($from)]),
            $to !== null => __('report_pdf.until', ['date' => $format($to)]),
            default => __('report_pdf.all'),
        };
    }

    /**
     * @param  array<int,array{label:string,width?:int,reference?:bool}>  $columns
     * @param  array<int,array<int|string|null>>  $rows
     * @param  array<string,mixed>  $meta
     * @param  iterable<array<string,mixed>>  $details
     */
    public function downloadPdf(
        string $title,
        array $columns,
        array $rows,
        array $meta,
        string $filename,
        ?string $detailView = null,
        iterable $details = [],
    ): Response
    {
        return $this->downloadViewPdf('reports.pdf.list', [
            'title' => $title,
            'columns' => $columns,
            'rows' => $rows,
            'meta' => $meta,
            'detailView' => $detailView,
            'details' => $details,
        ], $filename, orientation: 'landscape');
    }

    public function downloadViewPdf(string $view, array $data, string $filename, string $paper = 'a4', string $orientation = 'portrait'): Response
    {
        $data['unit'] = trim((string) request()->user()?->unit);
        $pdf = Pdf::loadView($view, $data)->setPaper($paper, $orientation);

        $dompdf = $pdf->getDomPDF();
        $brand = Branding::normalizeName(config('app.name'));
        $dompdf->addInfo('Creator', $brand);
        $dompdf->addInfo('Title', ($data['title'] ?? $brand).' - '.$brand);

        $pageLabel = __('report_pdf.page');
        $pdf->render();
        $dompdf->getCanvas()->page_script(function ($page, $total, $canvas, $fonts) use ($pageLabel) {
            $label = strtr($pageLabel, [':page' => $page, ':total' => $total]);
            $font = $fonts->getFont('DejaVu Sans');
            $right = $canvas->get_width() - 36;
            $canvas->text($right - $fonts->getTextWidth($label, $font, 8), $canvas->get_height() - 35, $label, $font, 8, [0.28, 0.34, 0.42]);
        });

        return $pdf->download($filename)->header('Content-Language', app()->getLocale());
    }
}
