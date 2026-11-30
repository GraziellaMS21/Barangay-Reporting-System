@php
    $actions = match ($referral->status) {
        'sent' => ['acknowledge' => 'Acknowledge', 'return_to_barangay' => 'Return to Barangay'],
        'acknowledged', 'action_taken', 'on_hold' => [
            'action_taken' => 'Post Update',
            'on_hold' => 'Place on Hold',
            'mark_resolved' => 'Mark Resolved',
            'return_to_barangay' => 'Return to Barangay',
        ],
        default => [],
    };
    $previousAction = old('action_type');
    $activeAction = is_string($previousAction) && isset($actions[$previousAction]) ? $previousAction : array_key_first($actions);
@endphp

@if($actions)
    <div class="flex flex-wrap gap-2" role="tablist" aria-label="Referral actions">
        @foreach($actions as $action => $label)
            <button type="button" role="tab" id="referral-{{ $action }}-tab" aria-controls="referral-{{ $action }}"
                    aria-selected="{{ $activeAction === $action ? 'true' : 'false' }}" tabindex="{{ $activeAction === $action ? 0 : -1 }}"
                    class="min-h-9 rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-700 aria-selected:bg-blue-600 aria-selected:text-white">
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if($referral->status === 'sent')
<div id="referral-acknowledge" role="tabpanel" aria-labelledby="referral-acknowledge-tab" @if($activeAction !== 'acknowledge') hidden @endif>
    <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3">
      @csrf
      <input type="hidden" name="action_type" value="acknowledge">
      <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Acknowledge Receipt</h4>
      <p class="text-xs text-slate-600">Acknowledge that your department has received this referral and assign handler.</p>

      <x-ui.form-field name="agency_reference_no" label="Your Agency Case / Blotter No. (Optional)" :required="false">
        <input type="text" id="agency_reference_no" name="agency_reference_no" value="{{ old('agency_reference_no') }}" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="e.g. CCPO-2026-102">
      </x-ui.form-field>

      <x-ui.button type="submit" variant="primary" class="w-full justify-center">
        <i class="fa-solid fa-check-double mr-1.5"></i> Acknowledge Receipt
      </x-ui.button>
    </form>
</div>
    @else
<div id="referral-action_taken" role="tabpanel" aria-labelledby="referral-action_taken-tab" @if($activeAction !== 'action_taken') hidden @endif>
    <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3">
      @csrf
      <input type="hidden" name="action_type" value="action_taken">
      <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Log Progress Update</h4>

      <x-ui.form-field name="agency-progress-note" :error="$activeAction === 'action_taken' ? $errors->first('note') : null" label="Public Message / Update Summary" :required="true">
        <textarea id="agency-progress-note" name="note" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="Details of inspection or response..." required>{{ old('note') }}</textarea>
      </x-ui.form-field>

      <div class="flex items-center gap-2 text-xs">
        <input type="hidden" name="visible_to_resident" value="0">
        <input type="checkbox" id="action_visible_to_resident" name="visible_to_resident" value="1" checked class="rounded border-slate-300 text-blue-600">
        <label for="action_visible_to_resident" class="font-medium text-slate-700">Visible to resident on tracking page</label>
      </div>

      <x-ui.form-field name="internal_note" label="Internal Note (Staff & Agency only)" :required="false">
        <textarea id="internal_note" name="internal_note" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="Confidential coordination details...">{{ old('internal_note') }}</textarea>
      </x-ui.form-field>

      <x-ui.button type="submit" variant="primary" class="w-full justify-center">
        <i class="fa-solid fa-shield-halved mr-1.5"></i> Log Progress Update
      </x-ui.button>
    </form>
</div>
<div id="referral-on_hold" role="tabpanel" aria-labelledby="referral-on_hold-tab" @if($activeAction !== 'on_hold') hidden @endif>
    <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3">
      @csrf
      <input type="hidden" name="action_type" value="on_hold">
      <x-ui.form-field name="reason" label="Reason for Delay / Hold" :required="true">
        <textarea id="reason" name="reason" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="Why is this matter on hold..." required>{{ old('reason') }}</textarea>
      </x-ui.form-field>

      <x-ui.form-field name="expected_completion_date" label="Expected Completion Date" :required="true">
        <input type="date" id="expected_completion_date" value="{{ old('expected_completion_date') }}" name="expected_completion_date" min="{{ date('Y-m-d') }}" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" required>
      </x-ui.form-field>

      <x-ui.button type="submit" variant="amber" class="w-full justify-center">
        <i class="fa-solid fa-pause mr-1.5"></i> Place on Hold
      </x-ui.button>
    </form>
</div>
<div id="referral-mark_resolved" role="tabpanel" aria-labelledby="referral-mark_resolved-tab" @if($activeAction !== 'mark_resolved') hidden @endif>
    <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" enctype="multipart/form-data" class="space-y-3">
      @csrf
      <input type="hidden" name="action_type" value="mark_resolved">
      <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-700">Mark Resolved</h4>

      <x-ui.form-field name="agency-resolution-note" :error="$activeAction === 'mark_resolved' ? $errors->first('note') : null" label="Resolution Note" :required="true">
        <textarea id="agency-resolution-note" name="note" rows="2" class="w-full rounded-lg border-emerald-300 text-xs shadow-sm" placeholder="Detail the actions taken to fix or resolve this concern..." required>{{ old('note') }}</textarea>
      </x-ui.form-field>

      <x-ui.form-field name="proof_photo" label="Proof of Completion (Optional Photo)" :required="false">
        <input type="file" name="proof_photo" accept="image/*" class="w-full rounded-lg border-slate-300 text-xs bg-slate-50 p-1">
      </x-ui.form-field>

      <x-ui.button type="submit" variant="primary" class="w-full justify-center" onclick="return confirm('Submit this referral as resolved?')">
        <i class="fa-solid fa-circle-check mr-1.5"></i> Mark Resolved
      </x-ui.button>
    </form>
</div>
    @endif

<div id="referral-return_to_barangay" role="tabpanel" aria-labelledby="referral-return_to_barangay-tab" @if($activeAction !== 'return_to_barangay') hidden @endif>
    <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3" onsubmit="return confirm('Return this referral to Barangay Calarian?');">
      @csrf
      <input type="hidden" name="action_type" value="return_to_barangay">
      <h4 class="text-xs font-bold uppercase tracking-wider text-rose-700">Return to Barangay</h4>
      <p class="text-xs text-slate-600">If this matter is beyond agency authority or requires rerouting, return with a required reason.</p>

      <x-ui.form-field name="agency-return-note" :error="$activeAction === 'return_to_barangay' ? $errors->first('note') : null" label="Reason for Return" :required="true">
        <textarea id="agency-return-note" name="note" rows="2" class="w-full rounded-lg border-rose-300 text-xs shadow-sm" placeholder="Explain why your office is returning this referral..." required>{{ old('note') }}</textarea>
      </x-ui.form-field>

      <x-ui.button type="submit" variant="danger" class="w-full justify-center">
        <i class="fa-solid fa-arrow-rotate-left mr-1.5"></i> Return to Barangay
      </x-ui.button>
    </form>
</div>
@else
@if($referral->status === 'returned_to_staff')
  <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-center text-xs text-amber-900">
    <i class="fa-solid fa-arrow-rotate-left text-amber-600 text-2xl mb-2 block"></i>
    <span class="font-bold">Returned to Barangay</span>
    <p class="text-[11px] text-amber-800 mt-1 mb-0">{{ $referral->returned_reason }}</p>
    <p class="text-[10px] text-slate-400 mt-2 mb-0 italic">This referral is read-only.</p>
  </div>

@else
  <div class="p-4 bg-slate-50 rounded-xl text-center text-xs text-slate-500">
    <i class="fa-solid fa-circle-check text-emerald-500 text-2xl mb-2 block"></i>
    This referral is marked as <strong>Closed ({{ ucfirst($referral->outcome ?? 'Resolved') }})</strong>.
  </div>
@endif
@endif
