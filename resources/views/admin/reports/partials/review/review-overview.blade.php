        @include('admin.reports.partials.review.review-incident-description')

        {{-- Attached Audio Player (if voice/phone report) --}}
        @if($report->audio)
          <div id="voice-audio-section" class="pt-3 border-t border-slate-100 space-y-2">
            <div class="flex items-center justify-between gap-2 flex-wrap">
              <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
                <i class="fa-solid fa-microphone-lines text-blue-600" aria-hidden="true"></i>
                <span>{{ $report->audio->origin === 'staff' ? 'Hotline Phone Recording' : 'Resident Voice Recording' }}</span>
              </span>
              @if($report->audio->isVerified())
                <span class="inline-flex items-center gap-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 px-2 py-0.5 text-[10px] font-bold">
                  <i class="fa-solid fa-check" aria-hidden="true"></i> Verified
                </span>
              @endif
            </div>
            <audio controls src="{{ route('admin.reports.audio', $report) }}" preload="metadata" class="w-full h-9"></audio>
            @if($report->audio->transcript)
              <details class="rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-xs">
                <summary class="font-bold text-slate-700 cursor-pointer">What was said (AI transcript)</summary>
                <p class="mt-1.5 text-slate-700 leading-relaxed mb-0">{{ $report->audio->transcript }}</p>
              </details>
            @endif
          </div>
        @endif

        {{-- Related Official Records (Flow B4) --}}
        @php
          $reportBlotters = \App\Models\Blotter::where('source_report_id', $report->id)->get();
          $reportComplaints = \App\Models\ComplaintIntake::where('source_report_id', $report->id)->get();
          $complaintCaseIds = $reportComplaints->pluck('case_id')->filter()->all();
          $reportCases = \App\Models\BarangayCase::where('source_report_id', $report->id)
              ->orWhereIn('id', $complaintCaseIds)
              ->get();
          $hasAnyOfficialRecords = $reportBlotters->isNotEmpty() || $reportComplaints->isNotEmpty() || $reportCases->isNotEmpty();
        @endphp
        @if($hasAnyOfficialRecords)
          <div class="pt-3 border-t border-slate-100 space-y-2">
            <span class="text-xs font-bold text-slate-800 flex items-center gap-1.5">
              <i class="fa-solid fa-network-wired text-indigo-600" aria-hidden="true"></i>
              <span>Related Official Records (Flow B4)</span>
            </span>
            <div class="space-y-1.5">
              @foreach($reportBlotters as $rb)
                <div class="p-2 bg-blue-50/70 border border-blue-200 rounded-lg flex items-center justify-between text-xs">
                  <div>
                    <span class="block text-[10px] uppercase font-bold text-blue-900">Incident Blotter</span>
                    <span class="font-mono font-bold text-blue-700">{{ $rb->blotter_number }}</span>
                  </div>
                  @can('cases.view')
                    <a href="{{ route('admin.blotter.show', $rb) }}" class="text-[11px] font-bold text-blue-700 hover:underline">View Blotter →</a>
                  @endcan
                </div>
              @endforeach

              @foreach($reportComplaints as $rc)
                <div class="p-2 bg-indigo-50/70 border border-indigo-200 rounded-lg flex items-center justify-between text-xs">
                  <div>
                    <span class="block text-[10px] uppercase font-bold text-indigo-900">Complaint Intake ({{ ucfirst($rc->status) }})</span>
                    <span class="font-mono font-bold text-indigo-700">{{ $rc->complaint_number ?: ($rc->tracking_code ?: 'No official number yet') }}</span>
                  </div>
                  @can('cases.view')
                    <a href="{{ route('admin.complaints.show', $rc) }}" class="text-[11px] font-bold text-indigo-700 hover:underline">View Intake →</a>
                  @endcan
                </div>
              @endforeach

              @foreach($reportCases as $rcase)
                <div class="p-2 bg-emerald-50/70 border border-emerald-200 rounded-lg flex items-center justify-between text-xs">
                  <div>
                    <span class="block text-[10px] uppercase font-bold text-emerald-900">Barangay Case ({{ \App\Support\CaseStatus::label($rcase->status) }})</span>
                    <span class="font-mono font-bold text-emerald-700">{{ $rcase->case_number }}</span>
                  </div>
                  @can('cases.view')
                    <a href="{{ route('admin.cases.show', $rcase) }}" class="text-[11px] font-bold text-emerald-700 hover:underline">View Case →</a>
                  @endcan
                </div>
              @endforeach
            </div>
          </div>
        @endif
