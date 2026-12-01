      {{-- ============================================================= --}}
      {{-- STEP 2 PANEL: ROUTE & ASSIGN                                  --}}
      {{-- ============================================================= --}}
      <div class="rw-step-panel rw-fade-in p-5 space-y-4" data-workspace-panel="2" aria-label="Route and assign" @if($defaultWorkspaceStep !== 2) hidden @endif>
        @if($defaultWorkspaceStep === 2 && ! $emergencyActionOnly)
          @php
            $ruleWithin = (bool) ($routingDecision['within_authority'] ?? ($jurisdiction['within_authority'] ?? true));
            $initialMode = in_array(old('authority_mode'), ['within', 'beyond'], true)
                ? old('authority_mode')
                : ($ruleWithin ? 'within' : 'beyond');
            $isInitiallyWithin = $initialMode === 'within';
            $preferredExternalId = (old('office_id') && $externalOffices->contains('id', (int) old('office_id')))
                ? (int) old('office_id')
                : (int) ($routingDecision['office_id'] ?? $jurisdiction['office']?->id ?? 0);
            $defaultAgency = $externalOffices->firstWhere('id', $preferredExternalId) ?? $externalOffices->first();
            $defaultLetter = old('referral_letter', $letterTemplates[$defaultAgency?->id]['letter'] ?? '');
            $defaultResidentMessage = old('resident_message', $letterTemplates[$defaultAgency?->id]['resident_message'] ?? '');
            $defaultAgencyId = $defaultAgency?->id;
            $matchedRuleName = $routingDecision['reason'] ?? ($jurisdiction['jurisdiction_note'] ?? 'Category default');
            $isSuggestedMatch = $routingDecision && (string) $officeDefault === (string) ($routingDecision['office_id'] ?? '');
            $conflictHint = preg_match('/\b(disputes?|threats?|threatened|threatening|altercations?|harassment|interpersonal conflicts?)\b/iu', implode(' ', [$report->description, $report->staff_description, $report->category?->name]))
                || \App\Models\Blotter::query()->where('source_report_id', $report->id)->exists();
            $residentMessageChips = [
              'within' => [
                'The assigned committee will inspect within 3 working days.',
                'Your report has been routed to the committee in charge.',
                'Staff will assess the site and schedule necessary action.',
                'Work is being scheduled for this report.',
              ],
              'beyond' => [
                'We have referred this report to the appropriate agency.',
                'We will monitor this external referral and follow up.',
                'Your report is under review with the agency.',
                'We will update you as soon as the agency responds.',
              ],
            ];
          @endphp
          @if($report->status === 'returned_to_staff')
            <p class="text-sm font-semibold text-amber-900">Returned to staff - needs rerouting. No active assignee.</p>
            <p class="text-sm text-amber-900">{{ $report->statusLogs()->where('to_status', 'returned_to_staff')->reorder('id', 'desc')->value('internal_note') }}</p>
          @endif

          @if($conflictHint)
            <div class="rounded-xl border border-amber-300 bg-amber-50/90 p-4 text-xs text-amber-950 shadow-xs">
              <div class="flex items-start gap-3">
                <div class="mt-0.5 flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-lg bg-amber-600 text-white">
                  <i class="fa-solid fa-scale-balanced" aria-hidden="true"></i>
                </div>
                <div class="flex-1 space-y-2">
                  <div>
                    <h3 class="font-bold text-amber-950 text-xs uppercase tracking-wide">
                      Formal Justice System Handoff (Katarungang Pambarangay)
                    </h3>
                    <p class="mt-0.5 text-amber-800 leading-relaxed text-[11px]">
                      This concern indicates a dispute, altercation, or complaint. Community concerns cannot be converted directly into cases; handoff is managed through Blotter recording or Formal Complaint Intake.
                    </p>
                  </div>
                  <div class="flex flex-wrap items-center gap-2 pt-1">
                    <a href="{{ route('admin.blotter.create', ['source_report_id' => $report->id, 'returnTo' => request()->getRequestUri()]) }}"
                       data-handoff-link
                       class="inline-flex items-center gap-1.5 rounded-lg bg-amber-700 px-3 py-1.5 font-bold text-white shadow-xs hover:bg-amber-800 transition">
                      <i class="fa-solid fa-book-open text-[11px]"></i>
                      <span>Create Blotter Handoff</span>
                    </a>
                    <a href="{{ route('admin.complaints.create', ['source_report_id' => $report->id, 'returnTo' => request()->getRequestUri()]) }}"
                       data-handoff-link
                       class="inline-flex items-center gap-1.5 rounded-lg bg-slate-800 px-3 py-1.5 font-bold text-white shadow-xs hover:bg-slate-900 transition">
                      <i class="fa-solid fa-file-signature text-[11px]"></i>
                      <span>Endorse as Formal Complaint</span>
                    </a>
                    <span class="text-[11px] text-amber-700 italic">Pre-fills resident details and incident statement</span>
                  </div>
                </div>
              </div>
            </div>
          @endif

          <input type="hidden" name="authority_mode" value="{{ $initialMode }}" data-authority-mode-input>
          <input type="hidden" name="jurisdiction_mode_override" value="0" data-jurisdiction-override-input>
          <input type="hidden" name="agency_office_id" value="{{ $defaultAgencyId }}" data-agency-hidden-input>
          <script type="application/json" data-routing-map>@json($routingDecisions)</script>
          <script type="application/json" data-letter-templates>@json($letterTemplates)</script>

          {{-- Jurisdiction Banner & Mode Switcher --}}
          <div class="review-mode-banner rounded-xl border border-l-[3px] p-4 flex flex-col md:flex-row md:items-center justify-between gap-3 transition-all {{ $isInitiallyWithin ? 'border-l-emerald-600 bg-emerald-50/60 border-emerald-200' : 'border-l-indigo-600 bg-indigo-50/60 border-indigo-200' }}"
               data-mode-banner data-rule-mode="{{ $ruleWithin ? 'within' : 'beyond' }}">
            <div class="min-w-0">
              <div class="flex items-center gap-2 flex-wrap">
                <strong class="text-sm font-bold text-slate-900" data-mode-badge>{{ $isInitiallyWithin ? 'Within barangay authority' : 'Beyond barangay authority' }}</strong>
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-bold border bg-white text-slate-700 border-slate-200" data-urgency-pill>
                  <span class="w-2 h-2 rounded-full bg-slate-400" data-urgency-dot></span>
                  <span>Urgency: <span data-urgency-label>{{ $priorityLabel }}</span></span>
                </span>
              </div>
              <p class="text-xs text-slate-600 mt-1 mb-0" data-mode-note>
                @if($isInitiallyWithin)
                  Matched rule: <span data-matched-rule-text>{{ $matchedRuleName }}</span>. Assign it to a committee and a member.
                @else
                  External referral required. A referral letter is prepared and 3-day follow-up is tracked.
                @endif
              </p>
            </div>

            <div class="inline-flex p-1 bg-slate-200/70 rounded-lg text-xs self-start md:self-center flex-shrink-0" role="tablist" aria-label="Authority mode toggle">
              <button type="button" class="mode-seg-btn px-3 py-1.5 rounded-md font-bold transition {{ $isInitiallyWithin ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600' }}" data-mode-btn="within">
                Within barangay
              </button>
              <button type="button" class="mode-seg-btn px-3 py-1.5 rounded-md font-bold transition {{ !$isInitiallyWithin ? 'bg-white text-slate-900 shadow-xs' : 'text-slate-600' }}" data-mode-btn="beyond">
                Refer to agency
              </button>
            </div>
            <button type="button" class="sr-only" data-mode-toggle data-other-mode="{{ $isInitiallyWithin ? 'beyond' : 'within' }}">Toggle mode</button>
          </div>

          {{-- Mode A: Internal Dispatch --}}
          <div class="review-mode-block space-y-4" data-mode-block="within" @if(!$isInitiallyWithin) hidden @endif>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div>
                <label for="office_id" class="text-xs font-bold text-slate-700 flex items-center gap-2 mb-1">
                  <span>Committee / Office</span>
                  <span class="inline-flex items-center gap-1 text-[10px] font-bold px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200" data-suggested-badge @if(!$isSuggestedMatch) style="display:none;" @endif>
                    <i class="fa-solid fa-check text-[9px]" aria-hidden="true"></i> Suggested
                  </span>
                </label>
                <select id="office_id" name="office_id" class="w-full h-11 text-xs rounded-lg border border-slate-300 bg-white px-2.5" data-office-select @disabled(!$isInitiallyWithin)>
                  <option value="">Select a committee</option>
                  @foreach($offices as $office)
                    <option value="{{ $office->id }}" data-default-assignee="{{ $office->default_assignee_id ?? '' }}" @selected((string) $officeDefault === (string) $office->id)>{{ $office->name }}</option>
                  @endforeach
                </select>
                <p class="text-[11px] text-slate-500 mt-1 mb-0">The committee or office that handles this report</p>
                <div class="text-[11px] text-blue-700 font-medium mt-1.5" data-routing-reason>
                  @if($routingDecision)
                    Rule: {{ $categories->firstWhere('id', $selectedCategoryId)?->name }} → {{ $routingDecision['office_name'] ?? 'No office' }}
                  @else
                    Select a category to see the routing recommendation.
                  @endif
                </div>
              </div>

              <div>
                <label for="assigned_to" class="block text-xs font-bold text-slate-700 mb-1">Assigned to</label>
                <select id="assigned_to" name="assigned_to" class="w-full h-11 text-xs rounded-lg border border-slate-300 bg-white px-2.5" data-assigned-select>
                  <option value="">Unassigned</option>
                  @foreach($staffUsers as $staffUser)
                    <option value="{{ $staffUser->id }}" data-office-id="{{ $staffUser->office_id }}" @selected((string) $assignedDefault === (string) $staffUser->id)>{{-- committee membership --}}{{ $staffUser->name }}</option>
                  @endforeach
                </select>
                <p class="text-[11px] text-slate-500 mt-1 mb-0">The committee member responsible for follow-through</p>
                <div class="flex items-center gap-1.5 text-[11px] text-amber-700 font-medium mt-1.5" data-unassigned-note @if($assignedDefault) style="display:none;" @endif>
                  <i class="fa-solid fa-circle-exclamation text-amber-600" aria-hidden="true"></i>
                  <span>Optional — leaving Unassigned will not block routing.</span>
                </div>
                <input type="text" name="assign_reason" class="w-full h-9 text-xs rounded-lg border border-slate-300 bg-white px-2.5 mt-2" placeholder="Reason if replacing an existing assignee">
                <p class="text-[11px] text-slate-500 mt-1 mb-0">Assignment is responsibility, not acceptance. Acceptance happens when the report is routed or referred.</p>
              </div>
            </div>

            <div>
              <label for="assignee_instruction" class="block text-xs font-bold text-slate-700 mb-1">Instruction to assignee <span class="font-normal">(staff only)</span></label>
              <textarea id="assignee_instruction" name="assignee_instruction" rows="2" maxlength="2000" class="w-full rounded-lg border border-slate-300 p-2.5 text-xs">{{ old('assignee_instruction') }}</textarea>
            </div>
            <div>
              <label for="review_note" class="block text-xs font-bold text-slate-700 mb-1">Message to resident <span class="text-slate-400 font-normal">(optional)</span></label>
              <div class="flex items-center gap-1.5 flex-wrap mb-2">
                @foreach($residentMessageChips['within'] as $chip)
                  <button type="button" class="btn-quick-fill text-[11px] font-semibold px-2.5 py-1 rounded-full bg-slate-100 hover:bg-blue-50 text-slate-700 border border-slate-200 transition" data-chip-target="review_note" data-chip-text="{{ $chip }}">
                    {{ $chip }}
                  </button>
                @endforeach
              </div>
              <textarea id="review_note" name="review_note" rows="2" maxlength="1000" class="w-full text-xs rounded-lg border border-slate-300 p-2.5" placeholder="e.g. The assigned committee will inspect within 3 working days.">{{ $defaultMessage }}</textarea>
            </div>
          </div>

          {{-- Mode B: External Agency Referral --}}
          <div class="review-mode-block space-y-4" data-mode-block="beyond" @if($isInitiallyWithin) hidden @endif>
            @if($report->activeReferral)
              <div class="rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs text-amber-900 flex items-start gap-2.5">
                <i class="fa-solid fa-triangle-exclamation text-amber-600 mt-0.5 text-sm" aria-hidden="true"></i>
                <div class="space-y-1">
                  <div>
                    <span class="font-bold">Active Referral in Progress:</span>
                    This report currently has an active referral (<strong class="font-mono text-amber-950">{{ $report->activeReferral->reference_no }}</strong>) to <strong>{{ $report->activeReferral->office?->name ?? 'External Agency' }}</strong> in status <span class="uppercase font-bold tracking-wide">{{ $report->activeReferral->status }}</span>.
                  </div>
                  <p class="text-[11px] text-amber-800 m-0">
                    @if($report->activeReferral->status === 'prepared')
                      Submitting below will update the existing prepared endorsement and recipient details before physical or portal transmission.
                    @else
                      This referral has already been transmitted. Once active with an agency, duplicate active referrals to the same agency are prevented by policy.
                    @endif
                  </p>
                </div>
              </div>
            @endif

            <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-700 flex items-center justify-between gap-2">
              <div class="flex items-center gap-2">
                <i class="fa-solid fa-paperclip text-slate-500" aria-hidden="true"></i>
                <span>Supporting documents: {{ $report->proofPhotos->count() }} photo(s) and location details will be linked to the referral package.</span>
              </div>
              <span class="text-[11px] font-semibold text-slate-500">Official Signatories Applied</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
              <div class="relative" data-agency-combobox-wrapper>
                <div class="flex items-center justify-between mb-1">
                  <label for="agency_combobox_input" class="text-xs font-bold text-slate-700">External Agency</label>
                  <span class="rounded-full bg-indigo-50 text-indigo-700 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold">3-day follow-up</span>
                </div>

                {{-- Hidden select kept for form submission & existing JS bindings --}}
                <select id="agency_id" name="office_id" class="hidden" data-agency-select @disabled($isInitiallyWithin)>
                  <option value="" data-has-account="0">Select an agency</option>
                  @foreach($externalOffices as $externalOffice)
                    <option value="{{ $externalOffice->id }}"
                            data-has-account="{{ $externalOffice->has_account ? '1' : '0' }}"
                            @selected((string) $defaultAgencyId === (string) $externalOffice->id)>
                      {{ $externalOffice->name }}
                    </option>
                  @endforeach
                </select>

                <input type="hidden" name="agency_name" id="custom_agency_name" value="">

                {{-- Combobox Input --}}
                <div class="relative">
                  <input type="text"
                         id="agency_combobox_input"
                         autocomplete="off"
                         class="w-full h-11 text-xs rounded-lg border border-slate-300 bg-white pl-3 pr-8 focus:ring-blue-500 focus:border-blue-500"
                         placeholder="Type to search or enter unlisted agency..."
                         value="{{ $defaultAgency?->name ?? '' }}"
                         @disabled($isInitiallyWithin)>
                  <div class="absolute inset-y-0 right-0 flex items-center pr-2.5 pointer-events-none text-slate-400">
                    <i class="fa-solid fa-chevron-down text-[10px]"></i>
                  </div>
                </div>

                {{-- Dropdown Menu --}}
                <div id="agency_combobox_menu"
                     class="absolute z-30 left-0 right-0 mt-1 max-h-56 overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg text-xs hidden">
                  <div class="p-1 space-y-0.5" id="agency_combobox_list">
                    @foreach($externalOffices as $externalOffice)
                      <div class="agency-option flex items-center justify-between px-3 py-2 rounded-md hover:bg-slate-50 cursor-pointer transition-colors"
                           data-id="{{ $externalOffice->id }}"
                           data-name="{{ $externalOffice->name }}"
                           data-has-account="{{ $externalOffice->has_account ? '1' : '0' }}">
                        <span class="font-medium text-slate-800">{{ $externalOffice->name }}</span>
                        @if($externalOffice->has_account)
                          <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            <i class="fa-solid fa-circle-check text-[9px]"></i> Has account
                          </span>
                        @else
                          <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                            Manual
                          </span>
                        @endif
                      </div>
                    @endforeach
                  </div>
                  {{-- Unlisted option row template --}}
                  <div id="unlisted_agency_option" class="border-t border-slate-100 p-2 bg-slate-50 hover:bg-blue-50 cursor-pointer hidden">
                    <div class="flex items-center justify-between">
                      <div class="text-xs text-slate-700">
                        Use <strong id="unlisted_agency_name_display" class="font-bold text-blue-700"></strong> as unlisted agency
                      </div>
                      <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                        Manual
                      </span>
                    </div>
                  </div>
                </div>

                {{-- Save to agency list checkbox (shown only when unlisted) --}}
                <div id="save_agency_container" class="mt-2 flex items-center gap-2 hidden">
                  <input type="checkbox" id="save_to_agency_list" name="save_to_agency_list" value="1" class="rounded border-slate-300 text-blue-600 focus:ring-blue-500">
                  <label for="save_to_agency_list" class="text-xs text-slate-600 cursor-pointer">Save to agency list</label>
                </div>

                {{-- Dynamic Info Banner --}}
                @php
                  $defaultHasAccount = (bool) ($defaultAgency?->has_account ?? false);
                @endphp
                <div id="agency_mode_banner" class="mt-2.5 p-2.5 rounded-lg border text-xs flex items-center gap-2 {{ $defaultHasAccount ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-slate-100 border-slate-200 text-slate-700' }}">
                  <i id="agency_mode_banner_icon" class="fa-solid {{ $defaultHasAccount ? 'fa-circle-check text-emerald-600' : 'fa-paper-plane text-slate-500' }}"></i>
                  <span id="agency_mode_banner_text">
                    @if($defaultHasAccount)
                      This agency has an account. The referral will be sent in-system and they will be notified.
                    @else
                      This agency has no account. You'll send the letter yourself and log their responses manually.
                    @endif
                  </span>
                </div>
              </div>

              <div>
                <label for="follow_up_owner_id" class="block text-xs font-bold text-slate-700 mb-1">Follow-up owner</label>
                <select id="follow_up_owner_id" name="follow_up_owner_id" class="w-full h-11 text-xs rounded-lg border border-slate-300 bg-white px-2.5" @disabled($isInitiallyWithin)>
                  <option value="">Unassigned</option>
                  @foreach($staffUsers as $staffUser)
                    <option value="{{ $staffUser->id }}" @selected((string) old('follow_up_owner_id', $currentUserId) === (string) $staffUser->id)>{{ $staffUser->name }}</option>
                  @endforeach
                </select>
              </div>
            </div>

            <div>
              <label for="referral_letter" class="block text-xs font-bold text-slate-700 mb-1">Editable Referral Endorsement Letter</label>
              <textarea id="referral_letter" name="referral_letter" rows="7" maxlength="20000"
                        class="w-full text-xs font-mono p-3 rounded-lg border border-slate-300"
                        data-referral-letter @disabled($isInitiallyWithin)>{{ $defaultLetter }}</textarea>
            </div>

            <div>
              <label for="resident_message" class="block text-xs font-bold text-slate-700 mb-1">Message to resident <span class="text-slate-400 font-normal">(optional)</span></label>
              <div class="flex items-center gap-1.5 flex-wrap mb-2">
                @foreach($residentMessageChips['beyond'] as $chip)
                  <button type="button" class="btn-quick-fill text-[11px] font-semibold px-2.5 py-1 rounded-full bg-slate-100 hover:bg-blue-50 text-slate-700 border border-slate-200 transition" data-chip-target="resident_message" data-chip-text="{{ $chip }}">
                    {{ $chip }}
                  </button>
                @endforeach
              </div>
              <textarea id="resident_message" name="resident_message" rows="2" maxlength="1000" class="w-full text-xs rounded-lg border border-slate-300 p-2.5" data-resident-message @disabled($isInitiallyWithin)>{{ $defaultResidentMessage }}</textarea>
            </div>
          </div>

          {{-- Step 2 Footer Action Bar --}}
          <div class="border-t border-slate-100 pt-4 mt-2 flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2 flex-wrap">
              <button type="button" id="rw-btn-back-step1" class="min-h-7 rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-2.5 py-1 transition">
                &larr; Back to Review
              </button>
              <span class="rounded-full bg-slate-100 text-slate-700 px-3 py-1 text-xs font-bold" data-action-summary-text>
                @if($isInitiallyWithin)
                  Route to: {{ $officeDefault ? ($offices->firstWhere('id', $officeDefault)?->name ?? 'selected office') : 'selected office' }} · {{ $priorityLabel }}
                @else
                  Refer to: {{ $defaultAgency?->name ?? 'external agency' }} · {{ $priorityLabel }}
                @endif
              </span>
            </div>

            <div class="flex min-w-0 flex-wrap items-center gap-2">
              @if($isRouteable)
                <button type="submit" form="review-form" name="intent" value="route"
                        class="btn btn-small btn-gold shadow-sm disabled:opacity-50 disabled:cursor-not-allowed"
                        data-route-submit @if(!$isInitiallyWithin) style="display:none;" @endif>
                  <i class="fa-solid fa-check" aria-hidden="true"></i>
                  <span>Confirm and continue to Work &amp; Resolve</span>
                </button>
              @endif
              <button type="submit" form="review-form" name="intent" value="referral"
                      class="btn btn-small btn-gold shadow-sm disabled:opacity-50 disabled:cursor-not-allowed"
                      data-referral-submit @if($isInitiallyWithin) style="display:none;" @endif>
                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                <span data-referral-submit-label>{{ ($defaultAgency && $defaultAgency->has_account) ? 'Send referral' : 'Create referral' }}</span>
              </button>
            </div>
          </div>
        @else
          <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-700 space-y-2">
            <div><strong>Current Routing:</strong> {{ $report->office?->name ?? 'Not assigned' }} · <strong>Assigned to:</strong> {{ $report->status === 'returned_to_staff' ? 'No active assignee' : ($report->assignee?->name ?? 'Unassigned') }}
            @if($report->review_note)<p><strong>Message to resident:</strong> {{ $report->review_note }}</p>@endif
            @if($instruction = $report->statusLogs->where('to_status', 'routed')->whereNotNull('internal_note')->last()?->internal_note)<p><strong>Instruction to assignee:</strong> {{ $instruction }}</p>@endif</div>
            @if(! $emergencyActionOnly)
              <button type="button" class="rounded-lg bg-blue-600 text-white text-xs font-bold px-3 py-1.5" onclick="document.querySelector('[data-workspace-step=\'3\']').click()">
                Go to Work &amp; Resolve &rarr;
              </button>
            @endif
          </div>
        @endif
      </div>
