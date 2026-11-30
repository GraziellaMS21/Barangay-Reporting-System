<h3 class="text-sm font-bold text-slate-900">Messages to Barangay Staff</h3>
<p class="text-xs text-slate-600">Read correspondence in <button type="button" data-open-referral-tab="referral-timeline" class="font-semibold text-blue-700 underline">Timeline</button>.</p>
@if($referral->status !== 'closed')
  <form method="POST" action="{{ route('agency.referrals.message', $referral) }}" class="space-y-3">
    @csrf
    <label for="message_body" class="block text-xs font-semibold text-slate-700">Send Note / Message to Barangay Staff</label>
    <textarea id="message_body" name="body" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="Type a message or inquiry..." required>{{ old('body') }}</textarea>
    @error('body')<p class="text-xs text-red-600" role="alert">{{ $message }}</p>@enderror
    <div class="text-right">
      <x-ui.button type="submit" variant="secondary" size="sm">
        <i class="fa-solid fa-paper-plane mr-1"></i> Send Note
      </x-ui.button>
    </div>
  </form>
@endif
