@if(!empty($attachments))
    <h2>{{ __('Lampiran') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th style="width: 78%;">{{ __('report_pdf.file_name') }}</th>
                <th style="width: 22%;">{{ __('report_pdf.file_size') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($attachments as $attachment)
                <tr><td>{{ $attachment['name'] ?? '—' }}</td><td>{{ $attachment['size'] ?? '—' }}</td></tr>
            @endforeach
        </tbody>
    </table>
@endif
