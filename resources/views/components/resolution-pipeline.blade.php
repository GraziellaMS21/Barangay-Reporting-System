@props(['stages', 'agency' => false, 'connected' => null])
@php
    $connected = $connected ?? $agency;
@endphp

<div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-2">{{ $agency ? 'Referral Delivery & Resolution Pipeline' : 'Assignment Delivery & Resolution Pipeline' }}</div>
    <div @class(['text-xs', 'flex items-center justify-between gap-2' => $connected, 'grid grid-cols-2 gap-3 sm:grid-cols-4' => !$connected])>
        @foreach($stages as $stage)
            @if($connected && !$loop->first)
                <div class="flex-1 h-0.5 {{ $stage['done'] ? 'bg-emerald-500' : 'bg-slate-200' }}"></div>
            @endif
            <div class="flex items-center gap-2" @if($stage['current'] ?? false) aria-current="step" @endif>
                <span class="w-6 h-6 shrink-0 rounded-full flex items-center justify-center font-bold {{ ($stage['current'] ?? false) ? 'bg-blue-600 text-white' : ($stage['done'] ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600') }}">
                    @if($stage['done'] || ($connected && $loop->first))
                        <i class="fa-solid fa-check text-[10px]" aria-hidden="true"></i>
                    @else
                        {{ $loop->iteration }}
                    @endif
                </span>
                <div class="min-w-0">
                    <div class="font-bold text-slate-800">{{ $stage['label'] }}</div>
                    <div class="text-[10px] text-slate-400 break-words"><span class="{{ $stage['tone'] ?? '' }}">{{ $stage['detail'] }}</span></div>
                </div>
            </div>
        @endforeach
    </div>
</div>
