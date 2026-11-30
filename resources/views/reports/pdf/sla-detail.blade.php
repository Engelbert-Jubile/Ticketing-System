@extends('reports.pdf.layout')

@section('styles')
    <style>
        .outcome { border: 0.75pt solid #c4d0de; border-left: 3pt solid #17447b; padding: 8pt 11pt; }
        .outcome strong { font-size: 13pt; }
    </style>
@endsection

@section('content')
    @php
        $result = data_get($summary, 'sla.status', 'missing');
        $delta = data_get($summary, 'sla.delta_human');
        $responsible = $type === 'project' ? 'owner' : 'assignee';
        $priority = $summary['priority'] ?? null;
    @endphp

    @include('reports.pdf.record-heading', ['number' => $summary['number'] ?? null, 'subject' => $summary['title'] ?? null])

    <h2>{{ __('report_pdf.sla_result') }}</h2>
    <div class="outcome">
        <strong class="{{ $result }}">{{ __('report_pdf.result.'.$result) }}</strong>
        @if($result !== 'missing' && filled($delta))
            <span class="secondary">{{ $delta }}</span>
        @endif
    </div>

    <h2>{{ __('report_pdf.timeline') }}</h2>
    <table role="presentation" class="fields">
        <tr>
            <td><div class="label">{{ __('report_pdf.created') }}</div>{{ data_get($summary, 'created_at.display') ?: '—' }}</td>
            <td><div class="label">{{ __('report_pdf.deadline') }}</div>{{ data_get($summary, 'deadline.display') ?: '—' }}</td>
            <td><div class="label">{{ __('report_pdf.completed') }}</div>{{ data_get($summary, 'completed_at.display') ?: '—' }}</td>
        </tr>
        <tr>
            <td><div class="label">{{ __('report_pdf.status') }}</div>{{ ($summary['status'] ?? null) ?: '—' }}</td>
            <td><div class="label">{{ __('report_pdf.duration') }}</div>{{ ($summary['duration'] ?? null) ?: '—' }}</td>
            @if($type === 'ticket')
                <td><div class="label">{{ __('report_pdf.priority') }}</div>{{ $priority ? data_get(__('report_pdf.priority_value'), strtolower($priority), ucfirst($priority)) : '—' }}</td>
            @else
                <td><div class="label">{{ __('report_pdf.'.$responsible) }}</div>{{ ($summary[$responsible] ?? null) ?: '—' }}</td>
            @endif
        </tr>
    </table>

    @if($type === 'ticket')
        <h2>{{ __('report_pdf.assignment') }}</h2>
        <table role="presentation" class="fields">
            <tr>
                <td><div class="label">{{ __('report_pdf.requester') }}</div>{{ ($detail['requester'] ?? null) ?: '—' }}</td>
                <td colspan="2">
                    <div class="label">{{ __('report_pdf.assignee') }}</div>
                    {{ ($detail['assignee'] ?? $summary['assignee'] ?? null) ?: '—' }}
                </td>
            </tr>
            @if(!empty($detail['assigned']))
                <tr>
                    <td colspan="3"><div class="label">{{ __('ticket_report.assigned_team') }}</div>{{ implode(', ', $detail['assigned']) }}</td>
                </tr>
            @endif
        </table>
    @endif

    @if(filled($description))
        <h2>{{ __('report_pdf.description') }}</h2>
        <div class="description">{!! $description !!}</div>
    @endif
    @if($type === 'ticket')
        @include('reports.pdf.ticket-history', ['history' => $detail])
    @endif
@endsection
