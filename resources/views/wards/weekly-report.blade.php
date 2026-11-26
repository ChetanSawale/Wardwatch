@extends('layouts.app')

@section('title', __('Weekly report') . ' — ' . $ward->name)

@section('content')
<section class="section">
    <div class="container">
        <a href="{{ route('wards.show', $ward) }}" class="btn btn-ghost btn-sm">← {{ __('Back to all wards') }}</a>

        <div class="section-head reveal" style="margin-top: 20px;">
            <p class="eyebrow">{{ __('Weekly report') }} · {{ $ward->name }}</p>
            <h2>{{ __('Week starting') }} {{ $report->week_start ? $report->week_start->format('d M Y') : '—' }}</h2>
        </div>

        <div class="stat-grid reveal">
            <div class="stat"><div class="big-num"><span data-count-up="{{ $report->open_count }}">0</span></div><div class="label">{{ __('Open issues') }}</div></div>
            <div class="stat"><div class="big-num"><span data-count-up="{{ $report->resolved_count }}">0</span></div><div class="label">{{ __('Resolve this week') }}</div></div>
            <div class="stat"><div class="big-num">{{ $report->avg_days !== null ? number_format((float) $report->avg_days, 1) : '—' }}</div><div class="label">{{ __('Avg. days to resolve') }}</div></div>
        </div>

        <div class="panel reveal">
            <h2>{{ __('Oldest ignored issues') }}</h2>
            @php
                $ignored = [];
                if (! empty($report->oldest_ignored_json)) {
                    $decoded = json_decode($report->oldest_ignored_json, true);
                    if (is_array($decoded)) $ignored = $decoded;
                }
            @endphp
            @if (empty($ignored))
                <p class="hint">{{ __('No ignored issues this week.') }}</p>
            @else
                <table class="report-table">
                    <thead>
                        <tr><th>{{ __('Description') }}</th><th>{{ __('Category') }}</th><th>{{ __('days open') }}</th><th></th></tr>
                    </thead>
                    <tbody>
                        @foreach ($ignored as $item)
                            <tr>
                                <td>{{ $item['title'] ?? '—' }}</td>
                                <td>{{ isset($item['category']) ? __(ucfirst($item['category'])) : '—' }}</td>
                                <td><strong>{{ $item['days_open'] ?? '—' }}</strong></td>
                                <td>
                                    @if (! empty($item['id']))
                                        <a href="{{ route('issues.show', $item['id']) }}">{{ __('View issue') }}</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
</section>
@endsection
