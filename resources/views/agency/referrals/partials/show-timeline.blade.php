<div class="border-b border-slate-200 pb-3 mb-4">
  <h3 class="text-sm font-bold text-slate-900">Referral Timeline</h3>
  <p class="text-xs text-slate-500">Record of agency updates and correspondence with barangay staff.</p>
</div>

<div class="space-y-4">
  @forelse($referral->updates as $update)
    <div class="p-3.5 rounded-xl border border-slate-200 bg-white text-xs space-y-1.5 shadow-sm">
      <div class="flex flex-wrap items-center justify-between gap-1 text-slate-500">
        <span class="font-semibold text-slate-800">
          <i class="fa-solid fa-user-circle mr-1 text-slate-400"></i>
          {{ $update->user?->name ?? 'Agency Representative' }}
        </span>
        <span>{{ $update->created_at->format('M d, Y h:i A') }}</span>
      </div>
      @if($update->channel)
        <div>
          <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-700">
            Channel: {{ ucfirst(str_replace('_', ' ', $update->channel)) }}
          </span>
        </div>
      @endif
      <p class="text-slate-700 whitespace-pre-line break-words">{{ $update->note }}</p>
    </div>
  @empty
    <p class="text-xs text-slate-400 italic py-4 text-center">No updates recorded yet.</p>
  @endforelse
</div>
