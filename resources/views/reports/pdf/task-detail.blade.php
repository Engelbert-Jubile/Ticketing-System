@extends('reports.pdf.layout')

@section('heading', __('report_pdf.task_detail'))

@section('content')
    @include('reports.pdf.record-heading', ['number' => $task['task_no'] ?? null, 'subject' => $title])

    @php
        $priority = $task['priority'] ?? null;
    @endphp
    <h2>{{ __('report_pdf.timeline') }}</h2>
    <table role="presentation" class="fields">
        <tr>
            <td><div class="label">{{ __('report_pdf.status') }}</div>{{ $task['status_label'] ?? '—' }}</td>
            <td colspan="2">
                <div class="label">{{ __('report_pdf.priority') }}</div>{{ $priority ? data_get(__('report_pdf.priority_value'), strtolower($priority), ucfirst($priority)) : '—' }}
            </td>
        </tr>
        <tr>
            <td><div class="label">{{ __('report_pdf.created') }}</div>{{ $timeline['created'] }}</td>
            <td colspan="2"><div class="label">{{ __('report_pdf.updated') }}</div>{{ $timeline['updated'] }}</td>
        </tr>
        <tr>
            <td><div class="label">{{ __('report_pdf.start') }}</div>{{ $timeline['start'] ?? '—' }}</td>
            <td><div class="label">{{ __('Batas Waktu') }}</div>{{ $timeline['due'] ?? '—' }}</td>
            <td><div class="label">{{ __('report_pdf.end') }}</div>{{ $timeline['end'] ?? '—' }}</td>
        </tr>
    </table>

    <h2>{{ __('report_pdf.assignment') }}</h2>
    <table role="presentation" class="fields fields-pair">
        <tr>
            @foreach(['requester', 'assignee'] as $role)
                <td>
                    <div class="label">{{ __('report_pdf.'.$role) }}</div>
                    {{ $task[$role]['name'] ?? '—' }}
                    @if(!empty($task[$role]['email']))
                        <span class="secondary">{{ $task[$role]['email'] }}</span>
                    @endif
                </td>
            @endforeach
        </tr>
    </table>

    <h2>{{ __('report_pdf.description') }}</h2>
    <div class="description">{!! $description !!}</div>

    @if(!empty($assigned))
        <h2>{{ __('ticket_report.assigned_team') }}</h2>
        <ul class="detail-list">
            @foreach($assigned as $member)
                <li>
                    {{ $member['name'] ?? '—' }}
                    @if(!empty($member['email']))
                        <span class="muted">({{ $member['email'] }})</span>
                    @endif
                    @if(!empty($member['role']))
                        <span class="muted">· {{ __($member['role']) }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @include('reports.pdf.attachments')
@endsection
