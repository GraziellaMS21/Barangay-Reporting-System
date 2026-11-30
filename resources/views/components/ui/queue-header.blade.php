@props(['title', 'subtitle' => null])

<div class="flex flex-wrap items-center justify-between gap-3">
    <div class="page-heading">
        <h2>{{ $title }}</h2>
        @if($subtitle)<p>{{ $subtitle }}</p>@endif
    </div>
    @isset($actions)
        <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
