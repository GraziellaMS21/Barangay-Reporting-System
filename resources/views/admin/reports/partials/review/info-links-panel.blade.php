@php
  $infoLinks = $report->concernInfoRequests()->with(['convertedBlotter', 'convertedComplaint'])->get();
@endphp

@if($infoLinks->isNotEmpty())
  <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-3 text-xs" data-concern-info-links>
    <div class="flex items-center justify-between gap-2">
      <h4 class="font-bold text-slate-900 flex items-center gap-1.5">
        <i class="fa-solid fa-link text-blue-600" aria-hidden="true"></i>
        <span>Resident Intake Links &amp; Responses</span>
      </h4>
    </div>

    @foreach($infoLinks as $infoLink)
      @php
        $linkStatus = $infoLink->effectiveStatus();
        $data = $infoLink->submitted_data ?? [];
        $badgeCls = match ($linkStatus) {
            'submitted' => 'bg-emerald-100 text-emerald-800 border-emerald-200',
            'converted' => 'bg-blue-100 text-blue-800 border-blue-200',
            'pending' => 'bg-amber-100 text-amber-800 border-amber-200',
            default => 'bg-slate-200 text-slate-700 border-slate-300',
        };
      @endphp
      <div class="rounded-lg border border-slate-200 bg-white p-3 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div class="flex flex-wrap items-center gap-2">
            <span class="font-bold text-slate-900">
              {{ $infoLink->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER ? 'Blotter Info Form' : 'Complaint Info Form' }}
            </span>
            <span class="inline-flex items-center rounded-full border px-2 py-0.5 text-[11px] font-bold {{ $badgeCls }}">
              {{ ucfirst($linkStatus) }}
            </span>
            @if($linkStatus === 'pending')
              <span class="text-[11px] text-slate-500">Expires {{ $infoLink->expires_at->diffForHumans() }}</span>
            @elseif($infoLink->submitted_at)
              <span class="text-[11px] text-slate-500">Submitted {{ $infoLink->submitted_at->format('M d, Y g:i A') }}</span>
            @endif
          </div>

          <div class="flex flex-wrap items-center gap-2">
            @if(in_array($linkStatus, ['pending', 'expired', 'cancelled'], true))
              <form method="POST" action="{{ route('admin.reports.info-links.store', $report) }}">
                @csrf
                <input type="hidden" name="form_type" value="{{ $infoLink->form_type }}">
                <button type="submit" class="rounded-md border border-slate-300 bg-white hover:bg-slate-50 px-2.5 py-1 text-[11px] font-bold text-slate-700">
                  Regenerate link
                </button>
              </form>
            @endif
            @if($linkStatus === 'pending')
              <form method="POST" action="{{ route('admin.reports.info-links.cancel', [$report, $infoLink]) }}">
                @csrf
                <button type="submit" class="rounded-md border border-rose-200 bg-rose-50 hover:bg-rose-100 px-2.5 py-1 text-[11px] font-bold text-rose-700">
                  Cancel
                </button>
              </form>
            @endif
          </div>
        </div>

        @if($linkStatus === 'submitted')
          <div class="rounded-lg border border-emerald-200 bg-emerald-50/50 p-3 space-y-2">
            <p class="font-bold text-emerald-950">Resident response</p>
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-x-4 gap-y-1.5 text-[11px]">
              @if($infoLink->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER)
                <div><dt class="font-semibold text-slate-500 inline">Reporter:</dt> <dd class="inline text-slate-900">{{ $data['reporter_name'] ?? '—' }} @if(!empty($data['reporter_contact'])) ({{ $data['reporter_contact'] }}) @endif</dd></div>
                <div><dt class="font-semibold text-slate-500 inline">Incident Date:</dt> <dd class="inline text-slate-900">{{ $data['incident_date'] ?? '—' }} {{ $data['incident_time'] ?? '' }}</dd></div>
                <div><dt class="font-semibold text-slate-500 inline">Location:</dt> <dd class="inline text-slate-900">{{ $data['incident_location'] ?? '—' }}</dd></div>
                <div><dt class="font-semibold text-slate-500 inline">Other Person:</dt> <dd class="inline text-slate-900">{{ $data['respondent_name'] ?? '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="font-semibold text-slate-500">Narrative:</dt> <dd class="text-slate-800 whitespace-pre-wrap">{{ $data['narrative'] ?? '—' }}</dd></div>
                @if(!empty($infoLink->attachments))
                  <div class="sm:col-span-2 text-slate-600"><span class="font-semibold">Attachments:</span> {{ count($infoLink->attachments) }} file(s) uploaded</div>
                @endif
              @else
                <div><dt class="font-semibold text-slate-500 inline">Complainant:</dt> <dd class="inline text-slate-900">{{ $data['complainant_name'] ?? '—' }} @if(!empty($data['complainant_contact'])) ({{ $data['complainant_contact'] }}) @endif</dd></div>
                <div><dt class="font-semibold text-slate-500 inline">Respondent:</dt> <dd class="inline text-slate-900">{{ $data['respondent_name'] ?? '—' }}</dd></div>
                <div class="sm:col-span-2"><dt class="font-semibold text-slate-500">What Happened:</dt> <dd class="text-slate-800 whitespace-pre-wrap">{{ $data['what_happened'] ?? '—' }}</dd></div>
                @if(!empty($data['relief_requested']))
                  <div class="sm:col-span-2"><dt class="font-semibold text-slate-500">Relief Requested:</dt> <dd class="text-slate-800">{{ $data['relief_requested'] }}</dd></div>
                @endif
              @endif
            </dl>

            @if(auth()->user()?->hasPermission('cases.create'))
              <div class="pt-1 flex flex-wrap gap-2">
                @if($infoLink->form_type === \App\Models\ConcernInfoRequest::TYPE_BLOTTER && $report->canRecordInBlotter())
                  <a href="{{ route('admin.blotter.create', ['source_report_id' => $report->id, 'info_request_id' => $infoLink->id, 'returnTo' => request()->getRequestUri()]) }}"
                     class="inline-flex items-center gap-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white px-3 py-1.5 text-xs font-bold">
                    <i class="fa-solid fa-book-bookmark" aria-hidden="true"></i>
                    <span>Create Blotter Entry</span>
                  </a>
                @elseif($infoLink->form_type === \App\Models\ConcernInfoRequest::TYPE_COMPLAINT && $report->canEndorseToIntake())
                  <a href="{{ route('admin.complaints.create', ['source_report_id' => $report->id, 'info_request_id' => $infoLink->id, 'returnTo' => request()->getRequestUri()]) }}"
                     class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white px-3 py-1.5 text-xs font-bold">
                    <i class="fa-solid fa-file-shield" aria-hidden="true"></i>
                    <span>Record Complaint</span>
                  </a>
                @endif
              </div>
            @endif
          </div>
        @elseif($linkStatus === 'converted')
          <div class="text-[11px] text-blue-800">
            @if($infoLink->convertedBlotter)
              Converted to Blotter Entry:
              <a href="{{ route('admin.blotter.show', $infoLink->convertedBlotter) }}" class="font-bold underline">{{ $infoLink->convertedBlotter->blotter_number }}</a>
            @elseif($infoLink->convertedComplaint)
              Converted to Complaint Intake:
              <a href="{{ route('admin.complaints.show', $infoLink->convertedComplaint) }}" class="font-bold underline">{{ $infoLink->convertedComplaint->complaint_number ?: '#'.$infoLink->convertedComplaint->id }}</a>
            @endif
          </div>
        @endif
      </div>
    @endforeach
  </div>
@endif
