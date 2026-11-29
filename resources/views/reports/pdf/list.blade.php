@extends('reports.pdf.layout')

@section('content')
    @php
        $thousandsSeparator = app()->getLocale() === 'id' ? '.' : ',';
    @endphp
    @include('reports.pdf.filters', ['filters' => $meta['filters'] ?? []])

    <table role="presentation" class="stats">
        <tr>
            <td>
                <div class="label">{{ __('report_pdf.total') }}</div>
                <strong>{{ number_format(count($rows), 0, '.', $thousandsSeparator) }}</strong>
            </td>
        </tr>
    </table>

    <table class="records">
        <thead>
            <tr>
                @foreach($columns as $column)
                    <th style="width: {{ $column['width'] ?? 100 / count($columns) }}%;">{{ $column['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($columns as $index => $column)
                        <td @class(['number' => $column['reference'] ?? false])>{{ $row[$index] ?? '—' }}</td>
                    @endforeach
                </tr>
            @empty
                <tr><td colspan="{{ count($columns) }}" class="empty muted">{{ __('report_pdf.empty') }}</td></tr>
            @endforelse
        </tbody>
    </table>
@endsection
