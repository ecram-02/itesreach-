@props([
    'title' => null,
    'description' => null,
    'robots' => 'noindex, nofollow',
    'image' => 'images/ites-reach-og.png',
    'type' => 'website',
    'canonical' => null,
])
@php
    $appName = config('app.name', 'ITES Reach');
    $pageTitle = $title ?: $appName;
    $fullTitle = $pageTitle === $appName ? $appName : $pageTitle.' · '.$appName;
    $pageDescription = $description ?: 'ITES Reach is the internal outreach platform for Information Technology & Engineering Services — contacts, campaigns, replies and reports in one calm place.';
    $canonicalUrl = $canonical === null ? url()->current() : $canonical;
    $imageUrl = str_starts_with($image, 'http://') || str_starts_with($image, 'https://')
        ? $image
        : asset($image);
    $imageAlt = $appName.' — outreach that feels human';
@endphp

<title>{{ $fullTitle }}</title>
<meta name="description" content="{{ $pageDescription }}">
<meta name="robots" content="{{ $robots }}">
@if ($canonicalUrl)
    <link rel="canonical" href="{{ $canonicalUrl }}">
@endif

<meta property="og:type" content="{{ $type }}">
<meta property="og:site_name" content="{{ $appName }}">
<meta property="og:title" content="{{ $fullTitle }}">
<meta property="og:description" content="{{ $pageDescription }}">
@if ($canonicalUrl)
    <meta property="og:url" content="{{ $canonicalUrl }}">
@endif
<meta property="og:image" content="{{ $imageUrl }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="{{ $imageAlt }}">

<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $fullTitle }}">
<meta name="twitter:description" content="{{ $pageDescription }}">
<meta name="twitter:image" content="{{ $imageUrl }}">
<meta name="twitter:image:alt" content="{{ $imageAlt }}">
