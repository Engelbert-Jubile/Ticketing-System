@include('reports.pdf.record-heading', ['number' => $project['project_no'] ?? null, 'subject' => $title])

@php
    $statusLabels = [];
    foreach (\App\Support\WorkflowStatus::all() as $status) {
        $label = \App\Support\WorkflowStatus::label($status);
        foreach ([...\App\Support\WorkflowStatus::equivalents($status), \App\Support\WorkflowStatus::code($status)] as $value) {
            $statusLabels[strtolower($value)] = $label;
        }
    }
    $statusLabel = fn ($value) => filled($value) ? ($statusLabels[strtolower($value)] ?? $value) : '—';
    $optionLabel = fn ($value) => filled($value) ? __(\Illuminate\Support\Str::headline($value)) : '—';
@endphp

<h2>{{ __('report_pdf.timeline') }}</h2>
<table role="presentation" class="fields">
    <tr>
        <td>
            <div class="label">{{ __('report_pdf.status') }}</div>{{ $project['status_label'] ?? '—' }}
            @if(!empty($project['status_id']))
                <span class="secondary">{{ $project['status_id'] }}</span>
            @endif
        </td>
        <td><div class="label">{{ __('report_pdf.start') }}</div>{{ $timeline['start'] ?? '—' }}</td>
        <td><div class="label">{{ __('report_pdf.end') }}</div>{{ $timeline['end'] ?? '—' }}</td>
    </tr>
    <tr>
        <td><div class="label">{{ __('report_pdf.created') }}</div>{{ $timeline['created'] ?? '—' }}</td>
        <td colspan="2"><div class="label">{{ __('report_pdf.updated') }}</div>{{ $timeline['updated'] ?? '—' }}</td>
    </tr>
    <tr>
        <td><div class="label">{{ __('report_pdf.requester') }}</div>{{ $requester ?? '—' }}</td>
        <td colspan="2"><div class="label">{{ __('report_pdf.owner') }}</div>{{ $owner ?? '—' }}</td>
    </tr>
</table>

<h2>{{ __('report_pdf.description') }}</h2>
<div class="description">{!! $description !!}</div>

@if(!empty($pics))
    <h2>{{ __('Tim Project') }}</h2>
    <ul class="detail-list">
        @foreach($pics as $pic)
            <li>
                {{ $pic['name'] ?? '—' }}
                <span class="muted">· {{ ($pic['role_type'] ?? null) === 'agent' ? __('Agent') : 'PIC' }}</span>
                @if(!empty($pic['position']))
                    <span class="muted">· {{ $pic['position'] }}</span>
                @endif
                @if(!empty($pic['is_primary']))
                    <span class="muted">· {{ __('Utama') }}</span>
                @endif
            </li>
        @endforeach
    </ul>
@endif

@if(!empty($planning))
    <h2>{{ __('report_pdf.planning') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th>{{ __('report_pdf.subject') }}</th>
                <th style="width: 14%;">{{ __('report_pdf.week') }}</th>
                <th style="width: 17%;">{{ __('report_pdf.status') }}</th>
                <th style="width: 35%;">{{ __('report_pdf.note') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($planning as $row)
                <tr>
                    <td>{{ $row['title'] ?: '—' }}</td>
                    <td>{{ $row['week'] ?: '—' }}</td>
                    <td>{{ $statusLabel($row['status']) }}</td>
                    <td>{{ $row['note'] ?: '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if(!empty($actions))
    <h2>{{ __('report_pdf.actions') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th style="width: 37%;">{{ __('report_pdf.actions') }}</th>
                <th>Status</th>
                <th>{{ __('report_pdf.progress') }}</th>
                <th>{{ __('report_pdf.start') }}</th>
                <th>{{ __('report_pdf.end') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($actions as $action)
                <tr>
                    <td>
                        {{ $action['title'] ?? '—' }}
                        @if(!empty($action['description']))
                            <div class="secondary">{{ strip_tags($action['description']) }}</div>
                        @endif
                    </td>
                    <td>{{ $statusLabel($action['status_id'] ?? null) }}</td>
                    <td>{{ $action['progress'] !== null ? $action['progress'].'%' : '—' }}</td>
                    <td>{{ $action['start'] ?? '—' }}</td>
                    <td>{{ $action['end'] ?? '—' }}</td>
                </tr>
                @foreach($action['subactions'] as $sub)
                    <tr>
                        <td style="padding-left: 18pt;">
                            {{ $sub['title'] ?? '—' }}
                            @if(!empty($sub['description']))
                                <div class="secondary">{{ strip_tags($sub['description']) }}</div>
                            @endif
                        </td>
                        <td>{{ $statusLabel($sub['status_id'] ?? null) }}</td>
                        <td>{{ $sub['progress'] !== null ? $sub['progress'].'%' : '—' }}</td>
                        <td>{{ $sub['start'] }}</td>
                        <td>{{ $sub['end'] }}</td>
                    </tr>
                @endforeach
            @endforeach
        </tbody>
    </table>
@endif

@if(!empty($deliverables))
    <h2>{{ __('report_pdf.deliverables') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th>{{ __('report_pdf.subject') }}</th>
                <th>Status</th>
                <th>{{ __('report_pdf.completed') }}</th>
                <th>{{ __('Diverifikasi') }}</th>
                <th style="width: 32%;">{{ __('report_pdf.description') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($deliverables as $deliverable)
                <tr>
                    <td>{{ $deliverable['name'] ?? '—' }}</td>
                    <td>{{ $statusLabel($deliverable['status_id'] ?? null) }}</td>
                    <td>{{ $deliverable['completed'] ?? '—' }}</td>
                    <td>
                        {{ $deliverable['verified'] ?? '—' }}
                        @if(!empty($deliverable['verified_by_label']))
                            <div class="secondary">{{ __($deliverable['verified_by_label']) }}</div>
                        @endif
                    </td>
                    <td>{{ strip_tags($deliverable['description'] ?? '—') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if(!empty($costs))
    <h2>{{ __('Rincian Biaya') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th style="width: 35%;">{{ __('Item Biaya') }}</th>
                <th>{{ __('Kategori') }}</th>
                <th>{{ __('Estimasi') }}</th>
                <th>{{ __('report_pdf.actual_cost') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($costs as $cost)
                <tr>
                    <td>{{ $cost['item'] ?? '—' }}</td>
                    <td>{{ $cost['category'] ?? '—' }}</td>
                    <td>{{ $cost['estimated'] ?? '—' }}</td>
                    <td>{{ $cost['actual'] ?? '—' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if(!empty($risks))
    <h2>{{ __('report_pdf.risks') }}</h2>
    <table class="records">
        <thead>
            <tr>
                <th>{{ __('report_pdf.risks') }}</th>
                <th>Status</th>
                <th>{{ __('Dampak') }}</th>
                <th>{{ __('Kemungkinan') }}</th>
                <th style="width: 30%;">{{ __('Rencana Mitigasi') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach($risks as $risk)
                <tr>
                    <td>
                        {{ $risk['name'] ?? '—' }}
                        @if(!empty($risk['description']))
                            <div class="secondary">{{ strip_tags($risk['description']) }}</div>
                        @endif
                    </td>
                    <td>{{ $statusLabel($risk['status_id'] ?? null) }}</td>
                    <td>{{ $optionLabel($risk['impact'] ?? null) }}</td>
                    <td>{{ $optionLabel($risk['likelihood'] ?? null) }}</td>
                    <td>{{ strip_tags($risk['mitigation'] ?? '—') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@include('reports.pdf.attachments')
