      {{-- ============================================================= --}}
      {{-- STEP 3 PANEL: WORK & RESOLVE                                  --}}
      {{-- ============================================================= --}}
      <div class="rw-step-panel rw-fade-in p-5 space-y-4" data-workspace-panel="3" @if($defaultWorkspaceStep !== 3) hidden @endif>
        @if(! $isAfterRoute && ! $emergencyActionOnly)
          <div class="rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center space-y-2.5">
            <div class="text-sm font-bold text-slate-800">Report Not Yet Routed</div>
            <p class="text-xs text-slate-600 max-w-md mx-auto m-0">
              Complete Step 1 (Review &amp; Triage) and Step 2 (Route &amp; Assign) first before logging field progress or resolution proof.
            </p>
            <button type="button" class="rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-4 py-2 transition"
                    onclick="document.querySelector('[data-workspace-step=\'2\']').click()">
              Go to Route &amp; Assign
            </button>
          </div>
        @elseif($emergencyActionOnly)
          <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-xs text-rose-900 space-y-2">
            <strong>Emergency Handling Required</strong>
            <p class="m-0">Use the emergency banner above to either mark as <em>Not an emergency</em>, <em>Handle Locally (Tanod Response)</em>, or redirect to 911 via <em>Take No Action</em>.</p>
          </div>
        @else
          @php
            $showAssignment = in_array($report->status, ['routed', 'in_progress', 'on_hold', 'needs_info', 'awaiting_confirmation', 'resolved'], true)
                && !$report->activeReferral;
          @endphp
          @unless($showAssignment)
          {{-- Active Work Header Strip --}}
          <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 flex flex-wrap items-center justify-between gap-2">
            <div class="text-xs text-slate-800">
              <div class="font-bold text-sm text-slate-900">{{ $report->assignee?->position_label ?? 'Barangay Staff' }}</div>
              <div>Assigned to: <strong>{{ $report->assignee?->name ?? 'Unassigned' }}</strong> · {{ $report->category?->name ?? 'Uncategorized' }} · {{ $report->urgency ?? 'Normal' }}</div>
            </div>
            <div class="flex items-center gap-2">
              <x-status-badge :status="$report->status" />
              @if($report->due_at)
                <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $isOverdue ? 'bg-rose-100 text-rose-800' : 'bg-white text-blue-700 border border-blue-200' }}">
                  {{ $isOverdue ? 'Overdue' : 'Due '.$report->due_at->format('M d') }}
                </span>
              @endif
            </div>
          </div>
          @endunless

          @if($showAssignment)
            @include('admin.reports.partials.review.internal-assignment')
            @if(auth()->user()?->hasPermission('reports.assign'))
              <dialog id="reassign-concern" class="rounded-xl border border-slate-200 p-4 backdrop:bg-slate-900/40">
                <form method="POST" action="{{ route('admin.reports.assign', $report) }}" class="space-y-3">
                  @csrf
                  @method('PATCH')
                  <label for="reassign-person" class="block text-sm font-semibold">New assignee</label>
                  <select id="reassign-person" name="assigned_to" required class="w-full rounded-lg border border-slate-300 p-2 text-sm">
                    <option value="">Select an assignee</option>
                    @foreach($staffUsers->where('id', '!=', $report->assigned_to) as $member)
                      <option value="{{ $member->id }}">{{ $member->name }}@if($member->position_label) ({{ $member->position_label }})@endif</option>
                    @endforeach
                  </select>
                  <label for="reassign-reason" class="block text-sm font-semibold">Reason for reassignment</label>
                  <textarea id="reassign-reason" name="assign_reason" required maxlength="500" class="w-full rounded-lg border border-slate-300 p-2 text-sm"></textarea>
                  <button type="button" class="btn btn-small btn-outline" onclick="this.closest('dialog').close()">Cancel</button>
                  <button class="btn btn-small btn-navy">Reassign</button>
                </form>
              </dialog>
            @endif
          @endif

          @if($report->status === 'awaiting_confirmation')
            @if(setting('closure_mode', 'resident_confirmation') === 'staff_verification')
              @if($report->activeReferral)
                @include('admin.reports.partials.review.verify-assignment')
              @endif
            @else
            <div class="rounded-xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900">
              Waiting for the resident to confirm the resolution on the tracking page.
            </div>
            @if($report->due_at && $report->due_at->copy()->addDays($autoCloseDays)->isPast() && auth()->user()?->role === 'admin')
              <form method="POST" action="{{ route('admin.reports.close', $report) }}" class="rounded-xl border border-slate-200 p-4 space-y-2" data-prevent-double-submit>
                @csrf
                <label for="close-justification" class="block text-xs font-bold text-slate-700">Manual Resolution Justification <span class="text-rose-600">*</span></label>
                <textarea id="close-justification" name="justification" rows="2" required minlength="10" maxlength="1000" class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">{{ old('justification') }}</textarea>
                <button type="submit" class="rounded-xl bg-slate-800 text-white text-xs font-bold px-3.5 py-2" data-submit-once>Finalize resolution</button>
              </form>
            @endif

            @endif

          @elseif($report->status === 'referred' || $report->activeReferral)
            @php
              $referral = $report->activeReferral;
              $referralOffice = $referral?->partnerAgency;
              $isAgencyDeactivated = $referral && $referral->isInSystem() && ! $referral->hasActiveLinkedAccount();
              $isUnacknowledgedDue = $referral && $referral->isInSystem() && ! $referral->acknowledged_at && $referral->sent_at && $referral->sent_at->addDays(3)->isPast();
              $isOverdue = $referral && $referral->expected_completion_date && $referral->expected_completion_date->isPast() && in_array($referral->status, ['sent', 'acknowledged', 'action_taken', 'on_hold']);
            @endphp
            @if($referral && $referral->isInSystem())
              <div class="rounded-xl border border-indigo-200 bg-indigo-50/40 p-4 space-y-4" data-referral-panel data-letter="{{ $referral->referral_text }}">
                {{-- Header with REF, Agency, Badges, and Print Button --}}
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-indigo-100 pb-3">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-xs font-bold text-indigo-800 bg-white border border-indigo-200 px-2 py-0.5 rounded">{{ $referral->reference_no }}</span>
                    <strong class="text-xs text-slate-900">{{ $referral->agencyDisplayName() }}</strong>
                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                      <i class="fa-solid fa-cloud text-[9px]"></i> In-System Referral
                    </span>
                    @if($isUnacknowledgedDue)
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800 border border-amber-200">
                        <i class="fa-solid fa-clock text-[9px]"></i> Unacknowledged — follow-up due
                      </span>
                    @endif
                    @if($isOverdue)
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-100 text-rose-800 border border-rose-200">
                        <i class="fa-solid fa-triangle-exclamation text-[9px]"></i> Overdue
                      </span>
                    @endif
                  </div>
                  <div class="flex items-center gap-2">
                    <button type="button" onclick="document.getElementById('editReferralLetterModal').showModal()" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold px-2.5 py-1.5 shadow-xs">
                      <i class="fa-solid fa-file-lines mr-1"></i> Edit Endorsement (v{{ count($referral->letter_versions ?? []) ?: 1 }})
                    </button>
                    <a class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3 py-1.5 shadow-xs" href="{{ route('admin.referrals.letter', $referral) }}" target="_blank" rel="noopener" data-turbo="false">
                      <i class="fa-solid fa-print mr-1" aria-hidden="true"></i> Print / Save as PDF
                    </a>
                  </div>
                </div>

                {{-- Deactivated Alert --}}
                @if($isAgencyDeactivated)
                  <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 text-xs flex items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                      <i class="fa-solid fa-triangle-exclamation text-rose-600 text-sm"></i>
                      <span>Agency has no active accounts. Consider switching to manual tracking.</span>
                    </div>
                    <form method="POST" action="{{ route('admin.referrals.switch-to-manual', $referral) }}">
                      @csrf
                      <button type="submit" class="px-2.5 py-1 rounded bg-rose-600 text-white font-bold hover:bg-rose-700 transition">
                        Switch to manual
                      </button>
                    </form>
                  </div>
                @endif

                {{-- Progress Stepper: Sent -> Acknowledged by [name] -> In Progress -> Resolved --}}
                @php
                  $isSent = (bool) $referral->sent_at;
                  $isAck = (bool) $referral->acknowledged_at;
                  $isInProgress = in_array($referral->status, ['action_taken', 'on_hold', 'closed']) || in_array($report->status, ['in_progress', 'for_verification', 'awaiting_confirmation', 'resolved']);
                  $isResolved = $referral->outcome === 'resolved' || in_array($report->status, ['for_verification', 'awaiting_confirmation', 'resolved']);
                @endphp
                <x-resolution-pipeline :stages="[
                    ['label' => 'Sent', 'done' => $isSent, 'detail' => $referral->sent_at?->format('M d, Y') ?? 'Pending'],
                    ['label' => 'Acknowledged', 'done' => $isAck, 'detail' => $isAck ? 'by '.($referral->handler?->name ?? 'Agency') : 'Pending'],
                    ['label' => 'In Progress', 'done' => $isInProgress, 'detail' => $referral->status === 'on_hold' ? 'On Hold' : ($isInProgress ? 'Under Action' : 'Pending'), 'tone' => $referral->status === 'on_hold' ? 'text-amber-600 font-semibold' : ''],
                    ['label' => 'Resolved', 'done' => $isResolved, 'detail' => $report->status === 'for_verification' ? 'For Verification' : ($isResolved ? 'Completed' : 'Pending'), 'tone' => $report->status === 'for_verification' ? 'text-blue-600 font-semibold' : ''],
                ]" agency />

                <x-updates-feed :entries="$referral->updates" actor="Agency" :source="$referral->agencyDisplayName()" />

                {{-- Staff Actions Bar --}}
                <div class="pt-2 flex items-center justify-between gap-2 flex-wrap">
                  <div class="flex items-center gap-2 flex-wrap">
                    {{-- Withdraw referral --}}
                    <button type="button" onclick="document.getElementById('withdrawReferralModal').showModal()" class="px-3 py-1.5 rounded-lg border border-rose-300 text-rose-700 bg-white hover:bg-rose-50 text-xs font-semibold shadow-xs">
                      <i class="fa-solid fa-ban mr-1"></i> Withdraw referral
                    </button>

                    {{-- Switch to manual --}}
                    <form method="POST" action="{{ route('admin.referrals.switch-to-manual', $referral) }}" onsubmit="return confirm('Switch tracking of this referral to manual mode?');">
                      @csrf
                      <button type="submit" class="px-3 py-1.5 rounded-lg border border-slate-300 text-slate-700 bg-white hover:bg-slate-50 text-xs font-semibold shadow-xs">
                        <i class="fa-solid fa-arrows-rotate mr-1"></i> Switch to manual tracking
                      </button>
                    </form>

                    {{-- Message agency directly --}}
                    <button type="button" onclick="document.getElementById('coordinationMessageModal').showModal()" class="px-3 py-1.5 rounded-lg border border-blue-300 text-blue-700 bg-white hover:bg-blue-50 text-xs font-semibold shadow-xs">
                      <i class="fa-solid fa-comment-dots mr-1"></i> Message agency
                    </button>
                  </div>

                  <div class="flex items-center gap-2">
                    {{-- If awaiting verification: Verify and Close OR Return for Rework --}}
                    @if($report->status === 'for_verification' || ($referral->status === 'action_taken' && $referral->outcome === 'resolved'))
                      <button type="button" onclick="document.getElementById('returnReworkModal').showModal()" class="px-3 py-1.5 rounded-lg border border-amber-300 text-amber-800 bg-white hover:bg-amber-50 text-xs font-semibold shadow-xs">
                        <i class="fa-solid fa-rotate-left mr-1"></i> Return for rework
                      </button>
                      <form method="POST" action="{{ route('admin.referrals.verify-and-close', $referral) }}" onsubmit="return confirm('Confirm agency resolution and mark report as resolved?');">
                        @csrf
                        <button type="submit" class="px-4 py-1.5 rounded-lg bg-emerald-600 text-white hover:bg-emerald-700 text-xs font-bold shadow-xs">
                          <i class="fa-solid fa-check-double mr-1"></i> Verify &amp; Close
                        </button>
                      </form>
                    @endif
                  </div>
                </div>
              </div>

              {{-- Modals for in-system referral actions --}}
              <dialog id="withdrawReferralModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-md w-full">
                <div class="p-5 bg-white">
                  <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-slate-900">Withdraw Referral</h4>
                    <button type="button" onclick="document.getElementById('withdrawReferralModal').close()" class="text-slate-400 hover:text-slate-600">&times;</button>
                  </div>
                  <form method="POST" action="{{ route('admin.referrals.withdraw', $referral) }}" class="space-y-3 mt-3">
                    @csrf
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Reason for Withdrawal *</label>
                      <textarea name="reason" rows="3" required class="w-full text-xs rounded-lg border-slate-300" placeholder="Why is this referral being withdrawn?"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                      <button type="button" onclick="document.getElementById('withdrawReferralModal').close()" class="px-3 py-1.5 text-xs text-slate-600">Cancel</button>
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-rose-600 text-white text-xs font-bold">Withdraw Referral</button>
                    </div>
                  </form>
                </div>
              </dialog>

              <dialog id="returnReworkModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-md w-full">
                <div class="p-5 bg-white">
                  <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-slate-900">Return to Agency for Rework</h4>
                    <button type="button" onclick="document.getElementById('returnReworkModal').close()" class="text-slate-400 hover:text-slate-600">&times;</button>
                  </div>
                  <form method="POST" action="{{ route('admin.referrals.return-rework', $referral) }}" class="space-y-3 mt-3">
                    @csrf
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Instructions for Rework *</label>
                      <textarea name="reason" rows="3" required class="w-full text-xs rounded-lg border-slate-300" placeholder="Detail what is missing or requires further action..."></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                      <button type="button" onclick="document.getElementById('returnReworkModal').close()" class="px-3 py-1.5 text-xs text-slate-600">Cancel</button>
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-amber-600 text-white text-xs font-bold">Send Back for Rework</button>
                    </div>
                  </form>
                </div>
              </dialog>

              <dialog id="editReferralLetterModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-2xl w-full">
                <div class="p-6 bg-white">
                  <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div>
                      <h4 class="text-sm font-bold text-slate-900">Edit Referral Endorsement Letter</h4>
                      <p class="text-xs text-slate-500">Updating creates a new version in letter history without overwriting version 1.</p>
                    </div>
                    <button type="button" onclick="document.getElementById('editReferralLetterModal').close()" class="text-slate-400 hover:text-slate-600">&times;</button>
                  </div>
                  <form method="POST" action="{{ route('admin.referrals.update-letter', $referral) }}" class="space-y-3 mt-4">
                    @csrf
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Endorsement Letter Text *</label>
                      <textarea name="referral_text" rows="8" required class="w-full text-xs font-mono rounded-lg border-slate-300 p-3">{{ $referral->referral_text }}</textarea>
                    </div>
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Reason for Revision (Optional)</label>
                      <input type="text" name="reason" class="w-full text-xs rounded-lg border-slate-300" placeholder="e.g. Corrected department address and added reference memo">
                    </div>
                    <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                      <button type="button" onclick="document.getElementById('editReferralLetterModal').close()" class="px-3 py-1.5 text-xs text-slate-600">Cancel</button>
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-bold">Save New Version</button>
                    </div>
                  </form>
                </div>
              </dialog>

              <dialog id="coordinationMessageModal" class="rounded-2xl p-0 backdrop:bg-slate-900/40 shadow-2xl border border-slate-100 max-w-md w-full">
                <div class="p-5 bg-white">
                  <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <h4 class="text-sm font-bold text-slate-900">Message to {{ $referral->agencyDisplayName() }}</h4>
                    <button type="button" onclick="document.getElementById('coordinationMessageModal').close()" class="text-slate-400 hover:text-slate-600">&times;</button>
                  </div>
                  <form method="POST" action="{{ route('admin.referrals.messages.store', $referral) }}" class="space-y-3 mt-3">
                    @csrf
                    <div>
                      <label class="block text-xs font-semibold text-slate-700 mb-1">Message Content *</label>
                      <textarea name="body" rows="3" required class="w-full text-xs rounded-lg border-slate-300" placeholder="Type coordination message to agency..."></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                      <button type="button" onclick="document.getElementById('coordinationMessageModal').close()" class="px-3 py-1.5 text-xs text-slate-600">Cancel</button>
                      <button type="submit" class="px-3 py-1.5 rounded-lg bg-blue-600 text-white text-xs font-bold">Send Message</button>
                    </div>
                  </form>
                </div>
              </dialog>
            @elseif($referral)
              <div class="rounded-xl border border-indigo-200 bg-indigo-50/40 p-4 space-y-3" data-referral-panel data-letter="{{ $referral->referral_text }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                  <div class="flex items-center gap-2 flex-wrap">
                    <span class="font-mono text-xs font-bold text-indigo-800 bg-white border border-indigo-200 px-2 py-0.5 rounded">{{ $referral->reference_no }}</span>
                    <strong class="text-xs text-slate-900">{{ $referralOffice?->name ?? 'Unknown agency' }}</strong>
                  </div>
                  <a class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3 py-1.5" href="{{ route('admin.referrals.letter', $referral) }}" target="_blank" rel="noopener" data-turbo="false">
                    <i class="fa-solid fa-print mr-1" aria-hidden="true"></i> Print / Save as PDF
                  </a>
                </div>
                @if($referral->status === 'prepared')
                  <form method="POST" action="{{ route('admin.referrals.mark-sent', $referral) }}" class="space-y-2" data-prevent-double-submit>
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      <input type="date" name="sent_at" value="{{ now()->toDateString() }}" class="h-9 rounded-lg border border-slate-300 bg-white px-2.5 text-xs">
                      <select name="sent_via" class="h-9 rounded-lg border border-slate-300 bg-white px-2.5 text-xs">
                        <option value="">Sent via (optional)</option>
                        @foreach(\App\Models\Referral::SENT_VIA as $sentViaKey => $sentViaLabel)
                          <option value="{{ $sentViaKey }}">{{ $sentViaLabel }}</option>
                        @endforeach
                      </select>
                    </div>
                    <button type="submit" class="rounded-lg bg-blue-600 text-white text-xs font-bold px-3.5 py-1.5" data-submit-once>Mark as sent</button>
                  </form>
                @elseif($referral->isOpen())
                  <form method="POST" action="{{ route('admin.referrals.updates.store', $referral) }}" enctype="multipart/form-data" class="space-y-2" data-prevent-double-submit>
                    @csrf
                    <textarea name="note" rows="2" required maxlength="2000" placeholder="What the agency reported..." class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs"></textarea>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                      <select name="channel" required class="h-9 rounded-lg border border-slate-300 bg-white px-2.5 text-xs">
                        @foreach(\App\Models\Referral::CHANNELS as $channelKey => $channelLabel)
                          <option value="{{ $channelKey }}">{{ $channelLabel }}</option>
                        @endforeach
                      </select>
                      <select name="status" class="h-9 rounded-lg border border-slate-300 bg-white px-2.5 text-xs">
                        <option value="">Keep current status</option>
                        @foreach(\App\Models\Referral::UPDATE_TARGET_STATUSES as $updateStatus)
                          <option value="{{ $updateStatus }}">{{ \App\Models\Referral::STATUSES[$updateStatus] ?? $updateStatus }}</option>
                        @endforeach
                      </select>
                    </div>
                    <div class="flex items-center justify-between gap-2">
                      <button type="submit" class="rounded-lg bg-blue-600 text-white text-xs font-bold px-3 py-1.5" data-submit-once>Log update</button>
                      <button type="button" class="rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-bold px-3 py-1.5" data-open-dialog="close-referral-modal">Close referral</button>
                    </div>
                  </form>

                  <dialog id="close-referral-modal" class="review-modal" @if($errors->has('outcome')) data-open-on-load @endif>
                    <form method="POST" action="{{ route('admin.referrals.close', $referral) }}" data-prevent-double-submit>
                      @csrf
                      <header class="review-modal-header">
                        <strong><i class="fa-solid fa-circle-check" aria-hidden="true"></i> Close referral</strong>
                        <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
                      </header>
                      <div class="review-modal-body space-y-2">
                        <select name="outcome" required class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs">
                          @foreach(\App\Models\Referral::OUTCOMES as $outcomeKey => $outcomeLabel)
                            <option value="{{ $outcomeKey }}">{{ $outcomeLabel }}</option>
                          @endforeach
                        </select>
                        <textarea name="note" rows="3" required maxlength="2000" placeholder="Summarize the final outcome..." class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"></textarea>
                      </div>
                      <footer class="review-modal-footer">
                        <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
                        <button type="submit" class="review-button review-button-primary" data-submit-once>Close referral</button>
                      </footer>
                    </form>
                  </dialog>
                @endif
              </div>
            @endif

          @elseif(in_array($report->status, ['resolved', 'no_action'], true))
            @if($report->status === 'resolved')
              <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-xs text-emerald-900 space-y-1">
                <div class="font-bold">Resolved @if($report->resolved_at) on {{ $report->resolved_at->format('M j, Y g:i A') }} @endif</div>
                @if($report->satisfaction_rating)
                  <div>Resident rating: <strong>{{ $report->satisfaction_rating }} / 5</strong> @if($report->satisfaction_comment) — “{{ $report->satisfaction_comment }}” @endif</div>
                @endif
              </div>
            @endif
            <form method="POST" action="{{ route('admin.reports.reopen', $report) }}" class="rounded-xl border border-slate-200 p-4 space-y-2" data-prevent-double-submit>
              @csrf
              <label for="reopen-reason" class="block text-xs font-bold text-slate-700">Reason for reopening</label>
              <textarea id="reopen-reason" name="reason" rows="2" required minlength="5" maxlength="1000" placeholder="Explain why this report is being reopened..." class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">{{ old('reason') }}</textarea>
              <button type="submit" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-3.5 py-2" data-submit-once>Reopen report</button>
            </form>
          @elseif($report->status === 'merged')
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-700 space-y-2">
              <p class="m-0">This report was merged as a duplicate.</p>
              <button type="button" class="rounded-lg border border-slate-300 bg-white text-slate-700 text-xs font-bold px-3 py-1.5" data-open-dialog="unmerge-modal">Unmerge report</button>
            </div>
          @endif
        @endif
</div>
