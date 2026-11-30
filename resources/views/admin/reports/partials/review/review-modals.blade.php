  {{-- Auxiliary action forms outside #review-form --}}
  @if(auth()->user()?->hasPermission('cases.create'))
    <form id="kebab-convert-case-form" method="POST" action="{{ route('admin.reports.convert-to-case', $report) }}" class="hidden">@csrf</form>
  @endif
  @if(!$report->is_emergency && !in_array($report->status, \App\Models\Report::CLOSED_STATUSES, true))
    <form id="kebab-emergency-form" method="POST" action="{{ route('admin.reports.emergency', $report) }}" data-confirm="Flag this report as an emergency concern?" class="hidden">
      @csrf
      @method('PATCH')
      <input type="hidden" name="confirm" value="1">
    </form>
  @endif
  @if(($aiNotStarted || $aiFailed) && ! $emergencyActionOnly)
    <form id="review-retry-ai-form" method="POST" action="{{ route('admin.reports.retry-ai', $report) }}" class="hidden">@csrf</form>
  @endif
  @if($aiPending && ! $emergencyActionOnly)
    <form id="review-stop-ai-form" method="POST" action="{{ route('admin.reports.cancel-ai', $report) }}" class="hidden">@csrf</form>
  @endif
  @if($isOverdue && ! $report->escalated_at)
    <form id="review-escalate-form" method="POST" action="{{ route('admin.reports.escalate', $report) }}" class="hidden">@csrf</form>
  @endif

  {{-- Modals --}}
  @if($canMergeDuplicate && ! $isLinked)
    <dialog id="duplicate-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.duplicate', $report) }}">
        @csrf
        @method('PATCH')
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-link" aria-hidden="true"></i> Link as duplicate concern</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body space-y-3">
          @php
            $mergeSelectableCandidates = $actionableDuplicates->pluck('primaryConcern')
                ->concat($actionableDuplicates->pluck('candidate'))
                ->filter(fn ($c) => $c !== null && ! $c->is_emergency && $c->status !== 'emergency_flagged' && $c->id !== $report->id)
                ->concat($duplicateCandidates)->unique('id')->values();
          @endphp
          <div>
            <label for="duplicate-candidate" class="block text-xs font-bold text-slate-700 mb-1">Target Concern</label>
            <select id="duplicate-candidate" name="candidate_id" required class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
              <option value="">Select a report to link with...</option>
              @foreach($mergeSelectableCandidates as $candidate)
                <option value="{{ $candidate->id }}" @selected($pendingDuplicate && ! $pendingDuplicate->candidate->is_emergency && $pendingDuplicate->candidate->status !== 'emergency_flagged' && (string) $pendingDuplicate->candidate_id === (string) $candidate->id)>
                  {{ $candidate->tracking_code }} — {{ \Illuminate\Support\Str::limit($candidate->description, 70) }}
                </option>
              @endforeach
            </select>
          </div>

          <div>
            <label for="duplicate-primary-choice" class="block text-xs font-bold text-slate-700 mb-1">Primary Concern Hierarchy</label>
            <select id="duplicate-primary-choice" name="primary_id" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white">
              <option value="">Auto: Older / more advanced concern is primary (Recommended)</option>
              <option value="{{ $report->id }}">Keep this concern ({{ $report->tracking_code }}) as Primary</option>
            </select>
            <p class="text-[10px] text-slate-500 mt-1 m-0">The primary concern retains all routing, assignments, and resolution. Child concerns mirror its status.</p>
          </div>

          <div>
            <label for="duplicate-note" class="block text-xs font-bold text-slate-700 mb-1">Linking reason</label>
            <textarea id="duplicate-note" name="note" rows="2" required maxlength="500" placeholder="Explain why these reports refer to the same incident or problem." class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs bg-white"></textarea>
          </div>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button review-button-primary" @disabled($mergeSelectableCandidates->isEmpty())>Confirm Link</button>
        </footer>
      </form>
    </dialog>
  @endif

  @if($report->status === 'merged' || $isLinked)
    <dialog id="unmerge-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.unmerge', $report) }}">
        @csrf
        @method('PATCH')
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-link-slash" aria-hidden="true"></i> Unlink concern</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body space-y-2">
          <p class="text-xs text-slate-600 m-0">
            Unlinking will restore this concern as a standalone report in the review queue with its previous lifecycle status.
          </p>
          <div>
            <label for="unmerge-note" class="block text-xs font-bold mb-1">Reason for unlinking</label>
            <textarea id="unmerge-note" name="note" rows="3" required minlength="5" maxlength="500" placeholder="State why this report should be treated as an independent concern." class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"></textarea>
          </div>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button review-button-primary">Confirm Unlink</button>
        </footer>
      </form>
    </dialog>
  @endif

  @if($isLinked)
    <dialog id="promote-primary-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.promote-primary', $report) }}">
        @csrf
        @method('PATCH')
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Promote to Primary Concern</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body space-y-2">
          <p class="text-xs text-slate-600 m-0">
            This report (<strong>{{ $report->tracking_code }}</strong>) will become the new primary concern. Former primary {{ $primaryConcern?->tracking_code }} and all sister linked reports will re-point to this report.
          </p>
          <div>
            <label for="promote-reason" class="block text-xs font-bold mb-1">Reason for promotion</label>
            <textarea id="promote-reason" name="reason" rows="3" required minlength="5" maxlength="500" placeholder="State why this concern should serve as the primary record." class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"></textarea>
          </div>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button review-button-primary">Promote to Primary</button>
        </footer>
      </form>
    </dialog>
  @endif

  {{-- Mark Reference Modal (Related, Recurring, Supplemental) --}}
  <dialog id="mark-reference-modal" class="review-modal">
    <form method="POST" action="{{ route('admin.reports.mark-reference', $report) }}">
      @csrf
      @method('PATCH')
      <input type="hidden" id="reference-target-id" name="related_id" value="">
      <header class="review-modal-header">
        <strong><i class="fa-solid fa-paperclip" aria-hidden="true"></i> Link as Reference</strong>
        <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
      </header>
      <div class="review-modal-body space-y-3">
        <p class="text-xs text-slate-600 m-0">
          Referenced reports remain visible in the queue as independent concerns. They provide context without being hidden or subordinated.
        </p>
        <div>
          <label for="reference-type" class="block text-xs font-bold mb-1">Relationship Type</label>
          <select id="reference-type" name="type" required class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs bg-white">
            <option value="related">Related (connected issue or surrounding context)</option>
            <option value="recurring">Recurring (same problem re-occurring after resolution)</option>
            <option value="supplemental">Supplemental (additional background material)</option>
          </select>
        </div>
        <div>
          <label for="reference-reason" class="block text-xs font-bold mb-1">Staff Note</label>
          <textarea id="reference-reason" name="reason" rows="3" required minlength="3" maxlength="500" placeholder="Staff explanation of the connection." class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs bg-white"></textarea>
        </div>
      </div>
      <footer class="review-modal-footer">
        <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
        <button type="submit" class="review-button review-button-primary">Save Reference</button>
      </footer>
    </form>
  </dialog>

  {{-- Reopen and Link Modal (for closed candidate) --}}
  <dialog id="reopen-and-link-modal" class="review-modal">
    <form method="POST" action="{{ route('admin.reports.reopen-and-link', $report) }}">
      @csrf
      @method('PATCH')
      <input type="hidden" id="reopen-primary-id" name="primary_id" value="">
      <header class="review-modal-header">
        <strong><i class="fa-solid fa-folder-open" aria-hidden="true"></i> Reopen Closed Concern &amp; Link</strong>
        <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
      </header>
      <div class="review-modal-body space-y-3">
        <p class="text-xs text-slate-600 m-0">
          Target concern <span id="reopen-primary-code-display" class="font-mono font-bold text-slate-800"></span> is currently closed. Reopening will return it to active workflow and link this report as a child duplicate.
        </p>
        <div>
          <label for="reopen-reason" class="block text-xs font-bold mb-1">Reason for Reopening Closed Concern</label>
          <textarea id="reopen-reason" name="reopen_reason" rows="2" required minlength="5" maxlength="500" placeholder="Why the closed concern is being reopened..." class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs bg-white"></textarea>
        </div>
        <div>
          <label for="reopen-link-reason" class="block text-xs font-bold mb-1">Duplicate Link Note</label>
          <textarea id="reopen-link-reason" name="link_reason" rows="2" required minlength="5" maxlength="500" placeholder="Why this report is a duplicate of the reopened concern..." class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs bg-white"></textarea>
        </div>
      </div>
      <footer class="review-modal-footer">
        <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
        <button type="submit" class="review-button review-button-primary">Reopen &amp; Link</button>
      </footer>
    </form>
  </dialog>

  @if($canTakeNoAction)
    <dialog id="no-action-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.status', $report) }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="status" value="no_action">
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i> Take no action</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body space-y-3">
          <div>
            <label for="no-action-reason" class="block text-xs font-bold mb-1">Reason code</label>
            <select id="no-action-reason" name="no_action_reason" required class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs">
              <option value="">Select a reason code...</option>
              @foreach(\App\Models\Report::NO_ACTION_REASONS as $code => $label)
                <option value="{{ $code }}">{{ $label }}</option>
              @endforeach
            </select>
          </div>
          <div>
            <label for="no-action-note" class="block text-xs font-bold mb-1">Explanation shown to resident</label>
            <textarea id="no-action-note" name="note" rows="3" required maxlength="500" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"></textarea>
          </div>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button review-button-primary">Confirm No Action</button>
        </footer>
      </form>
    </dialog>
  @endif

  @if($report->canWithdrawRouting())
    <dialog id="withdraw-routing-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.withdraw-routing', $report) }}">
        @csrf
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Withdraw Routing</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body space-y-3">
          <p class="text-xs text-slate-600 m-0">
            This concern is currently routed to <strong>{{ $report->office?->name ?? 'an assigned office' }}</strong>{{ $report->assignee ? ' ('.$report->assignee->name.')' : '' }}.
            Withdrawing routing will reset its assignment, return the concern to the Step 1 review queue, and log this action in the timeline.
          </p>
          <div>
            <label for="withdraw-routing-reason" class="block text-xs font-bold mb-1">Reason for withdrawing routing <span class="text-rose-600">*</span></label>
            <textarea id="withdraw-routing-reason" name="reason" rows="3" required minlength="5" maxlength="1000"
                      placeholder="Explain why this concern's routing is being withdrawn (e.g. assigned in error, needs different triage)..."
                      class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs bg-white focus:outline-none focus:ring-2 focus:ring-amber-500/30"></textarea>
          </div>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button bg-amber-600 hover:bg-amber-700 text-white font-bold text-xs px-3.5 py-2 rounded-lg transition">Confirm Withdrawal</button>
        </footer>
      </form>
    </dialog>
  @endif

  @if($report->status === 'merged')
    <dialog id="unmerge-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.unmerge', $report) }}">
        @csrf
        @method('PATCH')
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-code-merge" aria-hidden="true"></i> Unmerge report</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body">
          <label for="unmerge-note" class="block text-xs font-bold mb-1">Reason for unmerging</label>
          <textarea id="unmerge-note" name="note" rows="3" required minlength="5" maxlength="500" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"></textarea>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button review-button-primary">Confirm Unmerge</button>
        </footer>
      </form>
    </dialog>
  @endif

  @if($report->is_emergency)
    <dialog id="emergency-handled-modal" class="review-modal">
      <form method="POST" action="{{ route('admin.reports.status', $report) }}">
        @csrf
        @method('PATCH')
        <input type="hidden" name="status" value="in_progress">
        <header class="review-modal-header">
          <strong><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Emergency Handled by Barangay</strong>
          <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
        </header>
        <div class="review-modal-body">
          <label for="emergency-handled-note" class="block text-xs font-bold mb-1">Action taken note</label>
          <textarea id="emergency-handled-note" name="note" rows="3" required minlength="5" maxlength="500" class="w-full rounded-lg border border-slate-300 px-2.5 py-2 text-xs"></textarea>
        </div>
        <footer class="review-modal-footer">
          <button type="button" class="review-button review-button-outline" data-close-modal>Cancel</button>
          <button type="submit" class="review-button review-button-primary">Move to In Progress</button>
        </footer>
      </form>
    </dialog>
  @endif

  <dialog id="photo-lightbox-modal" class="review-modal">
    <div class="bg-white rounded-2xl max-w-2xl w-full overflow-hidden">
      <header class="review-modal-header">
        <strong>Incident Photo — {{ $report->tracking_code }}</strong>
        <button type="button" class="review-modal-close" data-close-modal aria-label="Close">&times;</button>
      </header>
      <div class="p-3 bg-slate-100 flex justify-center">
        <img id="photo-lightbox-img" src="" alt="Enlarged resident photo" class="max-h-[75vh] rounded-xl object-contain">
      </div>
    </div>
  </dialog>
