@extends('reports.pdf.layout')

@section('styles')
<style>
    .audit-entry { margin: 18pt 0 24pt; }
    .audit-value { font-family: DejaVu Sans Mono, monospace; font-size: 7.5pt; white-space: pre-wrap; overflow-wrap: break-word; word-wrap: break-word; }
    .audit-value p { margin: 0; }
</style>
@endsection

@section('content')
    <p class="subtitle">{{ number_format($total) }} {{ __('activities') }} @if($filters) · {{ collect($filters)->map(fn ($value, $key) => ucfirst(str_replace('_', ' ', $key)).' = '.$value)->implode(' · ') }} @endif</p>
    @forelse($entries as $entry)
        <section class="audit-entry">
            <h2 class="record-heading">#{{ $entry['id'] }} · {{ $entry['module'] }} · {{ $entry['action'] }}</h2>
            <p><strong>{{ __('Time') }}</strong> {{ $entry['created_at'] ?? '—' }} · <strong>{{ __('Source') }}</strong> {{ $entry['source'] }} @if($entry['http_status']) · HTTP {{ $entry['http_status'] }} @endif</p>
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
