@extends('layouts.agency')

@section('title', isset($report) ? $report->tracking_code : 'Referral: ' . $referral->reference_no)
@section('page-heading', isset($report) ? 'Assigned concern' : 'Referral ' . $referral->reference_no)

@section('content')
@if(isset($report))
  @include('assignments.show')
@else
<div class="space-y-6">
  <div class="flex items-center justify-between">
    <a href="{{ route('agency.referrals.index') }}" class="text-xs font-semibold text-slate-500 hover:text-slate-900 inline-flex items-center">
      <i class="fa-solid fa-arrow-left mr-1.5"></i> Back to Referrals
    </a>

    <div class="flex items-center gap-2">
      <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold shadow-sm transition">
        <i class="fa-solid fa-print"></i>
        <span>Print / Save as PDF</span>
      </button>

      @if($referral->status === 'sent')
        <x-ui.badge variant="warning">Awaiting Acknowledgment</x-ui.badge>
      @elseif($referral->status === 'acknowledged')
        <x-ui.badge variant="info">Acknowledged</x-ui.badge>
      @elseif($referral->status === 'action_taken' || $referral->status === 'in_progress')
        <x-ui.badge variant="success">Action In Progress</x-ui.badge>
      @elseif($referral->status === 'on_hold')
        <x-ui.badge variant="warning">On Hold</x-ui.badge>
      @elseif($referral->status === 'returned_to_staff')
        <x-ui.badge variant="danger">Returned to Barangay</x-ui.badge>
      @elseif($referral->status === 'closed')
        <x-ui.badge variant="neutral">Closed ({{ ucfirst($referral->outcome ?? 'Resolved') }})</x-ui.badge>
      @else
        <x-ui.badge variant="neutral">{{ ucfirst($referral->status) }}</x-ui.badge>
      @endif
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    {{-- Left 2 cols: Referral Details & Thread --}}
    <div class="lg:col-span-2 space-y-6">
      <x-ui.card>
        <div class="border-b border-slate-200 pb-4 mb-4">
          <div class="flex items-center justify-between flex-wrap gap-2">
            <span class="text-xs font-semibold uppercase tracking-wider text-blue-600">Official Referral Matter</span>
            <span class="font-mono text-xs font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-2 py-0.5 rounded">
              Ref: {{ $referral->reference_no }}
            </span>
          </div>
          <h2 class="text-lg font-bold text-slate-900 mt-1">
            {{ $referral->report?->category?->name ?? 'Community Concern' }}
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
        <dl class="grid grid-cols-1 sm:grid-cols-3 gap-4 mt-6 pt-4 border-t border-slate-200 text-xs">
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
      </x-ui.card>

      {{-- Referral & Case Dossier Attachments --}}
      <x-ui.card>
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
              <li class="py-2.5 flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <i class="fa-solid fa-file-pdf text-red-500 text-base"></i>
                  <div>
                    <span class="font-bold text-slate-800">{{ $att->label }}</span>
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
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <input type="text" name="label" required placeholder="Document label / title..." class="rounded border border-slate-300 p-1.5 text-xs">
              <input type="file" name="file" required class="rounded border border-slate-300 p-1 text-xs bg-slate-50">
            </div>
            <div class="text-right pt-1">
              <button type="submit" class="rounded bg-blue-600 px-3 py-1 font-semibold text-white hover:bg-blue-700">
                <i class="fa-solid fa-upload mr-1"></i> Upload Document
              </button>
            </div>
          </form>
        @endif
      </x-ui.card>

      {{-- Progress & Messages Timeline --}}
      <x-ui.card>
        <div class="border-b border-slate-200 pb-3 mb-4">
          <h3 class="text-sm font-bold text-slate-900">Updates & Communication Log</h3>
          <p class="text-xs text-slate-500">Record of agency updates and correspondence with barangay staff.</p>
        </div>

        <div class="space-y-4">
          @forelse($referral->updates as $update)
            <div class="p-3.5 rounded-xl border border-slate-200 bg-white text-xs space-y-1.5 shadow-sm">
              <div class="flex items-center justify-between text-slate-500">
                <span class="font-semibold text-slate-800">
                  <i class="fa-solid fa-user-circle mr-1 text-slate-400"></i>
                  {{ $update->user?->name ?? 'Agency Representative' }}
                </span>
                <span>{{ $update->created_at->format('M d, Y h:i A') }}</span>
              </div>
              @if($update->channel)
                <div>
                  <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-semibold bg-blue-50 text-blue-700">
                    Channel: {{ ucfirst(str_replace('_', ' ', $update->channel)) }}
                  </span>
                </div>
              @endif
              <p class="text-slate-700 whitespace-pre-line">{{ $update->note }}</p>
            </div>
          @empty
            <p class="text-xs text-slate-400 italic py-4 text-center">No updates recorded yet.</p>
          @endforelse
        </div>

        {{-- Send Message Form --}}
        @if($referral->status !== 'closed')
          <form method="POST" action="{{ route('agency.referrals.message', $referral) }}" class="mt-6 pt-4 border-t border-slate-200 space-y-3">
            @csrf
            <label for="message_body" class="block text-xs font-semibold text-slate-700">Send Note / Message to Barangay Staff</label>
            <textarea id="message_body" name="body" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm focus:border-blue-500 focus:ring-blue-500" placeholder="Type a message or inquiry..." required></textarea>
            <div class="text-right">
              <x-ui.button type="submit" variant="secondary" size="sm">
                <i class="fa-solid fa-paper-plane mr-1"></i> Send Note
              </x-ui.button>
            </div>
          </form>
        @endif
      </x-ui.card>
    </div>

    {{-- Right 1 col: Actions Card --}}
    <div class="space-y-6">
      <x-ui.card>
        <h3 class="text-base font-bold text-slate-900 mb-3">Agency Actions</h3>

        @if($referral->status === 'sent')
          {{-- Option 1: Acknowledge Receipt --}}
          <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3 mb-5 pb-5 border-b border-slate-200">
            @csrf
            <input type="hidden" name="action_type" value="acknowledge">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800">Acknowledge Receipt</h4>
            <p class="text-xs text-slate-600">Acknowledge that your department has received this referral and assign handler.</p>
            
            <x-ui.form-field name="agency_reference_no" label="Your Agency Case / Blotter No. (Optional)" :required="false">
              <input type="text" name="agency_reference_no" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="e.g. CCPO-2026-102">
            </x-ui.form-field>

            <x-ui.button type="submit" variant="primary" class="w-full justify-center">
              <i class="fa-solid fa-check-double mr-1.5"></i> Acknowledge Receipt
            </x-ui.button>
          </form>

          {{-- Option 2: Return to Barangay --}}
          <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3" onsubmit="return confirm('Return this referral to Barangay Calarian?');">
            @csrf
            <input type="hidden" name="action_type" value="return_to_barangay">
            <h4 class="text-xs font-bold uppercase tracking-wider text-rose-700">Return to Barangay</h4>
            <p class="text-xs text-slate-600">If this matter is beyond agency authority or requires rerouting, return with a required reason.</p>

            <x-ui.form-field name="note" label="Reason for Return" :required="true">
              <textarea name="note" rows="2" class="w-full rounded-lg border-rose-300 text-xs shadow-sm" placeholder="Explain why your office is returning this referral..." required></textarea>
            </x-ui.form-field>

            <x-ui.button type="submit" variant="danger" class="w-full justify-center">
              <i class="fa-solid fa-arrow-rotate-left mr-1.5"></i> Return to Barangay
            </x-ui.button>
          </form>

        @elseif(in_array($referral->status, ['acknowledged', 'action_taken', 'on_hold']))
          {{-- Action 1: Log Update --}}
          <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3 mb-5 pb-5 border-b border-slate-200">
            @csrf
            <input type="hidden" name="action_type" value="action_taken">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700">Log Progress Update</h4>

            <x-ui.form-field name="note" label="Public Message / Update Summary" :required="true">
              <textarea name="note" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="Details of inspection or response..." required></textarea>
            </x-ui.form-field>

            <div class="flex items-center gap-2 text-xs">
              <input type="hidden" name="visible_to_resident" value="0">
              <input type="checkbox" id="action_visible_to_resident" name="visible_to_resident" value="1" checked class="rounded border-slate-300 text-blue-600">
              <label for="action_visible_to_resident" class="font-medium text-slate-700">Visible to resident on tracking page</label>
            </div>

            <x-ui.form-field name="internal_note" label="Internal Note (Staff & Agency only)" :required="false">
              <textarea name="internal_note" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="Confidential coordination details..."></textarea>
            </x-ui.form-field>

            <x-ui.button type="submit" variant="primary" class="w-full justify-center">
              <i class="fa-solid fa-shield-halved mr-1.5"></i> Log Progress Update
            </x-ui.button>
          </form>

          {{-- Action 2: On Hold --}}
          <details class="mb-5 pb-5 border-b border-slate-200 group">
            <summary class="text-xs font-bold uppercase tracking-wider text-amber-700 cursor-pointer list-none flex items-center justify-between">
              <span>Place on Hold</span>
              <i class="fa-solid fa-chevron-down text-slate-400 group-open:rotate-180 transition-transform"></i>
            </summary>
            <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3 mt-3">
              @csrf
              <input type="hidden" name="action_type" value="on_hold">
              <x-ui.form-field name="reason" label="Reason for Delay / Hold" :required="true">
                <textarea name="reason" rows="2" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" placeholder="Why is this matter on hold..." required></textarea>
              </x-ui.form-field>

              <x-ui.form-field name="expected_completion_date" label="Expected Completion Date" :required="true">
                <input type="date" name="expected_completion_date" min="{{ date('Y-m-d') }}" class="w-full rounded-lg border-slate-300 text-xs shadow-sm" required>
              </x-ui.form-field>

              <x-ui.button type="submit" variant="warning" class="w-full justify-center">
                <i class="fa-solid fa-pause mr-1.5"></i> Place on Hold
              </x-ui.button>
            </form>
          </details>

          {{-- Action 3: Mark Resolved --}}
          <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" enctype="multipart/form-data" class="space-y-3 mb-5 pb-5 border-b border-slate-200">
            @csrf
            <input type="hidden" name="action_type" value="mark_resolved">
            <h4 class="text-xs font-bold uppercase tracking-wider text-emerald-700">Mark Resolved</h4>

            <x-ui.form-field name="note" label="Resolution Note *" :required="true">
              <textarea name="note" rows="2" class="w-full rounded-lg border-emerald-300 text-xs shadow-sm" placeholder="Detail the actions taken to fix or resolve this concern..." required></textarea>
            </x-ui.form-field>

            <x-ui.form-field name="proof_photo" label="Proof of Completion (Optional Photo)" :required="false">
              <input type="file" name="proof_photo" accept="image/*" class="w-full rounded-lg border-slate-300 text-xs bg-slate-50 p-1">
            </x-ui.form-field>

            <x-ui.button type="submit" variant="success" class="w-full justify-center" onclick="return confirm('Submit this concern as resolved?')">
              <i class="fa-solid fa-circle-check mr-1.5"></i> Mark Resolved
            </x-ui.button>
          </form>

          {{-- Action 4: Return to Barangay (If needed during in-progress) --}}
          <details class="group">
            <summary class="text-xs font-semibold text-rose-600 hover:text-rose-800 cursor-pointer list-none flex items-center justify-between">
              <span>Return to Barangay</span>
              <i class="fa-solid fa-chevron-down text-slate-400 group-open:rotate-180 transition-transform"></i>
            </summary>
            <form method="POST" action="{{ route('agency.referrals.update', $referral) }}" class="space-y-3 mt-3" onsubmit="return confirm('Return this referral to Barangay Calarian?');">
              @csrf
              <input type="hidden" name="action_type" value="return_to_barangay">
              <x-ui.form-field name="note" label="Reason for Return" :required="true">
                <textarea name="note" rows="2" class="w-full rounded-lg border-rose-300 text-xs shadow-sm" placeholder="Reason for returning this referral..." required></textarea>
              </x-ui.form-field>

              <x-ui.button type="submit" variant="danger" size="sm" class="w-full justify-center">
                <i class="fa-solid fa-arrow-rotate-left mr-1"></i> Return to Barangay
              </x-ui.button>
            </form>
          </details>

        @elseif($referral->status === 'returned_to_staff')
          <div class="p-4 bg-amber-50 border border-amber-200 rounded-xl text-center text-xs text-amber-900">
            <i class="fa-solid fa-arrow-rotate-left text-amber-600 text-2xl mb-2 block"></i>
            <span class="font-bold">Returned to Barangay</span>
            <p class="text-[11px] text-amber-800 mt-1 mb-0">{{ $referral->returned_reason }}</p>
            <p class="text-[10px] text-slate-400 mt-2 mb-0 italic">This referral is read-only.</p>
          </div>

        @else
          <div class="p-4 bg-slate-50 rounded-xl text-center text-xs text-slate-500">
            <i class="fa-solid fa-circle-check text-emerald-500 text-2xl mb-2 block"></i>
            This referral is marked as <strong>Closed ({{ ucfirst($referral->outcome ?? 'Resolved') }})</strong>.
          </div>
        @endif
      </x-ui.card>
    </div>
  </div>
</div>
@endif
@endsection
