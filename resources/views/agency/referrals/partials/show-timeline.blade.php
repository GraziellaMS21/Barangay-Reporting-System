<div class="space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
        <div>
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Timeline</h3>
            <p class="text-[11px] text-slate-400 mt-0.5">Record of agency updates and correspondence</p>
        </div>
        <span class="text-[11px] text-slate-400">{{ $referral->updates->count() }} entries</span>
    </div>

    <ol class="relative border-l border-slate-200 ml-2 space-y-3.5">
        @forelse($referral->updates as $update)
            <li class="relative pl-4 text-xs">
                <span class="absolute -left-1.5 top-1 h-3 w-3 rounded-full border-2 border-white bg-blue-600 shadow-2xs"></span>

                <div class="rounded-lg bg-slate-50 p-2.5 border border-slate-100 space-y-1">
                    <div class="flex items-center justify-between gap-1 flex-wrap">
                        <strong class="text-slate-900 font-bold flex items-center gap-1.5">
                            <i class="fa-solid fa-user-circle text-slate-400 text-xs"></i>
                            <span>{{ $update->user?->name ?? 'Agency Representative' }}</span>
                        </strong>
                        <span class="text-[10px] text-slate-500">
                            {{ $update->created_at->format('M j, Y g:i A') }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2 flex-wrap text-[11px]">
                        @if($update->channel)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-blue-50 text-blue-700 border border-blue-200">
                                Channel: {{ ucfirst(str_replace('_', ' ', $update->channel)) }}
                            </span>
                        @endif
                        @if($update->visible_to_resident)
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                <i class="fa-solid fa-eye mr-1 text-[9px]"></i> Visible to resident
                            </span>
                        @else
                            <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-600 border border-slate-200">
                                <i class="fa-solid fa-lock mr-1 text-[9px]"></i> Internal only
                            </span>
                        @endif
                    </div>

                    <p class="text-slate-700 whitespace-pre-line break-words leading-relaxed pt-1 m-0">
                        {{ $update->note }}
                    </p>
                </div>
            </li>
        @empty
            <li class="pl-4 text-xs text-slate-400 italic">No updates recorded yet.</li>
        @endforelse
    </ol>
</div>
