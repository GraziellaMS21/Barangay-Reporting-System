@php
    $actions = match ($referral->status) {
        'sent' => [
            'acknowledge' => [
                'label' => 'Acknowledge Receipt',
                'icon' => 'fa-solid fa-check-double',
            ],
            'return_to_barangay' => [
                'label' => 'Return to Barangay',
                'icon' => 'fa-solid fa-rotate-left',
            ],
        ],
        'acknowledged', 'action_taken', 'in_progress', 'on_hold' => [
            'action_taken' => [
                'label' => '1. Post Update',
                'icon' => 'fa-solid fa-pen-to-square',
            ],
            'on_hold' => [
                'label' => '2. Place on Hold',
                'icon' => 'fa-solid fa-pause',
            ],
            'mark_resolved' => [
                'label' => '3. Mark Resolved',
                'icon' => 'fa-solid fa-circle-check',
            ],
            'return_to_barangay' => [
                'label' => '4. Return to Barangay',
                'icon' => 'fa-solid fa-rotate-left',
            ],
        ],
        default => [],
    };
    $previousAction = old('action_type');
    $activeAction = is_string($previousAction) && isset($actions[$previousAction]) ? $previousAction : array_key_first($actions);
@endphp

@if($actions)
    {{-- Action Stepper Toolbar (Matching assignments/show action stepper) --}}
    <div class="flex items-center gap-2 border-b border-slate-200 pb-3 flex-wrap" role="tablist" aria-label="Referral actions">
        @foreach($actions as $action => $meta)
            @php $isSelected = $activeAction === $action; @endphp
            <button type="button" 
                    role="tab" 
                    id="referral-{{ $action }}-tab" 
                    aria-controls="referral-{{ $action }}"
                    aria-selected="{{ $isSelected ? 'true' : 'false' }}" 
                    tabindex="{{ $isSelected ? 0 : -1 }}"
                    class="action-tab-btn rounded-lg px-3 py-1.5 text-xs font-bold transition flex items-center gap-1.5 {{ $isSelected ? 'bg-blue-600 text-white shadow-2xs' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}"
                    data-action-target="referral-{{ $action }}" 
                    onclick="switchActionPanel('referral-{{ $action }}', this)">
                <i class="{{ $meta['icon'] }} text-[11px]"></i>
                <span>{{ $meta['label'] }}</span>
            </button>
        @endforeach
    </div>

    @if($referral->status === 'sent')
        {{-- ACKNOWLEDGE RECEIPT PANEL --}}
        <div id="referral-acknowledge" role="tabpanel" aria-labelledby="referral-acknowledge-tab" class="action-panel space-y-3" @if($activeAction !== 'acknowledge') style="display: none;" @endif>
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                    Acknowledge Receipt
                </h3>
                <span class="text-[11px] text-slate-500">Confirm receipt of referral and assign internal handler</span>
            </div>

            <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="action_type" value="acknowledge">

                <x-ui.form-field name="agency_reference_no" label="Your Agency Case / Blotter No. (Optional)" :required="false">
                    <input type="text" id="agency_reference_no" name="agency_reference_no" value="{{ old('agency_reference_no', $referral->agency_reference_no) }}" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500" placeholder="e.g. CCPO-2026-102">
                </x-ui.form-field>

                <div class="pt-2">
                    <button type="submit" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold shadow-2xs">
                        <i class="fa-solid fa-check-double text-[10px]"></i>
                        <span>Acknowledge Receipt</span>
                    </button>
                </div>
            </form>
        </div>
    @else
        {{-- 1. POST UPDATE PANEL --}}
        <div id="referral-action_taken" role="tabpanel" aria-labelledby="referral-action_taken-tab" class="action-panel space-y-3" @if($activeAction !== 'action_taken') style="display: none;" @endif>
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-800">
                    Log progress update
                </h3>
                <span class="text-[11px] text-slate-500">Record on-site findings, department actions, or timeline updates</span>
            </div>

            <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="action_type" value="action_taken">

                <x-ui.form-field name="update_type" label="Update type" required>
                    @php
                        $updateTypes = [
                            'inspection' => 'Site Inspection',
                            'repair' => 'Repair Work',
                            'clean_up' => 'Clean-up Operation',
                            'notice' => 'Notice / Citation Issued',
                            'follow_up' => 'Follow-up / Monitoring',
                        ];
                        $isKnownType = array_key_exists(old('update_type'), $updateTypes);
                        $isCustom = old('update_type') && ! $isKnownType;
                        $defaultType = old('update_type', 'inspection');
                    @endphp
                    <select id="update_type_select" 
                            class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500" 
                            onchange="handleUpdateTypeSelection(this)">
                        @foreach($updateTypes as $val => $label)
                            <option value="{{ $val }}" @selected($defaultType === $val)>
                                {{ $label }}
                            </option>
                        @endforeach
                        <option value="custom" @selected($isCustom)>
                            Other / Type custom update...
                        </option>
                    </select>

                    <div id="custom_update_type_wrap" class="mt-2" style="{{ $isCustom ? '' : 'display: none;' }}">
                        <input type="text" 
                               id="custom_update_type_input" 
                               placeholder="Type custom update (e.g. Cleared drainage, Materials delivered)..." 
                               value="{{ $isCustom ? old('update_type') : '' }}"
                               maxlength="100"
                               class="w-full rounded-lg border border-blue-400 bg-blue-50/40 p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500"
                               oninput="syncCustomUpdate(this.value)">
                        <p class="text-[10px] text-slate-500 mt-0.5">Specify custom on-site action or department milestone</p>
                    </div>

                    <input type="hidden" id="final_update_type" name="update_type" value="{{ old('update_type', 'inspection') }}" required>
                </x-ui.form-field>

                <x-ui.form-field name="expected_completion_date" label="Expected completion date">
                    <input id="expected_completion_date" name="expected_completion_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('expected_completion_date', $referral->expected_completion_date?->format('Y-m-d')) }}" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500">
                </x-ui.form-field>

                <x-ui.form-field name="agency-progress-note" :error="$activeAction === 'action_taken' ? $errors->first('note') : null" label="Public Message / Update Summary" :required="true">
                    <textarea id="agency-progress-note" name="note" rows="2" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500" placeholder="Details of inspection, action taken, or response..." required>{{ old('note') }}</textarea>
                </x-ui.form-field>

                <div class="flex items-center gap-2 text-xs">
                    <input type="hidden" name="visible_to_resident" value="0">
                    <input type="checkbox" id="action_visible_to_resident" name="visible_to_resident" value="1" checked class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                    <label for="action_visible_to_resident" class="font-medium text-slate-700">Visible to resident on tracking page</label>
                </div>

                <x-ui.form-field name="internal_note" label="Internal note" hint="Shared with staff and agency handlers only.">
                    <textarea id="internal_note" name="internal_note" maxlength="2000" rows="2" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-blue-500 focus:ring-1 focus:ring-blue-500" placeholder="Confidential coordination details...">{{ old('internal_note') }}</textarea>
                </x-ui.form-field>

                <div class="pt-2">
                    <button type="submit" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold shadow-2xs">
                        <i class="fa-solid fa-paper-plane text-[10px]"></i>
                        <span>Post update</span>
                    </button>
                </div>
            </form>
        </div>

        {{-- 2. PLACE ON HOLD PANEL --}}
        <div id="referral-on_hold" role="tabpanel" aria-labelledby="referral-on_hold-tab" class="action-panel space-y-3" @if($activeAction !== 'on_hold') style="display: none;" @endif>
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-amber-900">
                    Place on Hold
                </h3>
                <span class="text-[11px] text-slate-500">Specify reason for operational delay or scheduling hold</span>
            </div>

            <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3">
                @csrf
                <input type="hidden" name="action_type" value="on_hold">

                <x-ui.form-field name="reason" label="Reason for Delay / Hold" :required="true">
                    <textarea id="reason" name="reason" rows="2" maxlength="1000" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500" placeholder="Why is this matter on hold..." required>{{ old('reason') }}</textarea>
                </x-ui.form-field>

                <x-ui.form-field name="expected_completion_date" label="Expected Completion Date" :required="true">
                    <input type="date" id="expected_completion_date_hold" value="{{ old('expected_completion_date', $referral->expected_completion_date?->format('Y-m-d')) }}" name="expected_completion_date" min="{{ date('Y-m-d') }}" class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs font-medium text-slate-800 focus:border-amber-500 focus:ring-1 focus:ring-amber-500" required>
                </x-ui.form-field>

                <div class="pt-2">
                    <button type="submit" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white px-4 py-2 text-xs font-semibold shadow-2xs border-0">
                        <i class="fa-solid fa-pause text-[10px]"></i>
                        <span>Place on Hold</span>
                    </button>
                </div>
            </form>
        </div>

        {{-- 3. MARK RESOLVED PANEL --}}
        <div id="referral-mark_resolved" role="tabpanel" aria-labelledby="referral-mark_resolved-tab" class="action-panel space-y-3" @if($activeAction !== 'mark_resolved') style="display: none;" @endif>
            <div class="flex items-center justify-between">
                <h3 class="text-xs font-bold uppercase tracking-wider text-emerald-900">
                    Mark resolved
                </h3>
                <span class="text-[11px] text-slate-500">Include a proof photo or explain why one is unavailable.</span>
            </div>

            <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <input type="hidden" name="action_type" value="mark_resolved">

                <x-ui.form-field name="agency-resolution-note" :error="$activeAction === 'mark_resolved' ? $errors->first('note') : null" label="Resolution note" :required="true">
                    <textarea id="agency-resolution-note" name="note" maxlength="2000" rows="3" required placeholder="Detail the resolution actions taken and outcome achieved..." class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-emerald-500 focus:ring-1 focus:ring-emerald-500">{{ old('note') }}</textarea>
                </x-ui.form-field>

                <x-ui.form-field name="proof_photo" label="Proof photo" hint="Optional photo showing completion of work.">
                    <input id="proof_photo" type="file" name="proof_photo" accept="image/*" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-emerald-100 file:text-emerald-800 hover:file:bg-emerald-200">
                </x-ui.form-field>

                <x-ui.form-field name="no_photo_reason" label="Reason if no proof photo is available">
                    <textarea id="no_photo_reason" name="no_photo_reason" maxlength="1000" rows="2" class="w-full rounded-lg border border-slate-300 p-2 text-xs">{{ old('no_photo_reason') }}</textarea>
                </x-ui.form-field>

                <div class="pt-2">
                    <button type="submit" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg bg-emerald-700 hover:bg-emerald-800 text-white px-4 py-2 text-xs font-semibold shadow-2xs border-0" onclick="return confirm('Submit this referral as resolved?')">
                        <i class="fa-solid fa-check-circle text-[10px]"></i>
                        <span>Mark resolved</span>
                    </button>
                </div>
            </form>
        </div>
    @endif

    {{-- 4. RETURN TO BARANGAY PANEL (Available for both sent and in-progress states) --}}
    <div id="referral-return_to_barangay" role="tabpanel" aria-labelledby="referral-return_to_barangay-tab" class="action-panel space-y-3" @if($activeAction !== 'return_to_barangay') style="display: none;" @endif>
        <div class="flex items-center justify-between">
            <h3 class="text-xs font-bold uppercase tracking-wider text-rose-700">
                Return to Barangay
            </h3>
            <span class="text-[11px] text-slate-500">Beyond department authority or requires rerouting</span>
        </div>

        <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3" onsubmit="return confirm('Return this referral to Barangay Calarian?');">
            @csrf
            <input type="hidden" name="action_type" value="return_to_barangay">

            <x-ui.form-field name="agency-return-note" :error="$activeAction === 'return_to_barangay' ? $errors->first('note') : null" label="Reason for Return" :required="true">
                <textarea id="agency-return-note" name="note" maxlength="1000" rows="2" required placeholder="Explain why your office is returning this referral to the barangay..." class="w-full rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:border-rose-500 focus:ring-1 focus:ring-rose-500">{{ old('note') }}</textarea>
            </x-ui.form-field>

            <div class="pt-2">
                <button type="submit" class="btn btn-outline inline-flex items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-3.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100 shadow-2xs">
                    <i class="fa-solid fa-rotate-left text-[10px]"></i>
                    <span>Return to Barangay</span>
                </button>
            </div>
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
        <div class="p-4 bg-slate-50 border border-slate-200 rounded-xl text-center text-xs text-slate-500">
            <i class="fa-solid fa-circle-check text-emerald-500 text-2xl mb-2 block"></i>
            This referral is marked as <strong>Closed ({{ ucfirst($referral->outcome ?? 'Resolved') }})</strong>.
        </div>
    @endif
@endif
