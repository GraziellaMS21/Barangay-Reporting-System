<div class="space-y-4">
    <div class="border-b border-slate-100 pb-2">
        <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Messages to Barangay Staff</h3>
        <p class="text-[11px] text-slate-400 mt-0.5">
            Direct correspondence with barangay staff. Past messages appear in the <button type="button" data-open-referral-tab="referral-timeline" class="font-semibold text-blue-700 underline">Timeline</button>.
        </p>
    </div>

    @if($referral->status !== 'closed' && $referral->status !== 'returned_to_staff')
        <form method="POST" action="{{ route('agency.referrals.message', $referral) }}" class="rounded-xl border border-blue-200 bg-blue-50/40 p-3.5 space-y-3">
            @csrf
            <div>
                <label for="message_body" class="block text-xs font-bold text-slate-800 mb-1">
                    <i class="fa-solid fa-pen-nib text-blue-600 mr-1"></i>
                    Send Note / Message to Barangay Staff
                </label>
                <textarea id="message_body" name="body" rows="3" class="w-full rounded-lg border border-slate-300 bg-white p-2.5 text-xs text-slate-800 shadow-xs focus:border-blue-500 focus:ring-1 focus:ring-blue-500" placeholder="Type a message or inquiry for the desk staff..." required>{{ old('body') }}</textarea>
                @error('body')
                    <p class="text-xs text-red-600 mt-1" role="alert">{{ $message }}</p>
                @enderror
            </div>
            <div class="text-right">
                <button type="submit" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold shadow-2xs">
                    <i class="fa-solid fa-paper-plane text-[10px]"></i>
                    <span>Send Note</span>
                </button>
            </div>
        </form>
    @else
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-center text-xs text-slate-500">
            <i class="fa-solid fa-lock text-slate-400 text-lg mb-1 block"></i>
            Messaging is disabled because this referral is {{ $referral->status === 'returned_to_staff' ? 'returned to barangay' : 'closed' }}.
        </div>
    @endif
</div>
