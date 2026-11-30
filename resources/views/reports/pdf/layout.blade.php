<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 30pt 36pt 86pt; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9pt; line-height: 1.5; color: #17263a; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; overflow-wrap: break-word; }
        h1 { margin: 13pt 0 3pt; color: #103260; font-size: 21pt; line-height: 1.2; }
        h1.heading-spaced { margin-bottom: 12pt; }
        h2 { margin: 16pt 0 6pt; color: #103260; font-size: 11pt; page-break-after: avoid; }
        h3 { margin: 10pt 0 2pt; color: #103260; font-size: 9pt; page-break-after: avoid; }
        p { margin: 0; orphans: 2; }
        .masthead { border-bottom: 1.5pt solid #17447b; }
        .masthead td { vertical-align: middle; }
        .logo { height: 44pt; }
        .logo img { width: 144pt; }
        .logo .transparent { display: block; margin: -14pt 0 0 -5pt; }
        .stamp { text-align: right; white-space: nowrap; font-size: 8pt; }
        .label { color: #445671; font-size: 7.5pt; font-weight: bold; }
        .subtitle { color: #4c5d74; margin-bottom: 12pt; }
        .muted { color: #4c5d74; }
        .secondary { display: block; color: #4c5d74; font-size: 8pt; margin-top: 2pt; }
        .number { white-space: nowrap; color: #103260; font-weight: bold; }
        .met { color: #196544; }
        .pending { color: #88501b; }
        .breached { color: #9c332b; }
        .missing { color: #4c5d74; }
        .filters { table-layout: fixed; margin-bottom: 10pt; background: #f2f5f9; }
        .filters td { padding: 6pt 9pt; border: 0.75pt solid #dce5ef; }
        .stats { table-layout: fixed; margin-bottom: 15pt; border-bottom: 0.75pt solid #c4d0de; }
        .stats td { padding: 5pt 9pt 7pt; }
        .stats strong { font-size: 16pt; }
        .records { table-layout: fixed; font-size: 8.25pt; }
        .records thead { display: table-header-group; }
        .records th { padding: 7pt 6pt; background: #153760; color: #fff; font-size: 8pt; }
        .records td { padding: 6pt; border-bottom: 0.6pt solid #dbe3ed; }
        .records tbody tr:nth-child(even) { background: #f4f7fb; }
        .records .empty { text-align: center; padding: 18pt; }
        .report-record { page-break-before: always; }
        .report-record .description img { max-height: 350pt; }
        .report-record-link { color: #17447b; text-decoration: underline; }
        .record-heading { border-left: 3pt solid #17447b; background: #f2f5f9; padding: 8pt 11pt; page-break-inside: avoid; }
        .record-heading .number { white-space: normal; overflow-wrap: break-word; }
        .record-heading .subject { color: #103260; font-size: 15pt; font-weight: bold; margin-top: 3pt; overflow-wrap: break-word; }
        .fields { table-layout: fixed; }
        .fields td { width: 33.33%; padding: 7pt 9pt; border: 0.75pt solid #dce5ef; }
        .fields-pair td { width: 50%; }
        .fields .label { margin-bottom: 3pt; }
        .description { border-top: 0.75pt solid #dce5ef; padding-top: 6pt; overflow-wrap: break-word; }
        .description p, .description ul, .description ol { margin: 0 0 7pt; }
        .description ul, .description ol, .detail-list { padding-left: 16pt; }
        .detail-list { margin: 3pt 0 6pt; }
        .detail-list li { margin-bottom: 3pt; }
        .description img { display: block; margin: 5pt 0 8pt; max-width: 100%; max-height: 510pt; height: auto; }
        .history-entry { margin: 0 0 12pt; page-break-inside: avoid; }
        .history-entry > h3 { margin: 0 0 3pt; }
        .history-meta { margin: 0 0 5pt; page-break-after: avoid; }
        .history-entry .description { border: 0; padding: 0; }
        .history-note { white-space: pre-wrap; overflow-wrap: break-word; }
        .footer { position: fixed; left: 0; right: 0; bottom: -62pt; height: 37pt; border-top: 0.75pt solid #b6c4d5; padding-top: 8pt; color: #445671; font-size: 7.5pt; line-height: 1.4; }
        .footer strong { color: #103260; }
    </style>
    @yield('styles')
</head>
<body>
    <footer class="footer">
        <strong>{{ $unit !== '' ? $unit : __('report_pdf.unit_unassigned') }}</strong><br>
        PT. Kimia Farma Trading &amp; Distribution<br>
        Jl. Budi Utomo No.1, Jakarta Pusat 10710
    </footer>

    @php($printedAt = now()->timezone(config('app.timezone'))->locale(app()->getLocale()))
    <table role="presentation" class="masthead">
        <tr>
            <td>
                <div class="logo">
                    <img @class(['transparent' => function_exists('imagecreatefrompng')]) src="{{ \App\Support\Branding::printLogoDataUri('branding/tickme-sla-print.png') }}" alt="TICKME!">
                </div>
            </td>
            <td class="stamp">
                <div class="label">{{ __('report_pdf.generated') }}</div>
                {{ $printedAt->translatedFormat('d M Y, H:i') }} (UTC{{ $printedAt->format('P') }})
            </td>
        </tr>
    </table>
    <h1 @class(['heading-spaced' => blank($typeLabel ?? null)])>@yield('heading', $title)</h1>
    @if(filled($typeLabel ?? null))
        <p class="subtitle">{{ $typeLabel }}</p>
    @endif

    @yield('content')
</body>
</html>
