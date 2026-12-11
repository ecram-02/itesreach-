@props([
    'variant' => 'full',
    'class' => '',
])

@if ($variant === 'mark')
    <img src="{{ asset('images/ites-reach-mark.svg') }}" alt="ITES Reach" {{ $attributes->merge(['class' => $class]) }} width="40" height="40">
@else
    <img src="{{ asset('images/ites-reach-logo.svg') }}" alt="ITES Reach" {{ $attributes->merge(['class' => $class]) }} width="224" height="46">
@endif
