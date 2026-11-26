@extends('layouts.app')

@section('title', __('All wards'))

@section('content')
<section class="section">
    <div class="container">
        <div class="section-head reveal">
            <p class="eyebrow">{{ __('Wards') }}</p>
            <h2>{{ __('All wards') }}</h2>
            <p>{{ __('Ranked by open issues.') }}</p>
        </div>
        @if ($wards->isEmpty())
            <p class="hint">{{ __('No issues yet.') }}</p>
        @else
            <div class="ward-grid reveal">
                @foreach ($wards as $ward)
                    <a class="ward-card" href="{{ route('wards.show', $ward) }}">
                        <h3>{{ $ward->name }}</h3>
                        @if ($ward->area_name)
                            <p class="area">{{ $ward->area_name }}</p>
                        @endif
                        <div class="ward-stats">
                            <div><div class="n">{{ $ward->open_issues_count }}</div><div class="l">{{ __('Open issues') }}</div></div>
                            <div><div class="n">{{ $ward->avg_resolution_days !== null ? number_format((float) $ward->avg_resolution_days, 1) : '—' }}</div><div class="l">{{ __('Avg. days') }}</div></div>
                            <div><div class="n">{{ $ward->resolution_rate !== null ? number_format((float) $ward->resolution_rate, 0) . '%' : '—' }}</div><div class="l">{{ __('Resolution rate') }}</div></div>
                        </div>
                        <span class="btn btn-ghost btn-sm">{{ __('View ward') }}</span>
                    </a>
                @endforeach
            </div>
        @endif
    </div>
</section>
@endsection
