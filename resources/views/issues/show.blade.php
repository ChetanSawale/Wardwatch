@extends('layouts.app')

@section('title', $issue->title)

@section('content')
<div class="container">
    <div class="issue-layout">
        <div>
            <div class="issue-photo reveal">
                @if ($issue->photoUrl())
                    <img src="{{ $issue->photoUrl() }}" alt="{{ $issue->title }}">
                @else
                    <div class="thumb-placeholder">{{ __(ucfirst($issue->category)) }} — {{ __('No photo yet') }}</div>
                @endif
            </div>

            <h1 class="issue-title">{{ $issue->title }}</h1>
            <div class="issue-meta-row">
                @include('partials.status-pill', ['status' => $issue->status])
                <span class="chip" style="position: static;">{{ __(ucfirst($issue->category)) }}</span>
                @if ($issue->community_verified)
                    <span class="badge badge-green">✓ {{ __('Community verified') }}</span>
                @endif
                @if ($issue->is_sample)
                    <span class="badge badge-grey">{{ __('Sample photo — K-East pilot') }}</span>
                @endif
            </div>

            <p class="issue-desc" id="issue-description">{{ $issue->description }}</p>
            <div class="translate-row">
                <select id="translate-lang" aria-label="{{ __('Translate') }}">
                    <option value="hi">हिंदी</option>
                    <option value="mr">मराठी</option>
                    <option value="en">English</option>
                </select>
                <button class="btn btn-ghost btn-sm" id="translate-btn" type="button"
                    data-label-translate="{{ __('Translate') }}"
                    data-label-original="{{ __('Show original') }}">{{ __('Translate') }}</button>
                <span class="inline-note" id="translate-note" data-fallback="{{ __('Translation needs the AI key') }}"></span>
            </div>

            <div class="panel" style="margin-top: 24px;">
                <h2>{{ __('Location') }}</h2>
                <p><strong>{{ $issue->location_text }}</strong>
                    @if ($issue->ward)
                        · <a href="{{ route('wards.show', $issue->ward) }}">{{ $issue->ward->name }}</a>
                    @endif
                </p>
                @if ($issue->latitude && $issue->longitude)
                    <div class="map-wrap">
                        <div id="issue-map" data-lat="{{ $issue->latitude }}" data-lng="{{ $issue->longitude }}"></div>
                    </div>
                @endif
            </div>

            <div class="panel">
                <h2>{{ __('Timeline') }}</h2>
                @php
                    $stageOrder = ['pending_review' => 0, 'ai_verified' => 1, 'acknowledged' => 2, 'in_progress' => 3, 'resolved' => 4];
                    $stage = $stageOrder[$issue->status] ?? 0;
                    $steps = [
                        ['key' => 'reported', 'title' => __('Reported'), 'sub' => $issue->reported_at ? $issue->reported_at->format('d M Y, h:i A') : null],
                        ['key' => 'ai_verified', 'title' => __('AI-verified'), 'sub' => $issue->verification && $issue->verification->checked_at ? $issue->verification->checked_at->format('d M Y, h:i A') : __('AI check pending')],
                        ['key' => 'acknowledged', 'title' => __('Acknowledged by the ward'), 'sub' => $stage < 2 ? __('Waiting for the ward to acknowledge this issue.') : null],
                        ['key' => 'in_progress', 'title' => __('In progress'), 'sub' => null],
                        ['key' => 'resolved', 'title' => __('Resolved with photo proof'), 'sub' => $issue->resolved_at ? $issue->resolved_at->format('d M Y, h:i A') : __('After-photo proof will appear here once the issue is resolved.')],
                    ];
                @endphp
                <ol class="timeline">
                    @foreach ($steps as $i => $step)
                        <li class="{{ $i < $stage ? 'done' : ($i === $stage ? 'now' : 'future') }}">
                            <span class="t-dot"></span>
                            <div class="t-title">{{ $step['title'] }}</div>
                            @if ($step['sub'])
                                <div class="t-sub">{{ $step['sub'] }}</div>
                            @endif
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>

        <aside>
            <div class="panel">
                <div class="days-open" style="margin-bottom: 8px;">
                    <span class="n" style="font-size: 2.6rem;">{{ $issue->days_open }}</span>
                    <span class="t">{{ __('days open') }}</span>
                </div>
                <p class="hint">{{ __('Community confirmations') }}: <strong>{{ $issue->confirmations_count ?? 0 }}</strong></p>
                @if (! is_null($issue->severity))
                    <p class="hint">{{ __('Severity') }}: <strong>{{ $issue->severity }}/5</strong>
                        <span class="severity" style="display: inline-flex; margin-left: 6px;">
                            @for ($i = 1; $i <= 5; $i++)
                                <span class="dot {{ $i <= $issue->severity ? 'on' : '' }}"></span>
                            @endfor
                        </span>
                    </p>
                @endif
                @if ($issue->ai_summary)
                    <p class="hint">{{ $issue->ai_summary }}</p>
                @endif
            </div>

            <div class="panel">
                <h2>{{ __('AI verification') }}</h2>
                @if ($issue->verification)
                    @if ($issue->verification->moderation_passed)
                        <span class="badge badge-green">✓ {{ __('AI verified this photo') }}</span>
                    @else
                        <span class="badge badge-amber">! {{ __('AI could not verify this photo') }}</span>
                    @endif
                    <ul class="verify-list">
                        @if ($issue->verification->category_match)
                            <li>{{ __('Category matches') }}</li>
                        @endif
                        @if ($issue->verification->is_duplicate)
                            <li class="no">{{ __('Possible duplicate') }}</li>
                        @else
                            <li>{{ __('No duplicate found') }}</li>
                        @endif
                        @if ($issue->verification->severity)
                            <li>{{ __('Severity') }}: {{ $issue->verification->severity }}/5</li>
                        @endif
                        @if ($issue->verification->moderation_reason)
                            <li>{{ $issue->verification->moderation_reason }}</li>
                        @endif
                        @if ($issue->verification->notes)
                            <li>{{ $issue->verification->notes }}</li>
                        @endif
                    </ul>
                @else
                    <span class="badge badge-grey">{{ __('AI check pending') }}</span>
                    <p class="hint" style="margin-top: 10px;">{{ __('AI check pending') }}</p>
                @endif
            </div>

            <div class="panel">
                <h2>{{ __('I see this too') }}</h2>
                <p class="hint">{{ $issue->confirmations_count ?? 0 }} {{ __('confirmed this issue') }}</p>
                <div class="action-row">
                    <form class="inline-form" method="POST" action="{{ route('issues.confirm', $issue) }}">
                        @csrf
                        <button class="btn btn-lime" type="submit">{{ __('I see this too') }}</button>
                    </form>
                    <a class="btn btn-dark" href="{{ route('issues.escalation', $issue) }}">{{ __('Get the escalation pack') }}</a>
                </div>
                <div class="action-row" style="margin-top: 10px;">
                    <form class="inline-form" method="POST" action="{{ route('issues.flag', $issue) }}" onsubmit="return confirm('{{ __('Report this photo') }}?');">
                        @csrf
                        <button class="btn btn-danger-ghost btn-sm" type="submit">{{ __('Report this photo') }}</button>
                    </form>
                </div>
            </div>
        </aside>
    </div>
</div>
@endsection
