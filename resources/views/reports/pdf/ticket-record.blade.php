@include('reports.pdf.record-heading', ['number' => $ticket['ticket_no'] ?? null, 'subject' => $title])

@if(!empty($ticket['deletion']))
    <h2>{{ __('Tiket Telah Dihapus') }}</h2>
    <table role="presentation" class="fields">
        <tr>
            <td><div class="label">{{ __('Dihapus oleh') }}</div>{{ $ticket['deletion']['by'] ?? '—' }}</td>
            <td><div class="label">{{ __('Waktu penghapusan') }}</div>{{ $ticket['deletion']['display_at'] }}</td>
        </tr>
        <tr>
            <td colspan="2">
                <div class="label">{{ __('Alasan penghapusan') }}</div>
                <div style="white-space: pre-wrap;">{{ $ticket['deletion']['reason'] ?? '—' }}</div>
            </td>
        </tr>
    </table>
@endif

<h2>{{ __('report_pdf.timeline') }}</h2>
<table role="presentation" class="fields">
    <tr>
        <td>
            <div class="label">{{ __('ticket_report.status') }}</div>{{ $ticket['status_label'] ?? '—' }}
            @if(!empty($ticket['status_id']))
                <span class="secondary">{{ $ticket['status_id'] }}</span>
            @endif
        </td>
        <td><div class="label">{{ __('ticket_report.priority') }}</div>{{ $labels['priority'] ?? '—' }}</td>
        <td><div class="label">SLA</div>{{ $labels['sla'] ?? '—' }}</td>
    </tr>
    <tr>
        <td colspan="2"><div class="label">{{ __('Reason') }}</div>{{ $ticket['reason'] ?: '—' }}</td>
        <td><div class="label">{{ __('Nomor Surat') }}</div>{{ $ticket['letter_no'] ?: '—' }}</td>
    </tr>
    <tr>
        <td><div class="label">{{ __('ticket_report.created') }}</div>{{ $timeline['created_at'] ?? '—' }}</td>
        <td><div class="label">{{ __('Mulai dikerjakan') }}</div>{{ $timeline['worked_on_at'] ?? '—' }}</td>
        <td><div class="label">{{ __('ticket_report.updated') }}</div>{{ $timeline['updated_at'] ?? '—' }}</td>
    </tr>
    <tr>
        @php
            $completed = ($ticket['status'] ?? null) === 'done';
        @endphp
        <td colspan="{{ $completed ? 1 : 2 }}">
            <div class="label">{{ __('ticket_report.due') }}</div>{{ $timeline['due_at'] ?? __('ticket_report.not_specified') }}
        </td>
        @if($completed)
            <td><div class="label">{{ __('ticket_report.completed') }}</div>{{ $timeline['finish_at'] ?? __('ticket_report.not_specified') }}</td>
        @endif
        <td>
            <div class="label">{{ __('ticket_report.requester') }}</div>{{ $ticket['requester']['name'] ?? '—' }}
            @if(!empty($ticket['requester']['email']))
                <span class="secondary">{{ $ticket['requester']['email'] }}</span>
            @endif
        </td>
    </tr>
</table>

<h2>{{ __('ticket_report.description') }}</h2>
<div class="description">{!! $description !!}</div>

@if(!empty($assignedUsers))
    <h2>{{ __('ticket_report.assigned_team') }}</h2>
    <ul class="detail-list">
        @foreach($assignedUsers as $user)
            <li>
                {{ $user['name'] ?? '—' }}
                @if(!empty($user['email']))
                    <span class="muted">({{ $user['email'] }})</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif

@include('reports.pdf.attachments')
@include('reports.pdf.ticket-history', ['history' => $ticket])

@if(isset($messages) && $messages->isNotEmpty())
    <h2>{{ __('report_pdf.discussion') }}</h2>
    @foreach($messages as $message)
        <div class="history-entry">
            <p class="secondary history-meta">
                {{ $message['author'] }} · {{ $message['date'] }}
                @if($message['internal'])
                    · {{ __('report_pdf.internal_note') }}
                @endif
            </p>
            <p class="history-note">{{ $message['body'] }}</p>
        </div>
    @endforeach
@endif

@if($checklist->isNotEmpty())
    <h2>{{ __('Checklist penyelesaian') }}</h2>
    <ul class="detail-list">
        @foreach($checklist as $item)
            <li>{{ $item->title }} <span class="muted">({{ __($item->done ? 'Selesai' : 'Belum selesai') }})</span></li>
        @endforeach
    </ul>
@endif

@if($feedback)
    <h2>{{ __('Ulasan penyelesaian') }}</h2>
    <p><strong>{{ $feedback['rating'] }}/5</strong> <span style="color: #8a570c;">{{ $feedback['stars'] }}</span></p>
    @if($feedback['reviewer'] || $feedback['hide_name'] || $feedback['saved_at'])
        <p class="muted">
            @if($feedback['reviewer'])
                {{ $feedback['reviewer'] }} @if($feedback['hide_name']) ({{ __('Nama disembunyikan') }}) @endif
            @elseif($feedback['hide_name'])
                {{ __('Nama disembunyikan') }}
            @endif
            @if($feedback['saved_at'])
                @if($feedback['reviewer'] || $feedback['hide_name']) · @endif
                {{ __('Terakhir disimpan') }} {{ $feedback['saved_at'] }}
            @endif
        </p>
    @endif
    @if($feedback['details_visible'])
        @if($feedback['quick_tags'])
            <p style="margin-top: 5pt;"><strong>{{ __('Pilihan ulasan cepat') }}</strong></p>
            <p>{{ implode(' · ', array_map(fn ($tag) => __($tag), $feedback['quick_tags'])) }}</p>
        @endif
        <p style="margin-top: 5pt;"><strong>{{ __('Komentar') }}</strong></p>
        <p style="white-space: pre-wrap; overflow-wrap: break-word;">{{ filled($feedback['comment']) ? $feedback['comment'] : __('Tidak ada komentar.') }}</p>
        <p style="margin-top: 5pt;"><strong>{{ __('Tindak lanjut') }}</strong> · {{ __($feedback['reopen_requested'] ? 'Diminta' : 'Tidak diminta') }}</p>
    @endif
@endif
