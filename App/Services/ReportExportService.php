<?php

namespace App\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class ReportExportService
{
    /**
     * @param  array<int,array{label:string}>  $columns
     * @param  array<int,array<int|string|null>>  $rows
     * @param  array<string,mixed>  $meta
     */
    public function downloadPdf(string $title, array $columns, array $rows, array $meta, string $filename): Response
    {
        $pdf = Pdf::loadView('reports.pdf.list', [
            'title' => $title,
            'columns' => $columns,
            'rows' => $rows,
            'meta' => $meta,
        ])->setPaper('a4', 'portrait');

        $pdf->getDomPDF()->addInfo('Creator', \App\Support\Branding::normalizeName(config('app.name')));

        return $pdf->download($filename);
    }

    public function downloadDetailPdf(string $view, array $data, string $filename, string $paper = 'a4', string $orientation = 'portrait', ?string $pageLabel = null): Response
    {
        $pdf = Pdf::loadView($view, $data)->setPaper($paper, $orientation);

        $brand = \App\Support\Branding::normalizeName(config('app.name'));
        $pdf->getDomPDF()->addInfo('Creator', $brand);
        $pdf->getDomPDF()->addInfo('Title', ($data['title'] ?? $brand).' - '.$brand);

        if ($pageLabel !== null) {
            $pdf->render();
            $pdf->getDomPDF()->getCanvas()->page_script(function ($page, $total, $canvas, $fonts) use ($pageLabel) {
                $label = strtr($pageLabel, [':page' => $page, ':total' => $total]);
                $font = $fonts->getFont('DejaVu Sans');
                $right = $canvas->get_width() - 36;
                $canvas->text($right - $fonts->getTextWidth($label, $font, 8), $canvas->get_height() - 35, $label, $font, 8, [0.28, 0.34, 0.42]);
            });
        }

        return $pdf->download($filename);
    }
}
