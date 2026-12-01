@props([
    'fallback',
    'fallbackLabel' => '← Back',
    'resolved' => null,
])

@php
    $nav = $resolved ?? \App\Support\BackNavigation::resolve(request(), $fallback, $fallbackLabel);
@endphp

<a href="{{ $nav['url'] }}" {{ $attributes }}>{{ $slot->isNotEmpty() ? $slot : $nav['label'] }}</a>
