<section class="min-w-0 space-y-4">
  {{-- Instruction / Endorsement Callout from Barangay --}}
  @if($referral->referral_text)
    <div class="rounded-xl border border-amber-300 bg-amber-50/80 p-3.5 shadow-2xs">
      <div class="flex items-start gap-2.5">
        <i class="fa-solid fa-bullhorn text-amber-600 text-sm mt-0.5 shrink-0"></i>
        <div class="min-w-0 flex-1">
          <h3 class="text-xs font-bold uppercase tracking-wider text-amber-950">
            Referral Endorsement
          </h3>
          <p class="mt-1 whitespace-pre-wrap break-words text-xs font-medium text-amber-900 leading-relaxed m-0">
            {{ $referral->referral_text }}
          </p>
        </div>
      </div>
    </div>
  @endif

  <p class="text-xs text-slate-500 m-0">
    Dispatched {{ $referral->sent_at ? \Carbon\Carbon::parse($referral->sent_at)->format('M j, Y g:i A') : 'Date unavailable' }}
  </p>

  {{-- Two-card Info Grid (Mirroring assignments/show) --}}
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
    {{-- Card 1: Category & Matter --}}
    <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3 space-y-1">
      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Referral Category / Matter</span>
      <div class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
        <i class="fa-solid fa-tag text-blue-600 text-[11px]"></i>
        <span>{{ $referral->report?->category?->name ?? ($referral->case ? 'Barangay Case' : 'Community Concern') }}</span>
      </div>
      <div class="text-[11px] text-slate-500">
        Forwarded by: <strong>{{ setting('barangay.name', 'Barangay Calarian') }}</strong>
      </div>
    </div>

    {{-- Card 2: Urgency Level & Location --}}
    <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3 space-y-1">
      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Urgency Level</span>
      <div class="text-xs font-bold text-slate-900 flex items-center gap-1.5">
        <span class="h-2 w-2 rounded-full {{ in_array($referral->report?->urgency, ['High', 'Critical']) ? 'bg-red-500' : 'bg-blue-500' }}"></span>
        <span>{{ $referral->report?->urgency ?? 'Normal Priority' }}</span>
      </div>
      <div class="text-[11px] text-slate-500">
        Location: <strong>{{ $referral->report?->purok?->name ?? 'Calarian' }}</strong>
      </div>
    </div>
  </div>

  {{-- Second Grid: Case Numbers & Follow-up Target --}}
  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
    <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3 space-y-1">
      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Agency Case / Blotter No.</span>
      <div class="text-xs font-bold text-slate-900">
        {{ $referral->agency_reference_no ?: 'None recorded' }}
      </div>
      <div class="text-[11px] text-slate-500">
        Tracking: <strong class="font-mono text-slate-700">{{ $referral->report?->tracking_code ?? $referral->case?->case_number ?? 'N/A' }}</strong>
      </div>
    </div>

    <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-3 space-y-1">
      <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Follow-up Target</span>
      <div class="text-xs font-bold text-slate-900">
        {{ $referral->follow_up_at ? \Carbon\Carbon::parse($referral->follow_up_at)->format('M d, Y') : 'None scheduled' }}
      </div>
      @if($referral->expected_completion_date)
        <div class="text-[11px] text-slate-500">
          Target: <strong>{{ $referral->expected_completion_date->format('M d, Y') }}</strong>
        </div>
      @endif
    </div>
  </div>

  {{-- Case / Report Incident Details --}}
  @if($referral->report)
    @include('admin.reports.partials.review.review-incident-description', ['assignmentEvidence' => true, 'report' => $referral->report])

    @if(filled($referral->report->staff_description) && $referral->report->staff_description !== $referral->report->description)
      <div>
        <h3 class="mb-1.5 text-[11px] font-bold uppercase tracking-wider text-slate-500">Reviewed description</h3>
        <p class="m-0 whitespace-pre-wrap break-words rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs leading-relaxed text-slate-800 sm:text-sm">{{ $referral->report->staff_description }}</p>
      </div>
    @endif

    @include('admin.reports.partials.review.review-location', ['assignmentEvidence' => true, 'report' => $referral->report])
  @elseif($referral->case)
    <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1.5">
      <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Barangay Case Dossier</h3>
      <p class="text-xs text-slate-800 m-0">Case Number: <strong class="font-mono">{{ $referral->case->case_number }}</strong></p>
      <p class="text-xs text-slate-600 m-0">Subject: {{ $referral->case->title ?? 'Endorsed formal case' }}</p>
    </div>
  @endif

  {{-- Referral & Case Dossier Attachments --}}
  <div class="pt-3 border-t border-slate-100 space-y-3">
    <div class="flex items-center justify-between">
      <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Case Documents &amp; Attachments</h3>
      <span class="text-[11px] text-slate-400">{{ $referral->attachments->count() }} attached</span>
    </div>

    @if($referral->attachments->isEmpty())
      <p class="text-xs text-slate-400 italic py-2 text-center m-0">No documents attached to this referral.</p>
    @else
      <ul class="divide-y divide-slate-100 text-xs">
        @foreach($referral->attachments as $att)
          <li class="py-2.5 flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <i class="fa-solid fa-file-pdf text-red-500 text-base"></i>
              <div>
                <span class="break-all font-bold text-slate-800">{{ $att->label }}</span>
                <span class="block text-[11px] text-slate-400">Uploaded {{ $att->created_at->format('M d, Y h:i A') }}</span>
              </div>
            </div>
            <a href="{{ route('agency.referrals.attachments.download', [$referral, $att]) }}" data-turbo="false" class="inline-flex items-center gap-1 rounded-lg border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-xs">
              <i class="fa-solid fa-download"></i> Download
            </a>
          </li>
        @endforeach
      </ul>
    @endif

    {{-- Upload Additional Document Form --}}
    @if($referral->status !== 'closed' && $referral->status !== 'returned_to_staff')
      <form method="POST" action="{{ route('agency.referrals.attachments.upload', $referral) }}" enctype="multipart/form-data" class="mt-3 pt-3 border-t border-slate-100 space-y-2 text-xs">
        @csrf
        <label class="block font-semibold text-slate-700">Upload Agency Attachment / Inspection Report</label>
        <div class="grid grid-cols-1 gap-2">
          <input type="text" name="label" required placeholder="Document label / title..." class="rounded-lg border border-slate-300 bg-white p-2 text-xs text-slate-800 focus:outline-none focus:ring-1 focus:ring-blue-500">
          <input type="file" name="file" required class="min-w-0 w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100">
        </div>
        <div class="text-right pt-1">
          <button type="submit" class="btn btn-navy inline-flex items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold shadow-2xs">
            <i class="fa-solid fa-upload text-[10px]"></i>
            <span>Upload Document</span>
          </button>
        </div>
      </form>
    @endif
  </div>
</section>
