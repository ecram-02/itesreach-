@php
    $currentUser = auth()->user();
    $navigation = app(\App\Support\Navigation\NavigationService::class);
    $navigationGroups = $navigation->groupsFor($currentUser);
    $topbarData = app(\App\Support\Navigation\TopbarData::class)->for($currentUser);
    $pageLabel = $navigation->labelForCurrentRoute();
    $automationEnabled = app(\App\Services\ApplicationSettingsService::class)->boolean('automation.enabled', true);
    $seoDescription = 'ITES Reach is the internal outreach platform for Information Technology & Engineering Services. Manage contacts, campaigns, replies, repeat emails and reports in one place.';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#123B5D">
    <x-seo
        :title="$pageLabel"
        :description="$seoDescription"
        robots="noindex, nofollow"
        :canonical="false"
    />
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="preload" as="font" type="font/woff2" href="{{ Vite::asset('node_modules/@fontsource-variable/inter/files/inter-latin-wght-normal.woff2') }}" crossorigin>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body>
    <a href="#main-content" class="sr-only">Skip to content</a>

    <div class="app-shell" x-data="{ sidebarOpen: false }" x-on:keydown.escape.window="sidebarOpen = false">
        <x-sidebar :groups="$navigationGroups" :user="$currentUser" />

        <div class="main-content">
            <x-topbar
                :user="$currentUser"
                :data="$topbarData"
                :automation-enabled="$automationEnabled"
                :label="$pageLabel"
            />

            <main id="main-content" class="page-content">
                {{ $slot }}
            </main>

            <footer class="app-footer">
                <span>&copy; {{ now()->year }} <strong>Information Technology &amp; Engineering Services</strong>. All rights reserved.</span>
                <span>ITES Reach · Internal outreach platform</span>
            </footer>
        </div>
    </div>

    <div wire:loading.delay class="loading-bar" aria-hidden="true"></div>

    @include('partials.toasts')

    @livewireScripts
</body>
</html>
