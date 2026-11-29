@extends('reports.pdf.sla-layout')

@section('styles')
    <style>
        .filters { table-layout: fixed; margin-bottom: 10pt; background: #f2f5f9; }
        .filters td { width: 33.33%; padding: 6pt 9pt; border-right: 0.75pt solid #dce5ef; }
        .stats { table-layout: fixed; margin-bottom: 15pt; border-bottom: 0.75pt solid #c4d0de; }
        .stats td { width: 20%; padding: 5pt 9pt 7pt; }
        .stats strong { font-size: 16pt; }
        .records { table-layout: fixed; font-size: 8.25pt; }
        .records thead { display: table-header-group; }
        .records th { padding: 7pt 6pt; background: #153760; color: #fff; font-size: 8pt; }
        .records td { padding: 6pt; border-bottom: 0.6pt solid #dbe3ed; }
        .records tbody tr:nth-child(even) { background: #f4f7fb; }
        .records .empty { text-align: center; padding: 18pt; }
    </style>
@endsection

@section('content')
    @php
        $thousandsSeparator = app()->getLocale() === 'id' ? '.' : ',';
    @endphp
    <table role="presentation" class="filters">
        <tr>
            @foreach($filters as $label => $value)
                <td><div class="label">{{ $label }}</div>{{ $value }}</td>
            @endforeach
        </tr>
    </table>

    <table role="presentation" class="stats">
        <tr>
            <td><div class="label">{{ __('sla_pdf.total') }}</div><strong>{{ number_format($records->count(), 0, '.', $thousandsSeparator) }}</strong></td>
            @foreach(['met', 'pending', 'breached', 'missing'] as $result)
                <td><div class="label">{{ __('sla_pdf.result.'.$result) }}</div><strong class="{{ $result }}">{{ number_format($counts->get($result, 0), 0, '.', $thousandsSeparator) }}</strong></td>
            @endforeach
        </tr>
    </table>

    <table class="records">
        <thead>
            <tr>
                <th style="width: 14%;">{{ __('sla_pdf.number') }}</th>
                <th style="width: 22%;">{{ __('sla_pdf.subject') }}</th>
                <th style="width: 10%;">
                    {{ __('sla_pdf.status') }}
                    @if($type === 'ticket')
                        / {{ __('sla_pdf.priority') }}
                    @endif
                </th>
                <th style="width: 16%;">{{ __('sla_pdf.'.($type === 'project' ? 'owner' : 'assignee')) }}</th>
                <th style="width: 11%;">{{ __('sla_pdf.deadline') }}</th>
                <th style="width: 11%;">{{ __('sla_pdf.completed') }}</th>
                <th style="width: 16%;">{{ __('sla_pdf.sla_result') }}</th>
            </tr>
        </thead>
        <tbody>
            @forelse($records as $record)
                @php
                    $result = data_get($record, 'sla.status', 'missing');
                    $delta = data_get($record, 'sla.delta_human');
                @endphp
                <tr>
                    <td class="number">{{ $record['number'] ?: '—' }}</td>
                    <td>{{ $record['title'] ?: '—' }}</td>
                    <td>
                        {{ $record['status'] ?: '—' }}
                        @if($type === 'ticket' && !empty($record['priority']))
                            <span class="secondary">{{ data_get(__('sla_pdf.priority_value'), strtolower($record['priority']), ucfirst($record['priority'])) }}</span>
                        @endif
                    </td>
                    <td>{{ ($record[$type === 'project' ? 'owner' : 'assignee'] ?? null) ?: '—' }}</td>
                    <td>{{ data_get($record, 'deadline.display') ?: '—' }}</td>
                    <td>{{ data_get($record, 'completed_at.display') ?: '—' }}</td>
                    <td>
                        <strong class="{{ $result }}">{{ __('sla_pdf.result.'.$result) }}</strong>
                        @if($result !== 'missing' && filled($delta))
                            <span class="secondary">{{ $delta }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty muted">{{ __('sla_pdf.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
