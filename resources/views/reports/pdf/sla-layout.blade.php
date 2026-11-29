<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        @page { margin: 22pt 36pt 68pt; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; font-size: 9pt; line-height: 1.42; color: #17263a; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; text-align: left; overflow-wrap: break-word; }
        h1 { margin: 13pt 0 3pt; color: #103260; font-size: 21pt; line-height: 1.2; }
        h2 { margin: 16pt 0 6pt; color: #103260; font-size: 11pt; page-break-after: avoid; }
        p { margin: 0; }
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
        .footer { position: fixed; left: 0; right: 0; bottom: -48pt; height: 38pt; border-top: 0.75pt solid #b6c4d5; padding-top: 6pt; color: #445671; font-size: 7.5pt; line-height: 1.4; }
        .footer strong { color: #103260; }
    </style>
    @yield('styles')
</head>
<body>
    <footer class="footer">
        <strong>{{ $unit !== '' ? $unit : __('sla_pdf.unit_unassigned') }}</strong><br>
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
                <div class="label">{{ __('sla_pdf.generated') }}</div>
                {{ $printedAt->translatedFormat('d M Y, H:i') }} (UTC{{ $printedAt->format('P') }})
            </td>
        </tr>
    </table>
    <h1>{{ $title }}</h1>
    <p class="subtitle">{{ $typeLabel }}</p>

    @yield('content')
</body>
</html>
