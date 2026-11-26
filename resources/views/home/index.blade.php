@extends('layouts.app')

@section('title', 'WardWatch')

@section('content')
<section class="hero">
    <div class="container hero-grid">
        <div class="reveal">
            <h1>{{ __('See a problem in your ward? Report it. Track it. Get it fixed.') }}</h1>
            <p class="lede">{{ __('Photograph it, pin it on the map, and watch it get fixed — in public.') }}</p>
            <div class="hero-actions">
                <a class="btn btn-lime" href="{{ route('report.create') }}">{{ __('Report an issue') }}</a>
                <a class="btn btn-ghost" href="{{ route('wards.index') }}">{{ __('Wards') }}</a>
            </div>
        </div>
        <figure class="hero-media reveal">
            <img src="{{ asset('images/seed/pothole.svg') }}" alt="{{ __('Pothole') }}">
            <figcaption>{{ __('Sample photo — K-East pilot') }}</figcaption>
        </figure>
    </div>
</section>

<div class="container">
    <div class="stats-strip reveal">
        <div class="stat">
            <div class="big-num"><span data-count-up="{{ $stats['open_count'] }}">0</span></div>
            <div class="label">{{ __('Open issues') }}</div>
        </div>
        <div class="stat">
            <div class="big-num"><span data-count-up="{{ $stats['avg_days'] }}">0</span> <span class="unit">{{ __('days open') }}</span></div>
            <div class="label">{{ __('Avg. days to resolve') }}</div>
        </div>
        <div class="stat">
            <div class="big-num"><span data-count-up="{{ $stats['resolved_this_month'] }}">0</span></div>
            <div class="label">{{ __('Resolved this month') }}</div>
        </div>
    </div>
</div>

<section class="section" id="map">
    <div class="container">
        <div class="section-head reveal">
            <h2>{{ __('Issues on the map') }}</h2>
            <p>{{ __('Tap a pin to open an issue.') }}</p>
        </div>
        <div class="map-wrap reveal">
            <div id="home-map" data-issues='@json($mapIssues)'></div>
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-head reveal">
            <h2>{{ __('Ward leaderboard') }}</h2>
            <p>{{ __('Which wards have the most open issues.') }}</p>
        </div>
        @if ($wards->isEmpty())
            <p class="hint">{{ __('No issues yet.') }}</p>
        @else
            @php $maxOpen = max(1, $wards->max('open_issues_count')); @endphp
            <ol class="leaderboard reveal">
                @foreach ($wards as $ward)
                    <li>
                        <a class="lb-row" href="{{ route('wards.show', $ward) }}">
                            <span class="lb-rank">{{ $loop->iteration }}</span>
                            <span>
                                <span class="lb-name">{{ $ward->name }}</span>
                                @if ($ward->area_name)
                                    <span class="lb-area"> · {{ $ward->area_name }}</span>
                                @endif
                                <span class="lb-bar"><span data-width="{{ round($ward->open_issues_count / $maxOpen * 100) }}"></span></span>
                            </span>
                            <span class="lb-count">{{ $ward->open_issues_count }} <small>{{ __('Open') }}</small></span>
                        </a>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="ignored-wall reveal">
            <div class="section-head">
                <h2>{{ __('Ignored wall') }}</h2>
                <p>{{ __('Open 30+ days with no fix.') }}</p>
            </div>
            @if ($ignored->isEmpty())
                <p class="ignored-empty">{{ __('No ignored issues — nothing open for 30+ days.') }}</p>
            @else
                <div class="ignored-grid">
                    @foreach ($ignored as $issue)
                        <a class="ignored-card" href="{{ route('issues.show', $issue) }}">
                            <div class="days">{{ $issue->days_open }} <small>{{ __('days open') }}</small></div>
                            <h3>{{ $issue->title }}</h3>
                            <p>{{ __(ucfirst($issue->category)) }} · {{ $issue->ward->name ?? __('Ward') }}</p>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</section>

<section class="section">
    <div class="container">
        <div class="section-head reveal">
            <h2>{{ __('Recent issues') }}</h2>
            <p>{{ __('The latest reports from across Mumbai.') }}</p>
        </div>
        @if ($recentIssues->isEmpty())
            <p class="hint">{{ __('No recent issues yet.') }}</p>
        @else
            <div class="slider reveal" data-slider>
                <button class="slider-btn prev" type="button" aria-label="Previous">‹</button>
                <div class="slider-track">
                    @foreach ($recentIssues as $issue)
                        @include('partials.issue-card', ['issue' => $issue])
                    @endforeach
                </div>
                <button class="slider-btn next" type="button" aria-label="Next">›</button>
                <div class="slider-dots"></div>
            </div>
        @endif
    </div>
</section>
@endsection
