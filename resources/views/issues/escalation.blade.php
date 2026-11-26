@extends('layouts.app')

@section('title', __('Escalation pack') . ' — ' . $issue->title)

@section('content')
<div class="container">
    <div class="report-wrap">
        <p class="eyebrow reveal">{{ __('Escalation pack') }}</p>
        <h1 style="font-size: clamp(1.7rem, 4vw, 2.3rem); margin: 8px 0 6px;">{{ $issue->title }}</h1>
        <p class="lede" style="color: var(--muted);">
            {{ __(ucfirst($issue->category)) }} · {{ $issue->ward->name ?? __('Ward') }} · {{ $issue->location_text }} · {{ $issue->days_open }} {{ __('days open') }}
        </p>

        @if ($issue->grievance_text)
            <div class="grievance reveal" id="grievance-text">{{ $issue->grievance_text }}</div>
            <div class="action-row" style="margin-top: 20px;">
                <button class="btn btn-lime" id="copy-grievance" type="button"
                    data-label="{{ __('Copy grievance text') }}"
                    data-copied="{{ __('Copied') }}">{{ __('Copy grievance text') }}</button>
                <button class="btn btn-ghost" type="button" onclick="window.print()">{{ __('Print') }}</button>
                <a class="btn btn-ghost" href="{{ route('issues.show', $issue) }}">{{ __('Back to issue') }}</a>
            </div>
        @else
            <div class="generating-note reveal">{{ __('Grievance text is being generated — check back soon.') }}</div>
            <div class="action-row" style="margin-top: 20px;">
                <a class="btn btn-ghost" href="{{ route('issues.show', $issue) }}">{{ __('Back to issue') }}</a>
            </div>
        @endif
    </div>
</div>
@endsection
