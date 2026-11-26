@php
    $photo = $issue->photoUrl();
    $wardName = $issue->ward->name ?? ($ward->name ?? null);
    $categoryLabel = __(ucfirst($issue->category));
@endphp
<article class="issue-card">
    <div class="thumb">
        @if ($photo)
            <img src="{{ $photo }}" alt="{{ $issue->title }}" loading="lazy">
        @else
            <div class="thumb-placeholder">{{ $categoryLabel }}</div>
        @endif
        <span class="chip">{{ $categoryLabel }}</span>
    </div>
    <div class="body">
        <h3><a href="{{ route('issues.show', $issue) }}">{{ $issue->title }}</a></h3>
        <div class="card-meta">
            <span class="ward-name">{{ $wardName ?? __('Ward') }}</span>
            @include('partials.status-pill', ['status' => $issue->status])
        </div>
        <div class="card-meta">
            <span class="days-open"><span class="n">{{ $issue->days_open }}</span><span class="t">{{ __('days open') }}</span></span>
            @if (! is_null($issue->severity))
                <span class="severity" title="{{ __('Severity') }} {{ $issue->severity }}/5">
                    @for ($i = 1; $i <= 5; $i++)
                        <span class="dot {{ $i <= $issue->severity ? 'on' : '' }}"></span>
                    @endfor
                    <span class="lbl">{{ __('Severity') }}</span>
                </span>
            @endif
        </div>
        <div class="card-foot">
            <form class="inline-form" method="POST" action="{{ route('issues.confirm', $issue) }}">
                @csrf
                <button class="btn btn-ghost btn-sm" type="submit">{{ __('I see this too') }}</button>
            </form>
            <span class="confirm-count">{{ $issue->confirmations_count ?? 0 }} {{ __('confirmed this issue') }}</span>
        </div>
    </div>
</article>
