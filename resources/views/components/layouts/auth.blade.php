@props([
    'title' => 'Sign in',
])
@php
    $authTitle = match (true) {
        request()->routeIs('login') => 'Sign in',
        request()->routeIs('password.request') => 'Reset your password',
        request()->routeIs('password.reset') => 'Choose a new password',
        default => $title,
    };
    $authDescription = match (true) {
        request()->routeIs('login') => 'Sign in to ITES Reach, the internal outreach platform for Information Technology & Engineering Services. Manage contacts, campaigns, replies, repeat emails and reports in one place.',
        request()->routeIs('password.request') => 'Reset the password for your ITES Reach account. Enter your ITES email address and we will send you a secure reset link.',
        request()->routeIs('password.reset') => 'Choose a new password for your ITES Reach account.',
        default => 'ITES Reach is the internal outreach platform for Information Technology & Engineering Services.',
    };
    $authRobots = request()->routeIs('login') ? 'index, follow' : 'noindex, nofollow';
    $authCanonical = request()->routeIs('login') ? route('login') : false;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#123B5D">
    <x-seo
        :title="$authTitle"
        :description="$authDescription"
        :robots="$authRobots"
        :canonical="$authCanonical"
    />
    @if (request()->routeIs('login'))
        <script type="application/ld+json">
            {!! json_encode([
                '@context' => 'https://schema.org',
                '@type' => 'SoftwareApplication',
                'name' => config('app.name', 'ITES Reach'),
                'applicationCategory' => 'BusinessApplication',
                'operatingSystem' => 'Web',
                'description' => 'ITES Reach is the internal outreach platform for Information Technology & Engineering Services. It brings contacts, campaigns, replies, repeat emails and reports together in one place.',
                'url' => route('login'),
                'inLanguage' => 'en',
                'publisher' => [
                    '@type' => 'Organization',
                    'name' => 'Information Technology & Engineering Services',
                    'logo' => asset('images/ites-reach-mark.svg'),
                ],
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
        </script>
    @endif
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
