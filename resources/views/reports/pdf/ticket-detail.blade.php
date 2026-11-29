@extends('reports.pdf.layout')

@section('heading', __('ticket_report.title'))

@section('content')
    @include('reports.pdf.record-heading', ['number' => $ticket['ticket_no'] ?? null, 'subject' => $title])

    <h2>{{ __('report_pdf.timeline') }}</h2>
    <table role="presentation" class="fields">
        <tr>
            <td><div class="label">{{ __('ticket_report.status') }}</div>{{ $ticket['status_label'] ?? '—' }}</td>
            <td><div class="label">{{ __('ticket_report.priority') }}</div>{{ $labels['priority'] ?? '—' }}</td>
            <td><div class="label">SLA</div>{{ $labels['sla'] ?? '—' }}</td>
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

    @if(!empty($ticket['confirmations']))
        <h2>{{ __('Bukti konfirmasi') }}</h2>
        @foreach($ticket['confirmations'] as $confirmation)
            <div class="description">
                <p style="white-space: pre-wrap;">{{ $confirmation['note'] }}</p>
                <ul>
                    @foreach($confirmation['evidence'] as $file)
                        <li><a href="{{ url($file['download_url']) }}">{{ $file['name'] }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    @endif

    @include('reports.pdf.attachments')
@endsection
