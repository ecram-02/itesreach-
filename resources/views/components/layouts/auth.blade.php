@props([
    'title' => 'Sign in',
    'heading' => null,
])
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

            <div class="auth-message">
                <p class="eyebrow">ITES outreach platform</p>
                <h1>Meaningful conversations, <em>at scale.</em></h1>
                <p>
                    Plan campaigns, reach the right people and follow every response.
                    ITES Reach keeps outreach organised, measured and genuinely personal.
                </p>

                <div class="auth-features">
                    <div class="auth-feature">
                        <span class="auth-feature-icon"><x-icon name="send" :size="13" /></span>
                        Structured email campaigns through the ITES mail server
                    </div>
                    <div class="auth-feature">
                        <span class="auth-feature-icon"><x-icon name="reply" :size="13" /></span>
                        Replies tracked automatically, repeat emails stopped when people respond
                    </div>
                    <div class="auth-feature">
                        <span class="auth-feature-icon"><x-icon name="shield" :size="13" /></span>
                        Granular access, suppression safeguards and a full audit trail
                    </div>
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
