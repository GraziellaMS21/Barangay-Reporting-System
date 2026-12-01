@extends('layouts.admin')

@section('title', 'Create Formal Complaint')

@section('content')
@php
    $backNav = \App\Support\BackNavigation::resolve(request(), route('admin.complaints.index'), '← Back to Complaints Intake');
    $infoData = $infoRequest?->submitted_data ?? [];
@endphp
<div class="max-w-4xl mx-auto space-y-6">

    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex text-xs text-slate-500 mb-2" aria-label="Breadcrumb">
            <ol class="flex items-center space-x-2">
                <li><x-ui.back-link :fallback="route('admin.complaints.index')" fallback-label="← Back to Complaints Intake" :resolved="$backNav" class="hover:text-slate-800 transition-colors font-medium" /></li>
                <li><span class="text-slate-400">/</span></li>
                <li class="font-semibold text-slate-800">New Complaint Intake</li>
            </ol>
        </nav>
        <x-ui.page-header
            title="Record Citizen Complaint"
            subtitle="Intake form for walk-in residents or oral dispute complaints received directly at the Barangay Office"
        />
    </div>

    @if($sourceReport)
        <div class="bg-purple-50 border border-purple-200 rounded-xl p-4 text-sm text-purple-900 flex items-start gap-3 shadow-xs">
            <div class="w-8 h-8 rounded-full bg-purple-100 text-purple-600 flex items-center justify-center shrink-0 mt-0.5">
                <i class="fa-solid fa-link"></i>
            </div>
            <div>
                <p class="font-bold">Originating Concern Handoff</p>
                <p class="text-xs text-purple-800 mt-0.5">
                    Prefilled from Concern Report <span class="font-mono font-bold">{{ $sourceReport->tracking_code }}</span> 
                    ({{ $sourceReport->category?->name ?? 'Uncategorized' }}).
                    The formal complaint intake will link back to this concern.
                </p>
            </div>
        </div>
    @endif

    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-800 flex items-start gap-3">
        <i class="fa-solid fa-scale-balanced text-blue-600 mt-0.5 text-sm shrink-0"></i>
        <div>
            <span class="font-bold">Katarungang Pambarangay Intake Rule (LGC § 410):</span>
            Recording a complaint initiates formal dispute intake. Once recorded, staff will assess jurisdiction, residency, and statutory KP eligibility before endorsing for docketing as an official Barangay Case.
        </div>
    </div>

    <form method="POST" action="{{ route('admin.complaints.store') }}" class="space-y-6">
        @csrf
        @if($backNav['returnTo'])
            <input type="hidden" name="_return_to" value="{{ $backNav['returnTo'] }}">
        @endif

        @if($sourceReport)
            <input type="hidden" name="source" value="concern_handoff">
            <input type="hidden" name="source_report_id" value="{{ $sourceReport->id }}">
        @else
            <input type="hidden" name="source" value="walk_in">
        @endif
        @if($infoRequest)
            <input type="hidden" name="info_request_id" value="{{ $infoRequest->id }}">
        @endif

        <!-- Card 1: Complainant Information -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                <i class="fa-solid fa-user text-blue-600"></i>
                <span>Complainant Details (Aggrieved Party)</span>
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="complainant_name" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Full Legal Name <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        name="complainant_name"
                        id="complainant_name"
                        value="{{ old('complainant_name', $infoData['complainant_name'] ?? $sourceReport?->reporter_name) }}"
                        required
                        placeholder="Juan Dela Cruz"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('complainant_name')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="complainant_alias" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Alias / Known As</label>
                    <input
                        type="text"
                        name="complainant_alias"
                        id="complainant_alias"
                        value="{{ old('complainant_alias', $infoData['complainant_alias'] ?? null) }}"
                        placeholder="e.g. Johnny"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('complainant_alias')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="complainant_contact" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Contact Number <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        name="complainant_contact"
                        id="complainant_contact"
                        value="{{ old('complainant_contact', $infoData['complainant_contact'] ?? $sourceReport?->contact_number) }}"
                        required
                        placeholder="0917-123-4567"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('complainant_contact')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label for="complainant_address" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Residential Address <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        name="complainant_address"
                        id="complainant_address"
                        value="{{ old('complainant_address', $infoData['complainant_address'] ?? $sourceReport?->address) }}"
                        required
                        placeholder="House No., Street, Purok, Barangay Calarian"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('complainant_address')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="complainant_residency_claim" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Residency Status <span class="text-red-500">*</span></label>
                    <select name="complainant_residency_claim" id="complainant_residency_claim" required class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800">
                        <option value="resident" @selected(old('complainant_residency_claim', $infoData['complainant_residency_claim'] ?? 'resident') === 'resident')>Calarian Resident</option>
                        <option value="non_resident" @selected(old('complainant_residency_claim', $infoData['complainant_residency_claim'] ?? 'resident') === 'non_resident')>Non-Resident</option>
                    </select>
                    @error('complainant_residency_claim')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-ui.card>

        <!-- Card 2: Respondent Information -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                <i class="fa-solid fa-user-xmark text-blue-600"></i>
                <span>Respondent Details (Adverse Party)</span>
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="respondent_name" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Full Legal Name <span class="text-red-500">*</span></label>
                    <input
                        type="text"
                        name="respondent_name"
                        id="respondent_name"
                        value="{{ old('respondent_name', $infoData['respondent_name'] ?? null) }}"
                        required
                        placeholder="Pedro Penduko"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('respondent_name')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="respondent_alias" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Alias / Nickname</label>
                    <input
                        type="text"
                        name="respondent_alias"
                        id="respondent_alias"
                        value="{{ old('respondent_alias', $infoData['respondent_alias'] ?? null) }}"
                        placeholder="e.g. Pete"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('respondent_alias')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="respondent_contact" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Contact Number</label>
                    <input
                        type="text"
                        name="respondent_contact"
                        id="respondent_contact"
                        value="{{ old('respondent_contact', $infoData['respondent_contact'] ?? null) }}"
                        placeholder="e.g. 0918-987-6543"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('respondent_contact')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="respondent_address" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Respondent Address <span class="text-red-500">*</span></label>
                <input
                    type="text"
                    name="respondent_address"
                    id="respondent_address"
                    value="{{ old('respondent_address', $infoData['respondent_address'] ?? null) }}"
                    required
                    placeholder="Residential address or where respondent can be served notices"
                    class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                />
                @error('respondent_address')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
        </x-ui.card>

        <!-- Card 3: Dispute Narrative & 5Ws -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                <i class="fa-solid fa-file-lines text-blue-600"></i>
                <span>Grievance &amp; Dispute Facts (5Ws)</span>
            </h3>

            <div>
                <label for="what_happened" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">What Happened (Chronological Facts) <span class="text-red-500">*</span></label>
                <textarea
                    name="what_happened"
                    id="what_happened"
                    rows="4"
                    required
                    placeholder="Describe what occurred clearly and chronologically..."
                    class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                >{{ old('what_happened', $infoData['what_happened'] ?? $sourceReport?->effectiveDescription()) }}</textarea>
                @error('what_happened')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="when_happened" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">When It Happened</label>
                    <input
                        type="date"
                        name="when_happened"
                        id="when_happened"
                        value="{{ old('when_happened', $infoData['when_happened'] ?? now()->toDateString()) }}"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('when_happened')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="where_happened" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Where It Happened (Location / Purok)</label>
                    <input
                        type="text"
                        name="where_happened"
                        id="where_happened"
                        value="{{ old('where_happened', $infoData['where_happened'] ?? $sourceReport?->location_details ?? $sourceReport?->address ?? 'Barangay Calarian') }}"
                        placeholder="Specific place or landmark"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    />
                    @error('where_happened')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="rights_violated" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Rights Violated / Injury Claimed</label>
                    <textarea
                        name="rights_violated"
                        id="rights_violated"
                        rows="2"
                        placeholder="e.g. Property rights violated by encroachment, peaceful enjoyment disturbed..."
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    >{{ old('rights_violated', $infoData['rights_violated'] ?? null) }}</textarea>
                </div>

                <div>
                    <label for="relief_requested" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Relief / Remedy Requested</label>
                    <textarea
                        name="relief_requested"
                        id="relief_requested"
                        rows="2"
                        placeholder="e.g. Remove fence from complainant's boundary, pay damages of 5,000 PHP..."
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                    >{{ old('relief_requested', $infoData['relief_requested'] ?? null) }}</textarea>
                </div>
            </div>

            <div>
                <label for="case_type_suggestion" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Suggested Classification</label>
                <select name="case_type_suggestion" id="case_type_suggestion" class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800">
                    <option value="">Select Suggested Classification (optional)</option>
                    @foreach($caseTypes as $type)
                        <option value="{{ $type->name }}" @selected(old('case_type_suggestion') === $type->name)>{{ $type->name }}</option>
                    @endforeach
                </select>
            </div>
        </x-ui.card>

        <!-- Form Actions -->
        <div class="flex items-center justify-end gap-3 pt-2">
            <x-ui.back-link :fallback="route('admin.complaints.index')" fallback-label="← Back to Complaints Intake" :resolved="$backNav" class="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition-colors">
                Cancel
            </x-ui.back-link>
            <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors shadow-sm inline-flex items-center gap-1.5">
                <i class="fa-solid fa-check"></i>
                <span>Submit Complaint Intake</span>
            </button>
        </div>
    </form>

</div>
@endsection
