@props([
    'record',
    'actionUrl',
    'agencyOptions' => [],
    'modalId' => 'sharedReferralModal',
])

@php
    $reasonCategories = \App\Services\SharedReferralService::REASON_CATEGORIES;
    $methods = \App\Services\SharedReferralService::REFERRAL_METHODS;
    $recordCode = $record->complaint_number ?? $record->blotter_number ?? $record->tracking_code ?? "#{$record->id}";
@endphp

<div id="{{ $modalId }}" class="fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 hidden">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                <i class="fa-solid fa-share text-blue-600"></i>
                <span>Refer {{ $recordCode }} to External Agency</span>
            </h3>
            <button type="button" onclick="closeSharedReferralModal('{{ $modalId }}')" class="text-slate-400 hover:text-slate-600">
                <i class="fa-solid fa-xmark text-lg"></i>
            </button>
        </div>

        @if(session('referral_warning'))
            <div class="mb-4 p-3 bg-amber-50 border border-amber-300 rounded-xl text-amber-900 text-xs space-y-2">
                <div class="font-bold flex items-center gap-1.5 text-amber-800">
                    <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                    <span>Linked Record Already Referred Warning</span>
                </div>
                <p class="text-[11px] leading-relaxed">{{ session('referral_warning') }}</p>
            </div>
        @endif

        <form action="{{ $actionUrl }}" method="POST" class="space-y-4 text-xs font-sans">
            @csrf

            @if(session('referral_warning'))
                <input type="hidden" name="confirm_override" value="1" />
            @endif

            <!-- Target Agency Selection -->
            <div>
                <label for="{{ $modalId }}_agency_name" class="block font-bold text-slate-700 mb-1">
                    Destination Agency / Forum <span class="text-red-500">*</span>
                </label>
                <select name="agency_name" id="{{ $modalId }}_agency_name" required onchange="toggleCustomAgency(this, '{{ $modalId }}_custom_agency_wrap')" class="w-full border border-slate-300 rounded-lg p-2.5 bg-white text-xs">
                    <option value="">-- Choose External Agency --</option>
                    @foreach($agencyOptions as $agencyKey => $agencyLabel)
                        <option value="{{ $agencyKey }}" @selected(old('agency_name') === $agencyKey)>
                            {{ $agencyKey }} ({{ $agencyLabel }})
                        </option>
                    @endforeach
                    <option value="custom" @selected(old('agency_name') === 'custom')>-- Other Agency (Enter Name) --</option>
                </select>
            </div>

            <div id="{{ $modalId }}_custom_agency_wrap" class="hidden">
                <label for="{{ $modalId }}_custom_agency" class="block font-bold text-slate-700 mb-1">
                    Specific Agency Name <span class="text-red-500">*</span>
                </label>
                <input type="text" id="{{ $modalId }}_custom_agency" placeholder="e.g. City Engineer's Office, DSWD Region IX" class="w-full border border-slate-300 rounded-lg p-2.5 text-xs" />
            </div>

            <!-- Reason Category -->
            <div>
                <label for="{{ $modalId }}_reason_category" class="block font-bold text-slate-700 mb-1">
                    Ground / Reason Category <span class="text-red-500">*</span>
                </label>
                <select name="reason_category" id="{{ $modalId }}_reason_category" required class="w-full border border-slate-300 rounded-lg p-2.5 bg-white text-xs">
                    @foreach($reasonCategories as $catKey => $catLabel)
                        <option value="{{ $catKey }}" @selected(old('reason_category') === $catKey)>{{ $catLabel }}</option>
                    @endforeach
                </select>
            </div>

            <!-- Detailed Explanation -->
            <div>
                <label for="{{ $modalId }}_referral_reason" class="block font-bold text-slate-700 mb-1">
                    Specific Referral Notes &amp; Legal Context <span class="text-red-500">*</span>
                </label>
                <textarea
                    name="referral_reason"
                    id="{{ $modalId }}_referral_reason"
                    rows="3"
                    required
                    minlength="5"
                    placeholder="Document specific reason why this matter is referred outside Lupon/Barangay jurisdiction..."
                    class="w-full border border-slate-300 rounded-lg p-2.5 text-xs focus:ring-2 focus:ring-blue-500"
                >{{ old('referral_reason') }}</textarea>
            </div>

            <!-- Coordination Method & Contact Person -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="{{ $modalId }}_method" class="block font-bold text-slate-700 mb-1">Endorsement Method</label>
                    <select name="method" id="{{ $modalId }}_method" class="w-full border border-slate-300 rounded-lg p-2.5 bg-white text-xs">
                        @foreach($methods as $methodKey => $methodLabel)
                            <option value="{{ $methodKey }}" @selected(old('method') === $methodKey)>{{ $methodLabel }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="{{ $modalId }}_contact_person" class="block font-bold text-slate-700 mb-1">Agency Contact Person (Optional)</label>
                    <input type="text" name="contact_person" id="{{ $modalId }}_contact_person" value="{{ old('contact_person') }}" placeholder="Officer name / desk" class="w-full border border-slate-300 rounded-lg p-2.5 text-xs" />
                </div>
            </div>

            <!-- What Information Was Shared -->
            <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl space-y-2">
                <span class="block font-bold text-slate-800">Information to be Shared with Agency:</span>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="information_shared[]" value="incident_summary" checked class="rounded text-blue-600" />
                        <span class="text-slate-700 text-[11px]">Incident Summary</span>
                    </label>
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="information_shared[]" value="contact_info" class="rounded text-blue-600" />
                        <span class="text-slate-700 text-[11px]">Party Contact Details</span>
                    </label>
                    <label class="flex items-center gap-1.5 cursor-pointer">
                        <input type="checkbox" name="information_shared[]" value="evidence_photos" class="rounded text-blue-600" />
                        <span class="text-slate-700 text-[11px]">Evidence &amp; Photos</span>
                    </label>
                </div>
            </div>

            <!-- Resident Informed -->
            <div class="p-3 bg-blue-50/60 border border-blue-200 rounded-xl space-y-2">
                <label class="flex items-center gap-2 cursor-pointer font-bold text-blue-950">
                    <input type="checkbox" name="resident_informed" value="1" id="{{ $modalId }}_resident_informed" onchange="toggleResidentInformedHow(this, '{{ $modalId }}_informed_how_wrap')" class="rounded text-blue-600" />
                    <span>Resident was informed of this external referral</span>
                </label>
                <div id="{{ $modalId }}_informed_how_wrap" class="hidden pt-1">
                    <input type="text" name="resident_informed_how" placeholder="How resident was informed (e.g. in person, phone call, endorsement slip given)" class="w-full border border-blue-200 rounded-lg p-2 text-xs bg-white" />
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                <button type="button" onclick="closeSharedReferralModal('{{ $modalId }}')" class="px-3.5 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800 cursor-pointer">
                    Cancel
                </button>
                <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-xs cursor-pointer flex items-center gap-1.5">
                    <i class="fa-solid fa-paper-plane text-[10px]"></i>
                    <span>Confirm &amp; Record Referral</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openSharedReferralModal(modalId = 'sharedReferralModal') {
        document.getElementById(modalId)?.classList.remove('hidden');
    }
    function closeSharedReferralModal(modalId = 'sharedReferralModal') {
        document.getElementById(modalId)?.classList.add('hidden');
    }
    function toggleCustomAgency(select, customWrapId) {
        const wrap = document.getElementById(customWrapId);
        const customInput = wrap?.querySelector('input');
        if (select.value === 'custom') {
            wrap?.classList.remove('hidden');
            if (customInput) {
                customInput.name = 'agency_name';
                customInput.required = true;
                select.removeAttribute('name');
            }
        } else {
            wrap?.classList.add('hidden');
            select.name = 'agency_name';
            if (customInput) {
                customInput.removeAttribute('name');
                customInput.required = false;
            }
        }
    }
    function toggleResidentInformedHow(checkbox, wrapId) {
        const wrap = document.getElementById(wrapId);
        if (checkbox.checked) {
            wrap?.classList.remove('hidden');
        } else {
            wrap?.classList.add('hidden');
        }
    }
</script>
