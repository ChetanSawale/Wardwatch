@extends('layouts.app')

@section('title', __('Report an issue'))

@section('content')
<div class="container">
    <div class="report-wrap">
        <h1 style="font-size: clamp(1.7rem, 4vw, 2.3rem);">{{ __('Report an issue') }}</h1>

        <div class="progress" id="report-progress" aria-hidden="true">
            <span class="step-dot on"></span>
            <span class="step-dot"></span>
            <span class="step-dot"></span>
        </div>

        <form id="report-form" method="POST" action="{{ route('report.store') }}" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="latitude" id="latitude" value="{{ old('latitude') }}">
            <input type="hidden" name="longitude" id="longitude" value="{{ old('longitude') }}">

            {{-- Step 1: photo --}}
            <div class="form-step active" data-label="{{ __('Step 1 of 3 — Photo') }}">
                <p class="step-label">{{ __('Step 1 of 3 — Photo') }}</p>
                <div class="field">
                    <label for="photo">{{ __('Take or upload a photo') }} <span class="req">*</span></label>
                    <div class="photo-drop">
                        <p class="hint">{{ __('Photo (required, max 5 MB)') }}</p>
                        <input type="file" id="photo" name="photo" accept="image/*" capture="environment" required
                            data-required-msg="{{ __('Photo (required, max 5 MB)') }}">
                        <div class="photo-preview" id="photo-preview" hidden>
                            <img src="" alt="{{ __('No photo yet') }}">
                        </div>
                    </div>
                    @error('photo')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="step-nav">
                    <span></span>
                    <button class="btn btn-lime" type="button" data-next>{{ __('Next') }}</button>
                </div>
            </div>

            {{-- Step 2: what & where --}}
            <div class="form-step" data-label="{{ __('Step 2 of 3 — What & where') }}">
                <p class="step-label">{{ __('Step 2 of 3 — What & where') }}</p>
                <div class="field">
                    <label for="category">{{ __('What is the problem?') }} <span class="req">*</span></label>
                    <select id="category" name="category" required>
                        <option value="">{{ __('What is the problem?') }}</option>
                        @foreach ($categories as $category)
                            <option value="{{ $category }}" {{ old('category') === $category ? 'selected' : '' }}>{{ __(ucfirst($category)) }}</option>
                        @endforeach
                    </select>
                    @error('category')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="ward_id">{{ __('Which ward?') }} <span class="req">*</span></label>
                    <select id="ward_id" name="ward_id" required>
                        <option value="">{{ __('Which ward?') }}</option>
                        @foreach ($wards as $ward)
                            <option value="{{ $ward->id }}" {{ (string) old('ward_id') === (string) $ward->id ? 'selected' : '' }}>{{ $ward->name }}{{ $ward->area_name ? ' — ' . $ward->area_name : '' }}</option>
                        @endforeach
                    </select>
                    @error('ward_id')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="location_text">{{ __('Where is it?') }} <span class="req">*</span></label>
                    <input type="text" id="location_text" name="location_text" value="{{ old('location_text') }}" required maxlength="255" placeholder="e.g. Andheri East, near Chakala metro station">
                    @error('location_text')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label for="description">{{ __('Describe it in a few words (max 280 characters)') }} <span class="req">*</span></label>
                    <textarea id="description" name="description" required maxlength="280">{{ old('description') }}</textarea>
                    <p class="char-count"><span id="desc-count" data-suffix="{{ __('characters left') }}"></span></p>
                    @error('description')<p class="error">{{ $message }}</p>@enderror
                </div>
                <div class="field">
                    <label>{{ __('Tap the map to drop a pin (optional)') }}</label>
                    <div class="map-wrap">
                        <div id="report-map"></div>
                    </div>
                </div>
                <div class="step-nav">
                    <button class="btn btn-ghost" type="button" data-prev>{{ __('Back') }}</button>
                    <button class="btn btn-lime" type="button" data-next data-review>{{ __('Next') }}</button>
                </div>
            </div>

            {{-- Step 3: review --}}
            <div class="form-step" data-label="{{ __('Step 3 of 3 — Review') }}">
                <p class="step-label">{{ __('Step 3 of 3 — Review') }}</p>
                <dl class="review-box">
                    <div><dt>{{ __('Take or upload a photo') }}</dt><dd><img id="review-photo" src="" alt="" hidden></dd></div>
                    <div><dt>{{ __('What is the problem?') }}</dt><dd id="review-category">—</dd></div>
                    <div><dt>{{ __('Which ward?') }}</dt><dd id="review-ward">—</dd></div>
                    <div><dt>{{ __('Where is it?') }}</dt><dd id="review-location">—</dd></div>
                    <div><dt>{{ __('Description') }}</dt><dd id="review-description">—</dd></div>
                    <div><dt>{{ __('Location') }}</dt><dd id="review-pin">—</dd></div>
                </dl>
                <div class="step-nav">
                    <button class="btn btn-ghost" type="button" data-prev>{{ __('Back') }}</button>
                    <button class="btn btn-lime" type="submit">{{ __('Submit report') }}</button>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection
