@extends('layouts.admin')

@section('title', 'Record Blotter Entry')

@section('content')
@php
    $backNav = \App\Support\BackNavigation::resolve(request(), route('admin.blotter.index'), '← Back to Blotter Registry');
    $infoData = $infoRequest?->submitted_data ?? [];
@endphp
<div class="max-w-4xl mx-auto space-y-6">

    <!-- Breadcrumb & Header -->
    <div>
        <nav class="flex text-xs text-slate-500 mb-2" aria-label="Breadcrumb">
            <ol class="flex items-center space-x-2">
                <li><x-ui.back-link :fallback="route('admin.blotter.index')" fallback-label="← Back to Blotter Registry" :resolved="$backNav" class="hover:text-slate-800 transition-colors font-medium" /></li>
                <li><span class="text-slate-400">/</span></li>
                <li class="font-semibold text-slate-800">New Blotter Entry</li>
            </ol>
        </nav>
        <x-ui.page-header
            title="Create Official Blotter Entry"
            subtitle="Record an incident, event, or official reporting submitted by a resident or walk-in citizen"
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
                    The official blotter record will link back to this concern.
                </p>
            </div>
        </div>
    @endif

    <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-800 flex items-start gap-3">
        <i class="fa-solid fa-circle-info text-blue-500 mt-0.5 text-sm shrink-0"></i>
        <div>
            <span class="font-bold">Official Incident Record:</span>
            A blotter entry records what incident was reported and officially logged by barangay personnel.
            It does not constitute a formal complaint or mediation proceeding (Katarungang Pambarangay).
        </div>
    </div>

    <form method="POST" action="{{ route('admin.blotter.store') }}" enctype="multipart/form-data" class="space-y-6">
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

        <!-- Card: Incident Details -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                <i class="fa-solid fa-calendar-day text-blue-600"></i>
                <span>Incident Information</span>
            </h3>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="incident_date" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Incident Date <span class="text-red-500">*</span></label>
                    <input
                        type="date"
                        name="incident_date"
                        id="incident_date"
                        value="{{ old('incident_date', $infoData['incident_date'] ?? now()->toDateString()) }}"
                        max="{{ now()->toDateString() }}"
                        required
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-slate-800"
                    />
                    @error('incident_date')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="incident_time" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Approx. Time</label>
                    <input
                        type="text"
                        name="incident_time"
                        id="incident_time"
                        value="{{ old('incident_time', $infoData['incident_time'] ?? null) }}"
                        placeholder="e.g. 10:30 AM or Evening"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-slate-800"
                    />
                    @error('incident_time')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="incident_type" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Incident Type / Category</label>
                    <input
                        type="text"
                        name="incident_type"
                        id="incident_type"
                        value="{{ old('incident_type', $infoData['incident_type'] ?? $sourceReport?->category?->name ?? 'Neighborhood Dispute') }}"
                        placeholder="e.g. Boundary Dispute, Noise Disturbance"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-slate-800"
                    />
                    @error('incident_type')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="purok_id" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Purok</label>
                    <select name="purok_id" id="purok_id" class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800">
                        <option value="">Select Purok (optional)</option>
                        @foreach($puroks as $pk)
                            <option value="{{ $pk->id }}" @selected(old('purok_id', $infoData['purok_id'] ?? $sourceReport?->purok_id) == $pk->id)>{{ $pk->name }}</option>
                        @endforeach
                    </select>
                    @error('purok_id')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="incident_location" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider mb-1">Location / Landmark</label>
                    <input
                        type="text"
                        name="incident_location"
                        id="incident_location"
                        value="{{ old('incident_location', $infoData['incident_location'] ?? $sourceReport?->location_details ?? $sourceReport?->address) }}"
                        placeholder="e.g. Near San Jose Chapel, Main Road"
                        class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 focus:border-blue-500 text-slate-800"
                    />
                    @error('incident_location')
                        <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                    @enderror
                </div>
            </div>
        </x-ui.card>

        <!-- Card: Persons Involved -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                <i class="fa-solid fa-users text-blue-600"></i>
                <span>Persons Involved</span>
            </h3>

            <!-- Reporter (Complainant / Reporting Party) -->
            <div class="space-y-3">
                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Reporting Person (Complainant / Reporter)</p>
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label for="reporter_name" class="block text-xs font-medium text-slate-600 mb-1">Full Name <span class="text-red-500">*</span></label>
                        <input
                            type="text"
                            name="reporter_name"
                            id="reporter_name"
                            value="{{ old('reporter_name', $infoData['reporter_name'] ?? $sourceReport?->reporter_name) }}"
                            required
                            placeholder="Full name of reporter"
                            class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                        />
                        @error('reporter_name')
                            <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="reporter_contact" class="block text-xs font-medium text-slate-600 mb-1">Contact Number</label>
                        <input
                            type="text"
                            name="reporter_contact"
                            id="reporter_contact"
                            value="{{ old('reporter_contact', $infoData['reporter_contact'] ?? $sourceReport?->contact_number) }}"
                            placeholder="e.g. 0917-123-4567"
                            class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                        />
                        @error('reporter_contact')
                            <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="reporter_address" class="block text-xs font-medium text-slate-600 mb-1">Address</label>
                        <input
                            type="text"
                            name="reporter_address"
                            id="reporter_address"
                            value="{{ old('reporter_address', $infoData['reporter_address'] ?? null) }}"
                            placeholder="Residence / Address"
                            class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                        />
                        @error('reporter_address')
                            <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>

            <!-- Respondent / Other Party -->
            <div class="space-y-3 pt-3 border-t border-slate-100">
                <p class="text-xs font-bold text-slate-700 uppercase tracking-wider">Other Person / Respondent Involved (If known)</p>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label for="respondent_name" class="block text-xs font-medium text-slate-600 mb-1">Name of Person / Respondent</label>
                        <input
                            type="text"
                            name="respondent_name"
                            id="respondent_name"
                            value="{{ old('respondent_name', $infoData['respondent_name'] ?? null) }}"
                            placeholder="Name or alias of person involved"
                            class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                        />
                        @error('respondent_name')
                            <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <label for="respondent_details" class="block text-xs font-medium text-slate-600 mb-1">Address / Known Details</label>
                        <input
                            type="text"
                            name="respondent_details"
                            id="respondent_details"
                            value="{{ old('respondent_details', $infoData['respondent_details'] ?? null) }}"
                            placeholder="Address, contact, or identifying description"
                            class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                        />
                        @error('respondent_details')
                            <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </div>
        </x-ui.card>

        <!-- Card: Official Narrative -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center gap-2">
                <i class="fa-solid fa-file-lines text-blue-600"></i>
                <span>Official Incident Narrative <span class="text-red-500">*</span></span>
            </h3>

            <div>
                <label for="narrative" class="block text-xs font-medium text-slate-600 mb-1">Detailed Factual Statement</label>
                <textarea
                    name="narrative"
                    id="narrative"
                    rows="6"
                    required
                    placeholder="Record the chronological narrative of what occurred as reported by the reporting person..."
                    class="block w-full py-2 px-3 text-sm border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                >{{ old('narrative', $infoData['narrative'] ?? $sourceReport?->effectiveDescription()) }}</textarea>
                <p class="text-[11px] text-slate-400 mt-1">Minimum 10 characters. Record factual statements neutrally.</p>
                @error('narrative')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
        </x-ui.card>

        <!-- Card: Supporting Documents & Attachments -->
        <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
            <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center justify-between">
                <span class="flex items-center gap-2">
                    <i class="fa-solid fa-paperclip text-blue-600"></i>
                    <span>Supporting Documents &amp; Photos</span>
                </span>
                <span class="text-xs text-slate-400">Optional</span>
            </h3>

            <div>
                <label for="attachments" class="block text-xs font-medium text-slate-600 mb-1">
                    Upload Incident Photos, Sketches, or Official Documents
                </label>
                <input
                    type="file"
                    name="attachments[]"
                    id="attachments"
                    multiple
                    accept=".jpg,.jpeg,.png,.pdf,.doc,.docx"
                    class="block w-full text-xs text-slate-700 file:mr-4 file:py-2 file:px-4 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 border border-slate-300 rounded-lg p-1.5 focus:outline-none focus:ring-2 focus:ring-blue-500"
                />
                <p class="text-[11px] text-slate-400 mt-1">Accepted formats: JPG, PNG, PDF, DOCX (Max 10MB per file). Multiple files allowed.</p>
                @error('attachments')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
                @error('attachments.*')
                    <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                @enderror
            </div>
        </x-ui.card>

        <!-- Form Actions -->
        <div class="flex items-center justify-end gap-3 pt-2">
            <x-ui.back-link :fallback="route('admin.blotter.index')" fallback-label="← Back to Blotter Registry" :resolved="$backNav" class="px-4 py-2 text-sm font-medium text-slate-700 bg-white border border-slate-300 rounded-lg hover:bg-slate-50 transition-colors">
                Cancel
            </x-ui.back-link>
            <button type="submit" class="px-5 py-2 text-sm font-semibold text-white bg-blue-600 rounded-lg hover:bg-blue-700 transition-colors shadow-sm inline-flex items-center gap-1.5">
                <i class="fa-solid fa-check"></i>
                <span>Save Blotter Entry</span>
            </button>
        </div>
    </form>

</div>
@endsection
