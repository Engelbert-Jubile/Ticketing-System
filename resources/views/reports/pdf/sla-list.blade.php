@extends('reports.pdf.layout')

@section('content')
    @php
        $thousandsSeparator = app()->getLocale() === 'id' ? '.' : ',';
    @endphp
    @include('reports.pdf.filters')

    <table role="presentation" class="stats">
        <tr>
            <td><div class="label">{{ __('report_pdf.total') }}</div><strong>{{ number_format($records->count(), 0, '.', $thousandsSeparator) }}</strong></td>
            @foreach(['met', 'pending', 'breached', 'missing'] as $result)
                <td><div class="label">{{ __('report_pdf.result.'.$result) }}</div><strong class="{{ $result }}">{{ number_format($counts->get($result, 0), 0, '.', $thousandsSeparator) }}</strong></td>
            @endforeach
        </tr>
    </table>

    <table class="records">
        <thead>
            <tr>
                <th style="width: 14%;">{{ __('report_pdf.number') }}</th>
                <th style="width: 22%;">{{ __('report_pdf.subject') }}</th>
                <th style="width: 10%;">
                    {{ __('report_pdf.status') }}
                    @if($type === 'ticket')
                        / {{ __('report_pdf.priority') }}
                    @endif
                </th>
                <th style="width: 16%;">{{ __('report_pdf.'.($type === 'project' ? 'owner' : 'assignee')) }}</th>
                <th style="width: 11%;">{{ __('report_pdf.deadline') }}</th>
                <th style="width: 11%;">{{ __('report_pdf.completed') }}</th>
                <th style="width: 16%;">{{ __('report_pdf.sla_result') }}</th>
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
                            <span class="secondary">{{ data_get(__('report_pdf.priority_value'), strtolower($record['priority']), ucfirst($record['priority'])) }}</span>
                        @endif
                    </td>
                    <td>{{ ($record[$type === 'project' ? 'owner' : 'assignee'] ?? null) ?: '—' }}</td>
                    <td>{{ data_get($record, 'deadline.display') ?: '—' }}</td>
                    <td>{{ data_get($record, 'completed_at.display') ?: '—' }}</td>
                    <td>
                        <strong class="{{ $result }}">{{ __('report_pdf.result.'.$result) }}</strong>
                        @if($result !== 'missing' && filled($delta))
                            <span class="secondary">{{ $delta }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty muted">{{ __('report_pdf.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
