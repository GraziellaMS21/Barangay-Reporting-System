@php
    $linkedCase = \App\Models\BarangayCase::where('source_report_id', $report->id)->first();
    $linkedComplaint = \App\Models\ComplaintIntake::where('source_report_id', $report->id)->first();
@endphp

@if($linkedCase)
    <a href="{{ route('admin.cases.show', $linkedCase) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-blue-50 text-blue-700 border border-blue-200 hover:bg-blue-100 transition-colors">
        <i class="fa-solid fa-gavel"></i>
        <span>Docketed: {{ $linkedCase->case_number }}</span>
    </a>
@elseif($linkedComplaint)
    <a href="{{ route('admin.complaints.show', $linkedComplaint) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-indigo-50 text-indigo-700 border border-indigo-200 hover:bg-indigo-100 transition-colors">
        <i class="fa-solid fa-file-shield"></i>
        <span>Complaint: {{ $linkedComplaint->complaint_number ?: ($linkedComplaint->tracking_code ?: 'Intake #'.$linkedComplaint->id) }}</span>
    </a>
@elseif(auth()->user()?->hasPermission('cases.create'))
    <a href="{{ route('admin.complaints.create', ['source_report_id' => $report->id, 'returnTo' => request()->getRequestUri()]) }}" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg text-xs font-semibold bg-slate-100 text-slate-700 border border-slate-300 hover:bg-slate-200 transition-colors" title="Endorse this concern as a formal complaint intake (Decision D-6)">
        <i class="fa-solid fa-file-shield text-indigo-600"></i>
        <span>Endorse to Complaint Intake</span>
    </a>
@endif
