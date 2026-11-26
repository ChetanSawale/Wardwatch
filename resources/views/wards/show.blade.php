@extends('layouts.app')

@section('title', $ward->name)

@section('content')
<section class="section">
    <div class="container">
        <a href="{{ route('wards.index') }}" class="btn btn-ghost btn-sm">← {{ __('Back to all wards') }}</a>

        <div class="section-head reveal" style="margin-top: 20px;">
            <p class="eyebrow">{{ __('Ward') }} {{ $ward->code }}</p>
            <h2>{{ $ward->name }}</h2>
            @if ($ward->area_name)
                <p>{{ $ward->area_name }}</p>
            @endif
        </div>

        <div class="stat-grid reveal">
            <div class="stat"><div class="big-num"><span data-count-up="{{ $stats['open_count'] }}">0</span></div><div class="label">{{ __('Open issues') }}</div></div>
            <div class="stat"><div class="big-num"><span data-count-up="{{ $stats['resolved_count'] }}">0</span></div><div class="label">{{ __('Resolved') }}</div></div>
            <div class="stat"><div class="big-num">{{ $stats['avg_days'] !== null ? number_format((float) $stats['avg_days'], 1) : '—' }}</div><div class="label">{{ __('Avg. days to resolve') }}</div></div>
            <div class="stat"><div class="big-num">{{ $stats['resolution_rate'] !== null ? number_format((float) $stats['resolution_rate'], 0) . '%' : '—' }}</div><div class="label">{{ __('Resolution rate') }}</div></div>
            <div class="stat"><div class="big-num"><span data-count-up="{{ $stats['ignored_count'] }}">0</span></div><div class="label">{{ __('Ignored wall') }}</div></div>
        </div>

        <div class="panel reveal">
            <h2>{{ __('Responsible people') }} <span class="badge badge-amber">{{ __('Not verified yet — placeholder') }}</span></h2>
            <div class="unverified-box">
                <p><strong>{{ __('Corporator') }}:</strong> {{ $responsible['corporator'] ?? __('Not verified yet — placeholder') }}</p>
                <p><strong>{{ __('Ward officer') }}:</strong> {{ $responsible['ward_officer'] ?? __('Not verified yet — placeholder') }}</p>
                <p style="margin-bottom: 0;">{{ __('These names are not verified. Do not treat them as real officials.') }}</p>
            </div>
        </div>

        <div class="panel reveal">
            <h2>{{ __('Latest weekly report') }}</h2>
            @if ($weeklyReport)
                <table class="report-table">
                    <tr><th>{{ __('Week starting') }}</th><td>{{ $weeklyReport->week_start ? $weeklyReport->week_start->format('d M Y') : '—' }}</td></tr>
                    <tr><th>{{ __('Open issues') }}</th><td>{{ $weeklyReport->open_count }}</td></tr>
                    <tr><th>{{ __('Resolve this week') }}</th><td>{{ $weeklyReport->resolved_count }}</td></tr>
                    <tr><th>{{ __('Avg. days to resolve') }}</th><td>{{ $weeklyReport->avg_days !== null ? number_format((float) $weeklyReport->avg_days, 1) : '—' }}</td></tr>
                </table>
                <div class="action-row" style="margin-top: 14px;">
                    <a class="btn btn-ghost btn-sm" href="{{ route('wards.weekly-report', $ward) }}">{{ __('Weekly report') }}</a>
                </div>
            @else
                <p class="hint">{{ __('No weekly report yet.') }}</p>
            @endif
        </div>

        <div class="section-head reveal">
            <h2>{{ __('Issues in this ward') }}</h2>
        </div>
        @if ($issues->isEmpty())
            <p class="hint">{{ __('No issues yet.') }}</p>
        @else
            <div class="issue-list reveal">
                @foreach ($issues as $issue)
                    @include('partials.issue-card', ['issue' => $issue, 'ward' => $ward])
                @endforeach
            </div>
            <div class="pagination">
                {{ $issues->links() }}
            </div>
        @endif
    </div>
</section>
@endsection
