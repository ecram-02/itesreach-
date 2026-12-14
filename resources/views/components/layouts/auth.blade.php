@props([
    'title' => 'Sign in',
    'heading' => null,
])
@php
    $simTimezone = 'Africa/Blantyre';
    $simHour = now($simTimezone)->hour;
    $simGreeting = match (true) {
        $simHour < 12 => 'Good morning',
        $simHour < 17 => 'Good afternoon',
        default => 'Good evening',
    };
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#123B5D">
    <title>{{ $title }} · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2') }}" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <div class="auth-page">
        <section class="auth-visual" aria-label="About ITES Reach">
            <a href="{{ url('/') }}" class="auth-brand">
                <span class="brand-mark"><x-logo variant="mark" /></span>
                <span class="brand-copy">
                    <strong>ITES <em>Reach</em></strong>
                    <small>Intelligent outreach</small>
                </span>
            </a>

            <div class="auth-stage">
                <div class="auth-message">
                    <p class="eyebrow">ITES Outreach</p>
                    <h1>Outreach that feels <em>human.</em></h1>
                    <p>
                        Pick the companies you care about, personalise once, send from your
                        ITES mailbox and follow every reply — all in one calm place.
                    </p>
                </div>
            </div>

            <div class="auth-visual-footer">
                <span>&copy; {{ now()->year }} Information Technology &amp; Engineering Services</span>
                <span>Internal system</span>
            </div>
        </section>

        <main class="auth-form-wrap">
            <div class="auth-form-shell">
                {{ $slot }}
                <p class="auth-footnote">
                    Authorised ITES personnel only. Access and activity are recorded.<br>
                    Need help? Contact the outreach administrator.
                </p>
            </div>
        </main>
    </div>

    @include('partials.toasts')

    @livewireScripts
</body>
</html>
