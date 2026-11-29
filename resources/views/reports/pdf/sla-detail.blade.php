@extends('reports.pdf.sla-layout')

@section('styles')
    <style>
        .record-heading { border-left: 3pt solid #17447b; background: #f2f5f9; padding: 8pt 11pt; }
        .record-heading .subject { color: #103260; font-size: 15pt; font-weight: bold; margin-top: 3pt; }
        .outcome { border: 0.75pt solid #c4d0de; border-left: 3pt solid #17447b; padding: 8pt 11pt; }
        .outcome strong { font-size: 13pt; }
        .fields { table-layout: fixed; }
        .fields td { width: 33.33%; padding: 7pt 9pt; border: 0.75pt solid #dce5ef; }
        .fields .label { margin-bottom: 3pt; }
        .description { border-top: 0.75pt solid #dce5ef; padding-top: 6pt; overflow-wrap: break-word; }
        .description p, .description ul, .description ol { margin: 0 0 6pt; }
        .description ul, .description ol { padding-left: 16pt; }
    </style>
@endsection

@section('content')
    @php
        $result = data_get($summary, 'sla.status', 'missing');
        $delta = data_get($summary, 'sla.delta_human');
        $responsible = $type === 'project' ? 'owner' : 'assignee';
        $priority = $summary['priority'] ?? null;
    @endphp

    <div class="record-heading">
        <div class="number">{{ ($summary['number'] ?? null) ?: '—' }}</div>
        <div class="subject">{{ ($summary['title'] ?? null) ?: '—' }}</div>
    </div>

    <h2>{{ __('sla_pdf.sla_result') }}</h2>
    <div class="outcome">
        <strong class="{{ $result }}">{{ __('sla_pdf.result.'.$result) }}</strong>
        @if($result !== 'missing' && filled($delta))
            <span class="secondary">{{ $delta }}</span>
        @endif
    </div>

    <h2>{{ __('sla_pdf.timeline') }}</h2>
    <table role="presentation" class="fields">
        <tr>
            <td><div class="label">{{ __('sla_pdf.created') }}</div>{{ data_get($summary, 'created_at.display') ?: '—' }}</td>
            <td><div class="label">{{ __('sla_pdf.deadline') }}</div>{{ data_get($summary, 'deadline.display') ?: '—' }}</td>
            <td><div class="label">{{ __('sla_pdf.completed') }}</div>{{ data_get($summary, 'completed_at.display') ?: '—' }}</td>
        </tr>
        <tr>
            <td><div class="label">{{ __('sla_pdf.status') }}</div>{{ ($summary['status'] ?? null) ?: '—' }}</td>
            <td><div class="label">{{ __('sla_pdf.duration') }}</div>{{ ($summary['duration'] ?? null) ?: '—' }}</td>
            @if($type === 'ticket')
                <td><div class="label">{{ __('sla_pdf.priority') }}</div>{{ $priority ? data_get(__('sla_pdf.priority_value'), strtolower($priority), ucfirst($priority)) : '—' }}</td>
            @else
                <td><div class="label">{{ __('sla_pdf.'.$responsible) }}</div>{{ ($summary[$responsible] ?? null) ?: '—' }}</td>
            @endif
        </tr>
    </table>

    @if($type === 'ticket')
        <h2>{{ __('sla_pdf.assignment') }}</h2>
        <table role="presentation" class="fields">
            <tr>
                <td><div class="label">{{ __('sla_pdf.requester') }}</div>{{ ($detail['requester'] ?? null) ?: '—' }}</td>
                <td colspan="2">
                    <div class="label">{{ __('sla_pdf.assignee') }}</div>
                    {{ ($detail['assignee'] ?? $summary['assignee'] ?? null) ?: '—' }}
                </td>
            </tr>
        </table>
    @endif

    @if(filled($description))
        <h2>{{ __('sla_pdf.description') }}</h2>
        <div class="description">{!! $description !!}</div>
    @endif
@endsection
