@extends('layouts.admin')

@section('title', 'Blotter Entry ' . $blotter->blotter_number)

@section('content')
<div class="max-w-5xl mx-auto space-y-6 pb-12">

    <!-- Breadcrumb & Top Bar -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
            <nav class="flex text-xs text-slate-500 mb-1.5" aria-label="Breadcrumb">
                <ol class="flex items-center space-x-2">
                    <li><a href="{{ route('admin.blotter.index') }}" class="hover:text-slate-800 transition-colors font-medium">← Back to Blotter Registry</a></li>
                    <li><span class="text-slate-400">/</span></li>
                    <li class="font-semibold text-slate-800">{{ $blotter->blotter_number }}</li>
                </ol>
            </nav>
            <div class="flex items-center flex-wrap gap-2.5">
                <h1 class="text-2xl font-bold font-mono text-slate-900">{{ $blotter->blotter_number }}</h1>
                @php
                    $statusColors = [
                        'recorded' => 'blue',
                        'amended' => 'amber',
                        'archived' => 'slate',
                    ];
                @endphp
                <x-ui.badge :color="$statusColors[$blotter->status] ?? 'blue'" :dot="true">
                    {{ ucfirst($blotter->status) }}
                </x-ui.badge>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-700 border border-slate-200">
                    <i class="fa-solid fa-calendar text-slate-500"></i>
                    <span>Incident: {{ $blotter->incident_date?->format('F d, Y') }}</span>
                </span>
            </div>
            <p class="text-xs text-slate-600 mt-1">
                Recorded on {{ $blotter->reported_at?->format('F d, Y \a\t g:i A') }} by {{ $blotter->recordedBy?->name ?? 'Staff' }}
            </p>
        </div>

        <div class="flex items-center gap-2">
            @if($blotter->complaint)
                <a href="{{ route('admin.complaints.show', $blotter->complaint) }}" class="px-3.5 py-2 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg transition-colors shadow-xs inline-flex items-center gap-1.5">
                    <i class="fa-solid fa-file-circle-check"></i>
                    <span>View Complaint {{ $blotter->complaint->complaint_number ?: 'CMP-' . $blotter->complaint->id }}</span>
                </a>
            @else
                @can('cases.create')
                    <button type="button" onclick="openConvertToComplaintModal()" class="px-3.5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg transition-colors shadow-xs inline-flex items-center gap-1.5">
                        <i class="fa-solid fa-share-from-square"></i>
                        <span>Convert to Complaint</span>
                    </button>
                @endcan
            @endif

            @can('cases.edit')
                <button type="button" onclick="openSharedReferralModal()" class="px-3.5 py-2 text-xs font-semibold text-blue-700 bg-blue-50 hover:bg-blue-100 border border-blue-200 rounded-lg transition-colors shadow-xs inline-flex items-center gap-1.5 cursor-pointer">
                    <i class="fa-solid fa-share text-blue-600"></i>
                    <span>Refer Blotter</span>
                </button>
            @endcan

            <button type="button" onclick="window.print()" class="px-3.5 py-2 text-xs font-semibold text-slate-700 bg-white hover:bg-slate-50 border border-slate-300 rounded-lg transition-colors shadow-xs inline-flex items-center gap-1.5">
                <i class="fa-solid fa-print"></i>
                <span>Print Record</span>
            </button>
        </div>
    </div>

    <!-- Complaint Link Status Banner (If linked) -->
    @if($blotter->complaint)
        <div class="bg-blue-50 border border-blue-200 rounded-xl p-4 text-xs text-blue-900 flex items-center justify-between shadow-xs">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-blue-100 text-blue-600 flex items-center justify-center font-bold shrink-0">
                    <i class="fa-solid fa-file-circle-check"></i>
                </div>
                <div>
                    <span class="font-bold">Recorded as complaint:</span>
                    This blotter entry has been formally converted to Complaint 
                    <span class="font-mono font-bold">{{ $blotter->complaint->complaint_number ?: 'CMP-' . $blotter->complaint->id }}</span>
                    ({{ ucfirst(str_replace('_', ' ', $blotter->complaint->status)) }}).
                </div>
            </div>
            <a href="{{ route('admin.complaints.show', $blotter->complaint) }}" class="px-3 py-1.5 text-xs font-semibold text-blue-700 hover:text-blue-900 bg-white border border-blue-300 rounded-md shadow-2xs transition-colors shrink-0">
                View Complaint →
            </a>
        </div>
    @endif

    <!-- Related Concern Banner (If linked) -->
    @if($blotter->sourceReport)
        <div class="bg-purple-50 border border-purple-200 rounded-xl p-4 text-xs text-purple-900 flex items-center justify-between shadow-xs">
            <div class="flex items-center gap-3">
                <div class="w-8 h-8 rounded-full bg-purple-100 text-purple-600 flex items-center justify-center font-bold">
                    <i class="fa-solid fa-link"></i>
                </div>
                <div>
                    <span class="font-bold">Originating Concern Handoff:</span>
                    Concern Report <span class="font-mono font-bold">{{ $blotter->sourceReport->tracking_code }}</span> 
                    ({{ $blotter->sourceReport->category?->name ?? 'Uncategorized' }})
                </div>
            </div>
            <a href="{{ route('admin.reports.show', $blotter->sourceReport) }}" class="px-2.5 py-1 text-xs font-semibold text-purple-700 hover:text-purple-900 bg-white border border-purple-300 rounded-md shadow-2xs transition-colors">
                View Concern →
            </a>
        </div>
    @endif

    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

        <!-- Left 2 Cols: Main Blotter Details -->
        <div class="md:col-span-2 space-y-6">

            <!-- Factual Narrative (Immutable) -->
            <x-ui.card class="p-6 bg-white border border-slate-200 space-y-3">
                <div class="border-b border-slate-100 pb-2.5 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-file-lines text-blue-600"></i>
                            <span>Reported Facts &amp; Incident Narrative</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Complainant / reporter statement recorded at filing time.</p>
                    </div>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[10px] font-semibold bg-slate-100 text-slate-700 border border-slate-200">
                        <i class="fa-solid fa-lock text-[9px]"></i> Immutable
                    </span>
                </div>
                <div class="text-sm text-slate-800 leading-relaxed whitespace-pre-wrap bg-slate-50 p-4 rounded-lg border border-slate-200/70 font-sans">
                    {{ $blotter->narrative }}
                </div>
            </x-ui.card>

            <!-- Supporting Documents & Photos Card -->
            <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
                <h3 class="text-sm font-bold text-slate-900 border-b border-slate-100 pb-2.5 flex items-center justify-between">
                    <span class="flex items-center gap-2">
                        <i class="fa-solid fa-paperclip text-blue-600"></i>
                        <span>Supporting Documents &amp; Photos</span>
                    </span>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-slate-100 text-slate-700">
                        {{ count($blotter->attachments ?? []) }} File(s)
                    </span>
                </h3>

                @if(!empty($blotter->attachments) && count($blotter->attachments) > 0)
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        @foreach($blotter->attachments as $idx => $att)
                            <div class="p-3 bg-slate-50 border border-slate-200 rounded-lg flex items-center justify-between gap-3 text-xs">
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <div class="w-8 h-8 rounded bg-blue-100 text-blue-600 flex items-center justify-center shrink-0">
                                        @if(str_contains($att['mime_type'] ?? '', 'image'))
                                            <i class="fa-solid fa-image"></i>
                                        @else
                                            <i class="fa-solid fa-file-pdf"></i>
                                        @endif
                                    </div>
                                    <div class="min-w-0">
                                        <p class="font-semibold text-slate-800 truncate" title="{{ $att['file_name'] ?? 'Document' }}">
                                            {{ $att['file_name'] ?? 'Document' }}
                                        </p>
                                        <p class="text-[10px] text-slate-400">
                                            {{ number_format(($att['size'] ?? 0) / 1024, 1) }} KB
                                        </p>
                                    </div>
                                </div>
                                <a href="{{ route('admin.blotter.attachment', [$blotter, $idx]) }}"
                                   class="px-2 py-1 text-xs font-semibold text-blue-600 hover:text-blue-800 bg-white border border-slate-300 rounded hover:bg-slate-100 transition shrink-0"
                                   title="Download File">
                                    <i class="fa-solid fa-download"></i>
                                </a>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500 italic">No supporting documents or photos attached to this blotter record.</p>
                @endif
            </x-ui.card>

            <!-- Supplements & Action Log (Append-only) -->
            <x-ui.card class="p-6 bg-white border border-slate-200 space-y-4">
                <div class="border-b border-slate-100 pb-2.5 flex items-center justify-between">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 flex items-center gap-2">
                            <i class="fa-solid fa-pen-nib text-amber-600"></i>
                            <span>Official Action Taken &amp; Supplemental Findings</span>
                        </h3>
                        <p class="text-[11px] text-slate-500 mt-0.5">Append-only log of police/tanod visits, follow-up statements, and resolutions.</p>
                    </div>
                    <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">
                        {{ count($blotter->supplements ?? []) }} Entry(ies)
                    </span>
                </div>

                @if(!empty($blotter->supplements) && count($blotter->supplements) > 0)
                    <div class="space-y-3">
                        @foreach($blotter->supplements as $sup)
                            <div class="p-3.5 bg-amber-50/60 border border-amber-200 rounded-lg text-xs space-y-2">
                                <div class="flex items-center justify-between text-[11px] text-amber-900 font-semibold border-b border-amber-200/60 pb-1">
                                    <span>Supplement #{{ $loop->iteration }} by {{ $sup['recorded_by_name'] ?? 'Authorized Staff' }}</span>
                                    <span class="text-amber-700 font-mono">{{ \Carbon\Carbon::parse($sup['recorded_at'])->format('M d, Y g:i A') }}</span>
                                </div>
                                <p class="text-slate-800 leading-relaxed whitespace-pre-wrap">{{ $sup['statement'] }}</p>
                                @if(!empty($sup['attachment']))
                                    <div class="pt-1.5 flex items-center gap-2">
                                        <a href="{{ route('admin.blotter.supplement.attachment', [$blotter, $sup['id']]) }}"
                                           class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded bg-white border border-amber-300 text-amber-800 text-[10px] font-semibold hover:bg-amber-100 transition">
                                            <i class="fa-solid fa-paperclip"></i>
                                            <span>{{ $sup['attachment']['file_name'] ?? 'Attachment' }}</span>
                                            <i class="fa-solid fa-download ml-1 text-amber-600"></i>
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-500 italic">No supplemental statements or actions recorded yet.</p>
                @endif

                <!-- Append Supplement Form -->
                @can('cases.edit')
                    <div class="pt-4 border-t border-slate-100">
                        <form method="POST" action="{{ route('admin.blotter.amend', $blotter) }}" enctype="multipart/form-data" class="space-y-3">
                            @csrf
                            <label for="statement" class="block text-xs font-semibold text-slate-700 uppercase tracking-wider">
                                Add Official Action / Supplement
                            </label>
                            <textarea
                                name="statement"
                                id="statement"
                                rows="3"
                                required
                                placeholder="Record barangay action taken, tanod ocular report, or follow-up statement (appended with your signature and timestamp)..."
                                class="block w-full py-2 px-3 text-xs border border-slate-300 rounded-lg focus:ring-2 focus:ring-blue-500 text-slate-800"
                            ></textarea>
                            @error('statement')
                                <p class="text-xs text-red-600 mt-1">{{ $message }}</p>
                            @enderror

                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
                                <div class="flex items-center gap-2">
                                    <label class="text-xs text-slate-600 font-medium">Attach File (Optional):</label>
                                    <input
                                        type="file"
                                        name="supplement_attachment"
                                        accept=".jpg,.jpeg,.png,.pdf,.doc,.docx"
                                        class="text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 hover:file:bg-slate-200"
                                    />
                                </div>
                                <button type="submit" class="px-4 py-1.5 text-xs font-semibold text-white bg-amber-600 hover:bg-amber-700 rounded-md shadow-xs transition-colors inline-flex items-center gap-1.5 shrink-0 self-end">
                                    <i class="fa-solid fa-plus"></i>
                                    <span>Append Supplement</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @endcan
            </x-ui.card>

        </div>

        <!-- Right 1 Col: Metadata & Persons Involved & Related Records -->
        <div class="space-y-6">

            <!-- Persons Involved Card -->
            <x-ui.card class="p-5 bg-white border border-slate-200 space-y-4">
                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i class="fa-solid fa-users text-blue-600"></i>
                    <span>Persons Involved</span>
                </h3>

                <!-- Reporter -->
                <div>
                    <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Reporting Person (Complainant)</span>
                    <p class="text-sm font-bold text-slate-900 mt-0.5">{{ $blotter->reporter_name }}</p>
                    @if($blotter->reporter_contact)
                        <p class="text-xs text-slate-600 mt-0.5"><i class="fa-solid fa-phone text-[10px] text-slate-400 mr-1"></i>{{ $blotter->reporter_contact }}</p>
                    @endif
                    @if($blotter->reporter_address)
                        <p class="text-xs text-slate-500 mt-0.5"><i class="fa-solid fa-house text-[10px] text-slate-400 mr-1"></i>{{ $blotter->reporter_address }}</p>
                    @endif
                </div>

                <!-- Respondent -->
                <div class="pt-3 border-t border-slate-100">
                    <span class="block text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Respondent / Other Party</span>
                    @if($blotter->respondent_name)
                        <p class="text-sm font-bold text-slate-800 mt-0.5">{{ $blotter->respondent_name }}</p>
                        @if($blotter->respondent_details)
                            <p class="text-xs text-slate-500 mt-0.5">{{ $blotter->respondent_details }}</p>
                        @endif
                    @else
                        <p class="text-xs text-slate-400 italic mt-0.5">None specified / Unknown</p>
                    @endif
                </div>
            </x-ui.card>

            <!-- Incident Details Metadata -->
            <x-ui.card class="p-5 bg-white border border-slate-200 space-y-3 text-xs">
                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i class="fa-solid fa-circle-info text-blue-600"></i>
                    <span>Record Details</span>
                </h3>

                <div>
                    <span class="text-slate-400 block font-medium">Incident Classification:</span>
                    <span class="font-semibold text-slate-800">{{ $blotter->incident_type ?? 'Incident Report' }}</span>
                </div>

                <div>
                    <span class="text-slate-400 block font-medium">Location:</span>
                    <span class="font-semibold text-slate-800">{{ $blotter->incident_location ?: 'Barangay Calarian' }}</span>
                    @if($blotter->purok)
                        <span class="text-slate-500 block">({{ $blotter->purok->name }})</span>
                    @endif
                </div>

                <div>
                    <span class="text-slate-400 block font-medium">Fiscal Year:</span>
                    <span class="font-semibold text-slate-800">{{ $blotter->fiscalYear?->label ?? 'N/A' }}</span>
                </div>

                <div>
                    <span class="text-slate-400 block font-medium">Intake Source:</span>
                    <span class="font-semibold text-slate-800">{{ ucfirst(str_replace('_', ' ', $blotter->source)) }}</span>
                </div>

                <div>
                    <span class="text-slate-400 block font-medium">Recording Officer:</span>
                    <span class="font-semibold text-slate-800">{{ $blotter->recordedBy?->name ?? 'Staff' }}</span>
                </div>
            </x-ui.card>

            <!-- Related Records Panel (Flow B4) -->
            <x-ui.card class="p-5 bg-white border border-slate-200 space-y-3 text-xs">
                <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                    <i class="fa-solid fa-diagram-project text-blue-600"></i>
                    <span>Related Records</span>
                </h3>

                @php
                    $hasAnyRelated = $blotter->source_report_id || ($relatedComplaints && $relatedComplaints->isNotEmpty()) || ($relatedCases && $relatedCases->isNotEmpty());
                @endphp

                @if(!$hasAnyRelated)
                    <p class="text-slate-500 italic">No related complaints, cases, or reports linked to this blotter entry.</p>
                @else
                    <div class="space-y-2">
                        @if($blotter->sourceReport)
                            <div class="p-2 bg-slate-50 rounded border border-slate-200">
                                <span class="block text-[10px] text-slate-400 uppercase font-bold">Originating Concern</span>
                                <a href="{{ route('admin.reports.show', $blotter->sourceReport) }}" class="font-mono font-bold text-blue-600 hover:underline">
                                    {{ $blotter->sourceReport->tracking_code }}
                                </a>
                                <span class="text-slate-600 block text-[11px] truncate">{{ $blotter->sourceReport->category?->name ?? 'Concern' }}</span>
                            </div>
                        @endif

                        @if($relatedComplaints && $relatedComplaints->isNotEmpty())
                            @foreach($relatedComplaints as $rc)
                                <div class="p-2 bg-slate-50 rounded border border-slate-200">
                                    <span class="block text-[10px] text-slate-400 uppercase font-bold">Linked Complaint</span>
                                    <a href="{{ route('admin.complaints.show', $rc) }}" class="font-mono font-bold text-blue-600 hover:underline">
                                        {{ $rc->complaint_number ?: ($rc->tracking_code ?: 'No official number yet') }}
                                    </a>
                                    <span class="text-slate-600 block text-[11px]">{{ ucfirst($rc->status) }}</span>
                                </div>
                            @endforeach
                        @endif

                        @if($relatedCases && $relatedCases->isNotEmpty())
                            @foreach($relatedCases as $rcase)
                                <div class="p-2 bg-slate-50 rounded border border-slate-200">
                                    <span class="block text-[10px] text-slate-400 uppercase font-bold">Linked Barangay Case</span>
                                    <a href="{{ route('admin.cases.show', $rcase) }}" class="font-mono font-bold text-blue-600 hover:underline">
                                        {{ $rcase->case_number }}
                                    </a>
                                    <span class="text-slate-600 block text-[11px]">{{ \App\Support\CaseStatus::label($rcase->status) }}</span>
                                </div>
                            @endforeach
                        @endif
                    </div>
                @endif
            </x-ui.card>

            <!-- External Referrals Panel -->
            @if(!empty($referrals) && $referrals->isNotEmpty())
                <x-ui.card class="p-5 bg-white border border-slate-200 space-y-3 text-xs">
                    <h3 class="text-xs font-bold text-slate-900 uppercase tracking-wider border-b border-slate-100 pb-2 flex items-center gap-2">
                        <i class="fa-solid fa-share text-blue-600"></i>
                        <span>External Referrals ({{ $referrals->count() }})</span>
                    </h3>
                    <div class="space-y-2">
                        @foreach($referrals as $ref)
                            <div class="p-2.5 bg-blue-50/70 border border-blue-200 rounded-lg space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-blue-900">{{ $ref->agencyDisplayName() }}</span>
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase bg-blue-100 text-blue-800">{{ $ref->status }}</span>
                                </div>
                                <div class="text-[11px] text-slate-600">
                                    <span>Ref: {{ $ref->reference_no }}</span> &bull;
                                    <span>{{ $ref->sent_at?->format('M d, Y') ?? $ref->created_at->format('M d, Y') }}</span>
                                </div>
                                @if($ref->referral_text)
                                    <p class="text-[11px] text-slate-700 italic pt-0.5">{{ Str::limit($ref->referral_text, 120) }}</p>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-ui.card>
            @endif

        </div>

    </div>

    <!-- Shared Referral Modal -->
    <x-shared-referral-modal
        :record="$blotter"
        :action-url="route('admin.blotter.refer', $blotter)"
        :agency-options="$agencyOptions ?? []"
        modal-id="sharedReferralModal"
    />

    <!-- Convert to Complaint Modal -->
    @if(!$blotter->complaint)
        @php
            $hasConvertErrors = $errors->hasAny(['complainant_name', 'complainant_contact', 'complainant_address', 'respondent_name', 'narrative']);
        @endphp
        <div id="convertToComplaintModal" style="margin: 0;" class="fixed inset-0 z-[60] bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4 {{ $hasConvertErrors ? '' : 'hidden' }}">
            <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 max-h-[90vh] flex flex-col overflow-hidden">
                <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 shrink-0">
                    <h3 class="text-base font-bold text-slate-900 flex items-center gap-2">
                        <i class="fa-solid fa-share-from-square text-blue-600"></i>
                        <span>Convert Blotter to Formal Complaint</span>
                    </h3>
                    <button type="button" onclick="closeConvertToComplaintModal()" class="text-slate-400 hover:text-slate-600" aria-label="Close modal">
                        <i class="fa-solid fa-xmark text-lg"></i>
                    </button>
                </div>
                <div class="p-6 overflow-y-auto min-h-0 flex-1">

                @if(!empty($missingComplaintFields))
                    <div class="p-3 bg-amber-50 border border-amber-200 rounded-lg text-xs text-amber-800 mb-4 space-y-1">
                        <div class="font-bold flex items-center gap-1.5 text-amber-900">
                            <i class="fa-solid fa-triangle-exclamation text-amber-600"></i>
                            <span>Required Information Missing from Blotter:</span>
                        </div>
                        <p>To convert this record into a formal complaint, please provide the following missing fields:</p>
                        <ul class="list-disc list-inside font-semibold ml-1">
                            @foreach($missingComplaintFields as $field)
                                <li>{{ $field }}</li>
                            @endforeach
                        </ul>
                    </div>
                @else
                    <p class="text-xs text-slate-600 mb-4">
                        Review and confirm the details below. This will create a formal complaint intake linked to this blotter record.
                    </p>
                @endif

                <form method="POST" action="{{ route('admin.blotter.convert-to-complaint', $blotter) }}" class="space-y-4 text-xs">
                    @csrf

                    <div>
                        <label for="modal_complainant_name" class="block font-bold text-slate-700 mb-1">
                            Complainant Full Name <span class="text-red-500">*</span>
                        </label>
                        <input
                            type="text"
                            name="complainant_name"
                            id="modal_complainant_name"
                            required
                            value="{{ old('complainant_name', $blotter->reporter_name) }}"
                            class="w-full text-xs rounded-lg border border-slate-300 p-2.5 focus:ring-2 focus:ring-blue-500 {{ empty($blotter->reporter_name) ? 'border-amber-400 bg-amber-50/50' : '' }}"
                            placeholder="Full Name of Complainant"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="modal_complainant_contact" class="block font-bold text-slate-700 mb-1">
                                Complainant Contact <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="complainant_contact"
                                id="modal_complainant_contact"
                                required
                                value="{{ old('complainant_contact', $blotter->reporter_contact) }}"
                                class="w-full text-xs rounded-lg border border-slate-300 p-2.5 focus:ring-2 focus:ring-blue-500 {{ empty($blotter->reporter_contact) ? 'border-amber-400 bg-amber-50/50' : '' }}"
                                placeholder="e.g. 09171234567"
                            />
                        </div>
                        <div>
                            <label for="modal_respondent_name" class="block font-bold text-slate-700 mb-1">
                                Named Respondent <span class="text-red-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="respondent_name"
                                id="modal_respondent_name"
                                required
                                value="{{ old('respondent_name', $blotter->respondent_name) }}"
                                class="w-full text-xs rounded-lg border border-slate-300 p-2.5 focus:ring-2 focus:ring-blue-500 {{ empty($blotter->respondent_name) ? 'border-amber-400 bg-amber-50/50' : '' }}"
                                placeholder="Full Name of Respondent"
                            />
                        </div>
                    </div>

                    <div>
                        <label for="modal_complainant_address" class="block font-bold text-slate-700 mb-1">
                            Complainant Address <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            name="complainant_address"
                            id="modal_complainant_address"
                            rows="2"
                            required
                            class="w-full text-xs rounded-lg border border-slate-300 p-2.5 focus:ring-2 focus:ring-blue-500 {{ empty($blotter->reporter_address) ? 'border-amber-400 bg-amber-50/50' : '' }}"
                            placeholder="Complete address (Purok, Street, Barangay Calarian)"
                        >{{ old('complainant_address', $blotter->reporter_address) }}</textarea>
                    </div>

                    <div>
                        <label for="modal_narrative" class="block font-bold text-slate-700 mb-1">
                            Incident Narrative <span class="text-red-500">*</span>
                        </label>
                        <textarea
                            name="narrative"
                            id="modal_narrative"
                            rows="4"
                            required
                            minlength="10"
                            class="w-full text-xs rounded-lg border border-slate-300 p-2.5 focus:ring-2 focus:ring-blue-500 {{ empty($blotter->narrative) ? 'border-amber-400 bg-amber-50/50' : '' }}"
                            placeholder="Detailed factual statement of the dispute..."
                        >{{ old('narrative', $blotter->narrative) }}</textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-3 border-t border-slate-100">
                        <button type="button" onclick="closeConvertToComplaintModal()" class="px-4 py-2 text-xs font-semibold text-slate-600 hover:text-slate-800">
                            Cancel
                        </button>
                        <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg shadow-sm transition-colors flex items-center gap-1.5">
                            <i class="fa-solid fa-check"></i>
                            <span>Create Complaint</span>
                        </button>
                    </div>
                </form>
                </div>
            </div>
        </div>

        <script>
            function openConvertToComplaintModal() {
                const modal = document.getElementById('convertToComplaintModal');
                if (modal) {
                    modal.classList.remove('hidden');
                    document.body.style.overflow = 'hidden';
                }
            }
            function closeConvertToComplaintModal() {
                const modal = document.getElementById('convertToComplaintModal');
                if (modal) {
                    modal.classList.add('hidden');
                    document.body.style.overflow = '';
                }
            }
            document.getElementById('convertToComplaintModal')?.addEventListener('click', (e) => {
                if (e.target.id === 'convertToComplaintModal') closeConvertToComplaintModal();
            });
            document.addEventListener('turbo:before-cache', () => {
                document.body.style.overflow = '';
            });
        </script>
    @endif

</div>
@endsection
