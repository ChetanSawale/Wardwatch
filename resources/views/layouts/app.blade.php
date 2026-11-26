<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'WardWatch') — {{ __('WardWatch — sample data for the K-East pilot') }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Space+Grotesk:wght@500;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha256-p4NxAoJBhIIN+hmNHrzRCf9tD/miZyoHS5obTRR9BMY=" crossorigin="">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    @stack('styles')
</head>
<body>
<header class="site-header">
    <div class="container header-inner">
        <a class="logo" href="{{ route('home') }}">Ward<span class="dot"></span>Watch</a>
        <nav class="main-nav" aria-label="{{ __('Map') }}">
            <a href="{{ route('home') }}#map">{{ __('Map') }}</a>
            <a href="{{ route('wards.index') }}">{{ __('Wards') }}</a>
        </nav>
        <div class="header-spacer"></div>
        <div class="lang-switch" role="group" aria-label="Language">
            <a href="{{ route('lang.switch', 'en') }}" class="{{ app()->getLocale() === 'en' ? 'active' : '' }}">EN</a>
            <a href="{{ route('lang.switch', 'hi') }}" class="{{ app()->getLocale() === 'hi' ? 'active' : '' }}">हिंदी</a>
            <a href="{{ route('lang.switch', 'mr') }}" class="{{ app()->getLocale() === 'mr' ? 'active' : '' }}">मराठी</a>
        </div>
        <a class="btn btn-lime btn-sm btn-report-nav" href="{{ route('report.create') }}"><span>{{ __('Report an issue') }}</span></a>
    </div>
</header>

<main>
    @if (session('status'))
        <div class="container"><div class="flash" role="status">{{ session('status') }}</div></div>
    @endif
    @yield('content')
</main>

<footer class="site-footer">
    <div class="container">
        <span>WardWatch — {{ __('WardWatch — sample data for the K-East pilot') }}</span>
        <span>{{ __('Made for Mumbai. Every issue is public.') }}</span>
    </div>
</footer>

<div class="sticky-mobile-cta">
    <a class="btn btn-lime" href="{{ route('report.create') }}">{{ __('Report an issue') }}</a>
</div>

<button class="fab" id="chat-fab" type="button" aria-label="{{ __('WardWatch AI') }}" title="{{ __('WardWatch AI') }}">✦</button>
@include('partials.chat-panel')

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha256-20nQCchB9co0qIjJZRGuk2/Z9VM+kNiyxNV1lvTlZBo=" crossorigin=""></script>
<script src="{{ asset('js/app.js') }}" defer></script>
<script src="{{ asset('js/chat.js') }}" defer></script>
@if (file_exists(public_path('js/gemini-live.js')))
    <script src="{{ asset('js/gemini-live.js') }}" defer></script>
@endif
@stack('scripts')
</body>
</html>
