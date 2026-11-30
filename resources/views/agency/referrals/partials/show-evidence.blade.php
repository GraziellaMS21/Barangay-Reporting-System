<section class="min-w-0">
  <div class="border-b border-slate-200 pb-4 mb-4">
    <div class="flex items-center justify-between flex-wrap gap-2">
      <span class="text-xs font-semibold uppercase tracking-wider text-blue-600">Official Referral Matter</span>
      <span class="font-mono text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded">
        Ref: {{ $referral->reference_no }}
      </span>
    </div>
    <h2 class="text-lg font-bold text-slate-900 mt-1">
      {{ $referral->report?->category?->name ?? ($referral->case ? 'Barangay Case' : 'Community Concern') }}
    </h2>
    <p class="text-xs text-slate-500 mt-0.5">
      Tracking Code: <strong class="font-mono text-slate-700">{{ $referral->report?->tracking_code ?? $referral->case?->case_number ?? 'N/A' }}</strong> · Forwarded by {{ setting('barangay.name', 'Barangay Calarian') }} · Location: {{ $referral->report?->purok?->name ?? 'Calarian' }}
    </p>
  </div>

  <div class="text-sm text-slate-800 leading-relaxed bg-slate-50 p-4 rounded-xl border border-slate-200">
    <h3 class="text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Referral Endorsement Text</h3>
    <p class="whitespace-pre-line">{{ $referral->referral_text ?: 'Please review and take appropriate official action regarding this community matter.' }}</p>
  </div>

  {{-- Meta Grid --}}
  <dl class="grid grid-cols-1 sm:grid-cols-2 gap-4 mt-6 pt-4 border-t border-slate-200 text-xs">
    <div>
      <dt class="font-medium text-slate-400">Date Dispatched</dt>
      <dd class="mt-0.5 font-semibold text-slate-900">
        {{ $referral->sent_at ? \Carbon\Carbon::parse($referral->sent_at)->format('M d, Y h:i A') : '—' }}
      </dd>
    </div>
    <div>
      <dt class="font-medium text-slate-400">Agency Case / Docket No.</dt>
      <dd class="mt-0.5 font-semibold text-slate-900">
        {{ $referral->agency_reference_no ?: 'None recorded' }}
      </dd>
    </div>
    <div>
      <dt class="font-medium text-slate-400">Follow-up Target</dt>
      <dd class="mt-0.5 font-semibold text-slate-900">
        {{ $referral->follow_up_at ? \Carbon\Carbon::parse($referral->follow_up_at)->format('M d, Y') : '—' }}
      </dd>
    </div>
  </dl>
</section>

{{-- Referral & Case Dossier Attachments --}}
<section class="min-w-0">
  <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
    <div>
      <h3 class="text-sm font-bold text-slate-900">Case Documents & Attachments</h3>
      <p class="text-xs text-slate-500">Official case dossiers, CFA certifications, and supplementary evidence.</p>
    </div>
  </div>

  @if($referral->attachments->isEmpty())
    <p class="text-xs text-slate-400 italic py-3 text-center">No documents attached to this referral.</p>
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
          <a href="{{ route('agency.referrals.attachments.download', [$referral, $att]) }}" data-turbo="false" class="inline-flex items-center gap-1 rounded border border-slate-300 bg-white px-2.5 py-1 text-xs font-semibold text-slate-700 hover:bg-slate-50 shadow-sm">
            <i class="fa-solid fa-download"></i> Download
          </a>
        </li>
      @endforeach
    </ul>
  @endif

  {{-- Upload Additional Document Form --}}
  @if($referral->status !== 'closed')
    <form method="POST" action="{{ route('agency.referrals.attachments.upload', $referral) }}" enctype="multipart/form-data" class="mt-4 pt-3 border-t border-slate-100 space-y-2 text-xs">
      @csrf
      <label class="block font-semibold text-slate-700">Upload Agency Attachment / Inspection Report</label>
      <div class="grid grid-cols-1 gap-2">
        <input type="text" name="label" required placeholder="Document label / title..." class="rounded border border-slate-300 p-1.5 text-xs">
        <input type="file" name="file" required class="min-w-0 w-full rounded border border-slate-300 p-1 text-xs bg-slate-50">
      </div>
      <div class="text-right pt-1">
        <button type="submit" class="rounded bg-blue-600 px-3 py-1 font-semibold text-white hover:bg-blue-700">
          <i class="fa-solid fa-upload mr-1"></i> Upload Document
        </button>
      </div>
    </form>
  @endif
</section>
