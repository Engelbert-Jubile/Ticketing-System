@php
    $historyDate = fn ($value) => $value
        ? \Illuminate\Support\Carbon::parse($value)->timezone(config('app.timezone'))->locale(app()->getLocale())->translatedFormat('d M Y H:i')
        : '—';
@endphp

@if(!empty($history['deadline_changes']))
    <h2>{{ __('Riwayat perubahan deadline') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th>{{ __('report_pdf.updated') }}</th>
                <th>{{ __('report_pdf.deadline') }}</th>
                <th>{{ __('Alasan perubahan deadline') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($history['deadline_changes'] as $change)
                <tr>
                    <td>{{ $historyDate($change['created_at']) }}<div class="secondary">{{ $change['actor'] }}</div></td>
                    <td>{{ $historyDate($change['previous_due_at']) }} → {{ $historyDate($change['due_at']) }}</td>
                    <td style="white-space: pre-wrap;">{{ $change['reason'] ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if(!empty($history['confirmations']))
    <h2>{{ __('Bukti konfirmasi') }}</h2>
    @foreach($history['confirmations'] as $entry)
        <div class="history-entry">
            <h3>{{ __($entry['status'] === 'revision' ? 'Revisi :number' : 'Konfirmasi :number', ['number' => $entry['number']]) }}</h3>
            <div class="secondary history-meta">{{ $historyDate($entry['created_at']) }} @if($entry['actor']) · {{ $entry['actor'] }} @endif</div>
            @if($entry['note_html'])
                <div class="description">{!! $entry['note_html'] !!}</div>
            @elseif($entry['note'])
                <p class="history-note">{{ $entry['note'] }}</p>
            @endif
            @if($entry['evidence'])
                <ul class="detail-list">
                    @foreach($entry['evidence'] as $file)
                        <li><a href="{{ $file['download_url'] }}">{{ $file['name'] }}</a></li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endforeach
@endif
