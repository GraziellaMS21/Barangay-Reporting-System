@props(['action' => null])

@if($action)
    <form method="GET" action="{{ $action }}" {{ $attributes->class('queue-compact-toolbar') }}>
        {{ $slot }}
    </form>
@else
    <div {{ $attributes->class('queue-compact-toolbar') }}>{{ $slot }}</div>
@endif
