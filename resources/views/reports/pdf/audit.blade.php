@extends('reports.pdf.layout')

@section('styles')
<style>
    .audit-entry { margin: 18pt 0 24pt; }
    .audit-value { font-family: DejaVu Sans Mono, monospace; font-size: 7.5pt; white-space: pre-wrap; overflow-wrap: break-word; word-wrap: break-word; }
    .audit-value p { margin: 0; }
</style>
@endsection

@section('content')
    @php
        $filterLabels = ['q' => 'Search term', 'group' => 'Module', 'action' => 'Action', 'actor' => 'Actor', 'request_id' => 'Request ID', 'http_status' => 'HTTP status', 'from' => 'From', 'to' => 'To', 'per_page' => 'Per page', 'actor_scope' => 'Actor type'];
        $actionLabels = [
            'page.view' => 'Page viewed', 'request.action' => 'Request submitted', 'request.rejected' => 'Request rejected',
            'request.error' => 'Request error', 'record.created' => 'Record created', 'record.updated' => 'Record updated',
            'record.deleted' => 'Record deleted', 'record.restored' => 'Record restored',
            'login.failed' => 'Sign-in failed', 'login.locked' => 'Sign-in locked', 'login.restricted' => 'Sign-in blocked by IP policy',
            'logout' => 'Signed out', 'update' => 'Settings changed',
        ];
        $thousandsSeparator = app()->getLocale() === 'id' ? '.' : ',';
    @endphp
    <p class="subtitle">{{ number_format($total, 0, '.', $thousandsSeparator) }} {{ __('activities') }} @if($filters) · {{ collect($filters)->map(fn ($value, $key) => __($filterLabels[$key] ?? $key).' = '.$value)->implode(' · ') }} @endif</p>
    @forelse($entries as $entry)
        <section class="audit-entry">
            <h2 class="record-heading">#{{ $entry['id'] }} · {{ __($entry['module']) }} · {{ __($actionLabels[$entry['action']] ?? $entry['action']) }}</h2>
            <p><strong>{{ __('Time') }}</strong> {{ $entry['display_time'] ?? $entry['created_at'] ?? '—' }} · <strong>{{ __('Source') }}</strong> {{ $entry['source'] }} @if($entry['http_status']) · HTTP {{ $entry['http_status'] }} @endif</p>
            <p><strong>{{ __('Actor') }}</strong> {{ $entry['actor']['name'] ?? __('System / Guest') }} @if($entry['actor']) #{{ $entry['actor']['id'] }} · {{ $entry['actor']['email'] }} @endif</p>
            <p><strong>{{ __('Unit / Plant') }}</strong> {{ $entry['actor']['unit'] ?? '—' }} / {{ $entry['actor']['plant'] ?? '—' }} · <strong>IP</strong> {{ $entry['ip_address'] ?? '—' }}</p>
            <p><strong>{{ __('Record / Route') }}</strong> {{ $entry['key'] ?? '—' }} · <strong>{{ __('Request ID') }}</strong> {{ $entry['request_id'] ?? '—' }}</p>
            <p><strong>{{ __('User agent') }}</strong> {{ $entry['user_agent'] ?? '—' }}</p>
            @foreach([__('Before') => $entry['old_value'], __('After') => $entry['new_value'], __('Context') => json_encode($entry['context'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRETTY_PRINT)] as $label => $value)
                @php($decoded = is_string($value) ? json_decode($value, true) : null)
                @php($display = is_array($decoded) ? json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT) : $value)
                <h3>{{ $label }}</h3>
                <div class="audit-value">
                    @foreach(explode("\n", (string) ($display ?? '—')) as $line)
                        @foreach(mb_str_split($line === '' ? ' ' : $line, 100) as $part)
                            <p>{{ $part }}</p>
                        @endforeach
                    @endforeach
                </div>
            @endforeach
        </section>
    @empty
        <p>{{ __('No audit activity matches the filters.') }}</p>
    @endforelse
@endsection
