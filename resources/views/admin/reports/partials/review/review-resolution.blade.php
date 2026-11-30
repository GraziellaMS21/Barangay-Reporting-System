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
          {{-- Active Work Header Strip --}}
          <div class="rounded-xl border border-blue-200 bg-blue-50/70 p-3.5 flex flex-wrap items-center justify-between gap-2">
            <div class="text-xs text-slate-800">
              <div class="font-bold text-sm text-slate-900">{{ $report->office?->name ?? 'Office not assigned' }}</div>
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

          @if(in_array($report->status, ['routed', 'in_progress', 'on_hold', 'needs_info'], true))
            @php
              $updateTypes = \App\Models\Report::UPDATE_TYPES;
              $defaultUpdateType = array_key_first($updateTypes);
              $selectedUpdateType = old('update_type', $defaultUpdateType);
              if (! isset($updateTypes[$selectedUpdateType])) {
                  $selectedUpdateType = $defaultUpdateType;
              }
              $selectedUpdateMeta = $updateTypes[$selectedUpdateType];
              $defaultUpdateMessage = old('message', $selectedUpdateMeta['template'] ?? '');
              $openResolutionForm = $errors->has('note') || $errors->has('proof_photos') || $errors->has('proof_photos.*');
            @endphp

            {{-- Log Progress Update --}}
            <form method="POST" action="{{ route('admin.reports.updates.store', $report) }}" enctype="multipart/form-data" class="rounded-xl border border-slate-200 p-4 space-y-3" data-prevent-double-submit>
              @csrf
              <div class="flex items-center justify-between gap-2 flex-wrap">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 m-0">Log Progress Update</h3>
                <div class="flex flex-wrap gap-1.5">
                  @foreach(['Work started' => 'Field crew on-site; work has started.', 'Inspection scheduled' => 'Site inspection has been scheduled.', 'Waiting on materials' => 'Waiting on required materials for repair.'] as $chipLabel => $chipMsg)
                    <button type="button" class="btn-quick-fill text-[11px] font-semibold px-2.5 py-1 rounded-full bg-slate-100 hover:bg-blue-50 text-slate-700 border border-slate-200 transition"
                            data-chip-target="update-message" data-chip-text="{{ $chipMsg }}">
                      {{ $chipLabel }}
                    </button>
                  @endforeach
                </div>
              </div>

              <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                <div>
                  <label for="update-type" class="block text-xs font-bold text-slate-700 mb-1">Update type</label>
                  <select id="update-type" name="update_type" required data-update-type-select class="w-full h-10 rounded-lg border border-slate-300 bg-white px-2.5 text-xs">
                    @foreach($updateTypes as $typeKey => $typeMeta)
                      <option value="{{ $typeKey }}" data-template="{{ $typeMeta['template'] }}" data-message-required="{{ $typeMeta['message_required'] ? '1' : '0' }}" @selected($selectedUpdateType === $typeKey)>
                        {{ $typeMeta['label'] }} ({{ \App\Models\Report::STATUSES[$typeMeta['status']] ?? $typeMeta['status'] }})
                      </option>
                    @endforeach
                  </select>
                </div>
                <div>
                  <label for="expected-completion-date" class="block text-xs font-bold text-slate-700 mb-1">Expected completion date <span class="text-slate-400 font-normal">(optional)</span></label>
                  <input id="expected-completion-date" type="date" name="expected_completion_date" min="{{ now()->toDateString() }}" value="{{ old('expected_completion_date') }}" class="w-full h-10 rounded-lg border border-slate-300 bg-white px-2.5 text-xs">
                </div>
              </div>

              <div>
                <label for="update-message" class="block text-xs font-bold text-slate-700 mb-1">
                  Message to resident <span class="text-slate-400 font-normal" data-update-message-optional>{{ $selectedUpdateMeta['message_required'] ? '(required)' : '(optional)' }}</span>
                </label>
                <textarea id="update-message" name="message" rows="2" maxlength="2000" data-update-message @if($selectedUpdateMeta['message_required']) required @endif
                          class="w-full rounded-lg border border-slate-300 px-3 py-2 text-xs">{{ $defaultUpdateMessage }}</textarea>
              </div>

              <div class="review-form-field">
                <label for="update-photos" class="block text-xs font-bold text-slate-700 mb-1">Progress photos <span class="text-slate-400 font-normal">(optional · max {{ $proofConfig['max_files'] }}, {{ round($proofConfig['max_size_kb'] / 1024) }} MB each)</span></label>
                <input id="update-photos" type="file" name="photos[]" multiple accept="{{ $proofConfig['accept'] }}"
                       data-proof-input data-max-files="{{ $proofConfig['max_files'] }}" data-max-size-kb="{{ $proofConfig['max_size_kb'] }}" class="text-xs">
                <ul class="review-proof-errors" data-proof-errors hidden></ul>
                <div class="review-proof-preview" data-proof-preview></div>
              </div>

              <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                <div class="w-full">
                  <label for="update-internal-note" class="block text-xs font-semibold">Internal note (optional)</label>
                  <textarea id="update-internal-note" name="internal_note" rows="2" maxlength="2000" class="w-full rounded-lg border border-slate-300 p-2 text-xs">{{ old('internal_note') }}</textarea>
                </div>
                <div class="flex items-center gap-2">
                  <button type="submit" class="rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold px-3.5 py-2 transition" data-submit-once>Post update</button>
                  <button type="button" class="rounded-xl border border-emerald-300 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 text-xs font-bold px-3.5 py-2 transition"
                          data-toggle-resolution aria-expanded="{{ $openResolutionForm ? 'true' : 'false' }}" aria-controls="resolution-form-panel">
                    Mark resolved
                  </button>
                </div>
              </div>
            </form>

            {{-- Upload Proof Photos & Propose Resolution --}}
            <div id="resolution-form-panel" class="rounded-xl border border-emerald-200 bg-emerald-50/30 p-4 space-y-3" data-resolution-panel @if(! $openResolutionForm) hidden @endif>
              <form method="POST" action="{{ route('admin.reports.resolve', $report) }}" enctype="multipart/form-data" class="space-y-3" data-prevent-double-submit>
                @csrf
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-emerald-900 m-0">Upload Proof Photos &amp; Propose Resolution</h3>
                <div>
                  <label for="resolution-note" class="block text-xs font-bold text-slate-700 mb-1">Resolution note <span class="text-rose-600">*</span></label>
                  <textarea id="resolution-note" name="note" rows="3" required maxlength="2000" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">{{ old('note') }}</textarea>
                  @error('note')<span class="review-field-error">{{ $message }}</span>@enderror
                </div>
                <div class="review-form-field">
                  <label for="proof-photos" class="block text-xs font-bold text-slate-700 mb-1">Proof photos <span class="text-slate-400 font-normal">(up to {{ $proofConfig['max_files'] }} images, {{ round($proofConfig['max_size_kb'] / 1024) }} MB each)</span></label>
                  <input id="proof-photos" type="file" name="proof_photos[]" multiple accept="{{ $proofConfig['accept'] }}"
                         data-proof-input data-max-files="{{ $proofConfig['max_files'] }}" data-max-size-kb="{{ $proofConfig['max_size_kb'] }}" class="text-xs">
                  <ul class="review-proof-errors" data-proof-errors hidden></ul>
                  <div class="review-proof-preview" data-proof-preview></div>
                </div>
                <div class="flex justify-end">
                  <button type="submit" class="rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold px-4 py-2.5 transition" data-submit-once>
                    <i class="fa-solid fa-check-circle mr-1" aria-hidden="true"></i> {{ setting('closure_mode', 'resident_confirmation') === 'staff_verification' ? 'Mark resolved' : 'Submit resolution proof' }}
                  </button>
                </div>
                @if(setting('closure_mode', 'resident_confirmation') === 'staff_verification' && (auth()->user()?->isAdmin() || $report->reviewed_by === auth()->id()) && ($report->assigned_to === null || $report->assigned_to === auth()->id()))
                  <button class="btn btn-outline" name="resolution_action" value="direct">Resolve directly</button>
                @endif
              </form>

              @if($report->proofPhotos->isNotEmpty())
                <div class="pt-3 border-t border-emerald-200">
                  <h4 class="text-xs font-bold text-slate-700 mb-2">Saved proof photos</h4>
                  <div class="review-proof-preview">
                    @foreach($report->proofPhotos as $proofPhoto)
                      <div class="review-proof-item">
                        <a href="{{ route('admin.reports.proof-photos.show', [$report, $proofPhoto]) }}" target="_blank" rel="noopener">
                          <img src="{{ route('admin.reports.proof-photos.show', [$report, $proofPhoto]) }}" alt="Saved proof photo">
                        </a>
                        <form method="POST" action="{{ route('admin.reports.proof-photos.destroy', [$report, $proofPhoto]) }}"
                              data-confirm-delete="Delete this proof photo? This cannot be undone.">
                          @csrf
                          @method('DELETE')
                          <button type="submit" class="review-proof-delete" aria-label="Delete proof photo">&times;</button>
                        </form>
                      </div>
                    @endforeach
                  </div>
                </div>
              @endif
            </div>

            @if(in_array($report->status, ['routed', 'in_progress', 'on_hold'], true))
              <form method="POST" action="{{ route('admin.reports.return-to-staff', $report) }}" class="space-y-2">
                @csrf
                <label for="return-to-staff-reason" class="block text-xs font-semibold">Reason for returning to staff</label>
                <textarea id="return-to-staff-reason" name="reason" required maxlength="1000" class="w-full rounded-lg border border-slate-300 p-2"></textarea>
                <button class="btn btn-outline">Return to staff</button>
              </form>
            @endif
          @elseif($report->status === 'awaiting_confirmation')
            @if(setting('closure_mode', 'resident_confirmation') === 'staff_verification')
              <h3 class="font-bold">For Verification</h3>
              <p class="whitespace-pre-wrap text-sm">{{ $report->resolutionProofs->sortByDesc('id')->first()?->note }}</p>
              @foreach($report->proofPhotos as $photo)
                <a href="{{ route('admin.reports.proof-photos.show', [$report, $photo]) }}">View proof photo {{ $loop->iteration }}</a>
              @endforeach
              @if(auth()->user()?->isAdmin() || $report->reviewed_by === auth()->id())
                <form method="POST" action="{{ route('admin.reports.close', $report) }}" class="space-y-2">
                  @csrf
                  <button class="btn btn-navy" name="verification_action" value="close">Verify and close</button>
                  <label for="rework-reason" class="block text-xs font-semibold">Reason for rework</label>
                  <textarea id="rework-reason" name="reason" maxlength="1000" class="w-full rounded-lg border border-slate-300 p-2"></textarea>
                  <button class="btn btn-outline" name="verification_action" value="rework">Return for rework</button>
                </form>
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
              $referralOffice = $referral?->agency ?? $referral?->office;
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
                <div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs">
                  <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-2">Referral Delivery &amp; Resolution Pipeline</div>
                  <div class="flex items-center justify-between gap-2 text-xs">
                    {{-- Sent Step --}}
                    <div class="flex items-center gap-2">
                      <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold {{ $isSent ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                        <i class="fa-solid fa-check text-[10px]"></i>
                      </span>
                      <div>
                        <div class="font-bold text-slate-800">Sent</div>
                        <div class="text-[10px] text-slate-400">{{ $referral->sent_at ? $referral->sent_at->format('M d, Y') : 'Pending' }}</div>
                      </div>
                    </div>
                    <div class="flex-1 h-0.5 {{ $isAck ? 'bg-emerald-500' : 'bg-slate-200' }}"></div>

                    {{-- Acknowledged Step --}}
                    <div class="flex items-center gap-2">
                      <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold {{ $isAck ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                        @if($isAck) <i class="fa-solid fa-check text-[10px]"></i> @else 2 @endif
                      </span>
                      <div>
                        <div class="font-bold text-slate-800">Acknowledged</div>
                        <div class="text-[10px] text-slate-400">
                          @if($isAck)
                            by {{ $referral->handler?->name ?? 'Agency' }}
                          @else
                            Pending
                          @endif
                        </div>
                      </div>
                    </div>
                    <div class="flex-1 h-0.5 {{ $isInProgress ? 'bg-emerald-500' : 'bg-slate-200' }}"></div>

                    {{-- In Progress Step --}}
                    <div class="flex items-center gap-2">
                      <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold {{ $isInProgress ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                        @if($isInProgress) <i class="fa-solid fa-check text-[10px]"></i> @else 3 @endif
                      </span>
                      <div>
                        <div class="font-bold text-slate-800">In Progress</div>
                        <div class="text-[10px] text-slate-400">
                          @if($referral->status === 'on_hold')
                            <span class="text-amber-600 font-semibold">On Hold</span>
                          @elseif($isInProgress)
                            Under Action
                          @else
                            Pending
                          @endif
                        </div>
                      </div>
                    </div>
                    <div class="flex-1 h-0.5 {{ $isResolved ? 'bg-emerald-500' : 'bg-slate-200' }}"></div>

                    {{-- Resolved Step --}}
                    <div class="flex items-center gap-2">
                      <span class="w-6 h-6 rounded-full flex items-center justify-center font-bold {{ $isResolved ? 'bg-emerald-600 text-white' : 'bg-slate-200 text-slate-600' }}">
                        @if($isResolved) <i class="fa-solid fa-check text-[10px]"></i> @else 4 @endif
                      </span>
                      <div>
                        <div class="font-bold text-slate-800">Resolved</div>
                        <div class="text-[10px] text-slate-400">
                          @if($report->status === 'for_verification')
                            <span class="text-blue-600 font-semibold">For Verification</span>
                          @elseif($isResolved)
                            Completed
                          @else
                            Pending
                          @endif
                        </div>
                      </div>
                    </div>
                  </div>
                </div>

                {{-- Agency's Logged Updates (Read-only for staff) --}}
                <div class="bg-white rounded-xl p-3 border border-indigo-100 shadow-xs space-y-2">
                  <div class="flex items-center justify-between">
                    <span class="text-xs font-bold text-slate-800">Agency Updates &amp; Actions Log</span>
                    <span class="text-[10px] text-slate-400">Live feed from {{ $referral->agencyDisplayName() }}</span>
                  </div>
                  @if($referral->updates->isEmpty())
                    <p class="text-xs text-slate-400 italic py-2">No updates recorded by the agency yet.</p>
                  @else
                    <div class="space-y-2 max-h-48 overflow-y-auto">
                      @foreach($referral->updates as $update)
                        <div class="p-2.5 rounded-lg bg-slate-50 border border-slate-200 text-xs">
                          <div class="flex items-center justify-between text-slate-500 mb-1">
                            <span class="font-semibold text-slate-800">{{ $update->user?->name ?? 'Agency' }}</span>
                            <span>{{ $update->created_at->format('M d, Y h:i A') }}</span>
                          </div>
                          <p class="text-slate-700 m-0 whitespace-pre-line">{{ $update->note }}</p>
                          @if($update->visible_to_resident)
                            <span class="inline-block mt-1 text-[10px] font-semibold text-emerald-700">✓ Visible to resident</span>
                          @endif
                        </div>
                      @endforeach
                    </div>
                  @endif
                </div>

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
          @include('assignments.thread', ['staffThread' => true])
</div>