@props(['label' => null])

<div class="table-wrap">
    <table {{ $attributes->class('data-table data-table-cards w-full text-left') }} @if($label) aria-label="{{ $label }}" @endif>
        @isset($header)
            <thead>{{ $header }}</thead>
            <tbody>{{ $slot }}</tbody>
        @else
            {{ $slot }}
        @endisset
    </table>
</div>
