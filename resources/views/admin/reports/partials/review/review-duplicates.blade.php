{{-- TAB 4: DUPLICATES & LINKED REPORTS --}}
<div class="dossier-panel rw-fade-in p-4 space-y-4 hidden" id="duplicate-suggestions-section" data-dossier-panel="duplicates">
  {{-- Header with action button --}}
  <div class="flex items-center justify-between gap-2">
    <div>
      <h2 class="text-xs font-bold text-slate-900 m-0">Duplicate &amp; Linked Concerns</h2>
      <p class="text-[11px] text-slate-500 m-0">Manage duplicate links, related references, and candidate matches.</p>
    </div>
    @if($canMergeDuplicate && ! $isLinked)
      <button type="button" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-2.5 py-1 transition shadow-sm" data-open-dialog="duplicate-modal">
        <i class="fa-solid fa-link mr-1 text-blue-600" aria-hidden="true"></i> Manual Link
      </button>
    @endif
  </div>

  {{-- Case 1: If current report is a linked child --}}
  @if($isLinked && $primaryConcern)
    <div class="rounded-xl border-2 border-indigo-200 bg-indigo-50/80 p-3.5 space-y-2.5">
      <div class="flex items-start justify-between gap-2">
        <div>
          <span class="inline-flex items-center gap-1 rounded-full bg-indigo-100 text-indigo-800 border border-indigo-200 px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wide">
            <i class="fa-solid fa-link text-indigo-600"></i> Linked Child Concern
          </span>
          <div class="mt-1 text-xs text-slate-700">
            Linked to primary concern:
            <a href="{{ route('admin.reports.show', $primaryConcern) }}" class="font-mono font-bold text-indigo-700 hover:underline">
              {{ $primaryConcern->tracking_code }}
            </a>
            <x-status-badge :status="$primaryConcern->status" class="text-[10px] ml-1" />
          </div>
        </div>
      </div>
      <p class="text-[11px] text-indigo-900 leading-relaxed m-0">
        This report mirrors the public status and timeline of its primary concern. Workflows are active on the primary.
      </p>
      <div class="flex items-center gap-2 pt-1">
        @if(auth()->user()?->isStaff())
          <button type="button" class="rounded-lg border border-indigo-300 bg-white hover:bg-indigo-50 text-indigo-700 text-xs font-bold px-2.5 py-1 transition" data-open-dialog="promote-primary-modal">
            <i class="fa-solid fa-arrow-up-right-from-square mr-1"></i> Promote to Primary
          </button>
          <button type="button" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-2.5 py-1 transition" data-open-dialog="unmerge-modal">
            <i class="fa-solid fa-link-slash mr-1 text-slate-500"></i> Unlink
          </button>
        @endif
      </div>
    </div>
  @endif

  {{-- Case 2: If current report IS A PRIMARY with linked child reports --}}
  @if($linkedReports->isNotEmpty())
    <div class="space-y-3">
      <div class="flex items-center justify-between border-b border-slate-200 pb-1.5">
        <h3 class="text-xs font-bold text-slate-900 flex items-center gap-1.5 m-0">
          <i class="fa-solid fa-layer-group text-indigo-600"></i>
          <span>Linked Child Reports ({{ $linkedReports->count() }})</span>
        </h3>
        <span class="text-[10px] font-semibold text-slate-500">One primary per concern</span>
      </div>

      <div class="space-y-2.5">
        @foreach($linkedReports as $childReport)
          <article class="rounded-xl border border-indigo-100 bg-indigo-50/40 p-3 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-1.5">
              <div class="flex items-center gap-1.5 flex-wrap">
                <a href="{{ route('admin.reports.show', $childReport) }}" class="font-mono text-xs font-bold text-indigo-700 hover:underline">
                  {{ $childReport->tracking_code }}
                </a>
                <x-status-badge :status="$childReport->status" class="text-[10px]" />
                <span class="text-[11px] text-slate-500">Submitted {{ $childReport->created_at?->format('M d, Y h:i A') }}</span>
              </div>
              @if(auth()->user()?->isStaff())
                <form method="POST" action="{{ route('admin.reports.unmerge', $childReport) }}" onsubmit="return confirm('Unlink {{ $childReport->tracking_code }} from this primary concern?');">
                  @csrf
                  @method('PATCH')
                  <input type="hidden" name="reason" value="Unlinked by staff from primary {{ $report->tracking_code }}">
                  <button type="submit" class="text-xs text-rose-600 hover:text-rose-800 font-bold px-2 py-0.5 rounded border border-rose-200 hover:bg-rose-50 transition">
                    <i class="fa-solid fa-link-slash mr-1"></i> Unlink
                  </button>
                </form>
              @endif
            </div>

            {{-- Staff-only reporter details --}}
            <div class="text-[11px] text-slate-600 bg-white/80 rounded-lg p-2 border border-slate-100">
              <span class="font-bold text-slate-700">Reporter:</span>
              {{ $childReport->reporter_name ?? 'Anonymous' }}
              @if($childReport->reporter_phone || $childReport->reporter_email)
                ({{ $childReport->reporter_phone ?? $childReport->reporter_email }})
              @endif
              <span class="text-[10px] text-amber-700 font-semibold bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200 ml-1">Staff only</span>
            </div>

            <p class="text-xs text-slate-700 bg-white rounded-lg p-2 border border-slate-100 m-0 leading-relaxed">
              {{ \Illuminate\Support\Str::limit($childReport->description, 140) }}
            </p>

            @if($childReport->photos->isNotEmpty())
              <div class="flex items-center gap-1.5 overflow-x-auto pt-1">
                @foreach($childReport->photos as $photo)
                  <img src="{{ route('admin.reports.photos.show', [$childReport, $photo]) }}"
                       alt="Child incident photo"
                       data-lightbox-src="{{ route('admin.reports.photos.show', [$childReport, $photo]) }}"
                       class="h-10 w-10 rounded-lg object-cover cursor-zoom-in border border-slate-200 shrink-0">
                @endforeach
              </div>
            @endif
          </article>
        @endforeach
      </div>

      {{-- Combined Evidence Gallery --}}
      @if($combinedEvidencePhotos->isNotEmpty())
        <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-2">
          <div class="flex items-center justify-between">
            <span class="text-xs font-bold text-slate-800 flex items-center gap-1">
              <i class="fa-regular fa-images text-blue-600"></i> Combined Evidence Gallery ({{ $combinedEvidencePhotos->count() }})
            </span>
            <span class="text-[10px] text-slate-500">Primary + linked concerns</span>
          </div>
          <div class="grid grid-cols-4 sm:grid-cols-6 gap-2">
            @foreach($combinedEvidencePhotos as $cPhoto)
              @php
                $photoReport = $cPhoto->report ?? ($cPhoto->report_id === $report->id ? $report : $linkedReports->firstWhere('id', $cPhoto->report_id));
              @endphp
              <div class="relative group">
                <img src="{{ route('admin.reports.photos.show', [$photoReport ?? $report, $cPhoto]) }}"
                     alt="Incident photo"
                     data-lightbox-src="{{ route('admin.reports.photos.show', [$photoReport ?? $report, $cPhoto]) }}"
                     class="h-14 w-full rounded-lg object-cover cursor-zoom-in border border-slate-200">
                <span class="absolute bottom-0.5 inset-x-0.5 bg-slate-900/80 text-white text-[8px] font-mono font-bold truncate px-1 py-0.2 rounded text-center">
                  {{ $photoReport?->tracking_code ?? 'Photo' }}
                </span>
              </div>
            @endforeach
          </div>
        </div>
      @endif
    </div>
  @endif

  {{-- Case 3: Potential duplicate candidates list (Suggested links) --}}
  <div class="space-y-3">
    <div class="flex items-center justify-between border-b border-slate-200 pb-1.5">
      <h3 class="text-xs font-bold text-slate-900 flex items-center gap-1.5 m-0">
        <i class="fa-solid fa-wand-magic-sparkles text-amber-600"></i>
        <span>Potential Duplicate Concerns</span>
        <span class="text-xs text-slate-500 font-normal">({{ $actionableDuplicates->count() }} suggested)</span>
      </h3>
    </div>

    @if($actionableDuplicates->isEmpty())
      <div class="rounded-xl border border-dashed border-slate-200 bg-slate-50 p-4 text-center text-xs text-slate-500">
        No potential duplicate suggestions for <strong>{{ $report->tracking_code }}</strong>.
      </div>
    @else
      <div class="space-y-3">
        @foreach($actionableDuplicates as $suggestion)
          @php
            $candidate = $suggestion->primaryConcern ?? $suggestion->candidate;
            if (! $candidate) continue;

            $similarityPct = (int) round((float) $suggestion->score * 100);
            $candidateCategory = $candidate->category?->name ?? $candidate->residentCategory?->name ?? 'Uncategorized';
            $candidatePurok = $candidate->purok?->name ?? $candidate->residentPurok?->name;
            $candidateIsEmergency = $candidate->is_emergency || $candidate->status === 'emergency_flagged';
            $candidateIsClosed = in_array($candidate->status, \App\Models\Report::CLOSED_STATUSES, true);
            $signals = is_array($suggestion->matched_signals) ? $suggestion->matched_signals : [];
          @endphp
          <article class="rounded-xl border border-slate-200 bg-white p-3 space-y-2.5 shadow-sm" data-duplicate-card="{{ $suggestion->id }}">
            {{-- Top summary badges --}}
            <div class="flex flex-wrap items-center justify-between gap-1.5">
              <div class="flex items-center gap-1.5 flex-wrap">
                <span class="rounded-full bg-amber-50 text-amber-800 border border-amber-200 px-2 py-0.5 text-[10px] font-bold">
                  {{ $similarityPct }}% match
                </span>
                <a href="{{ route('admin.reports.show', $candidate) }}" target="_blank" rel="noopener noreferrer" class="font-mono text-xs font-bold text-blue-700 hover:underline">
                  {{ $candidate->tracking_code }}
                </a>
                <x-status-badge :status="$candidate->status" class="text-[10px]" />
              </div>
              <span class="text-[11px] text-slate-500">{{ $candidate->created_at?->format('M d, Y h:i A') }}</span>
            </div>

            {{-- Metadata line --}}
            <div class="text-[11px] text-slate-600">
              <strong>{{ $candidateCategory }}</strong> · {{ $candidatePurok ?? 'No purok' }}@if($candidate->landmark) · {{ \Illuminate\Support\Str::limit($candidate->landmark, 45) }}@endif
            </div>

            {{-- Similarity signals tags --}}
            @if(!empty($signals))
              <div class="flex flex-wrap gap-1">
                @if(!empty($signals['category_match']))
                  <span class="rounded bg-slate-100 text-slate-700 px-1.5 py-0.5 text-[10px] font-medium">Same category</span>
                @endif
                @if(isset($signals['distance_meters']))
                  <span class="rounded bg-slate-100 text-slate-700 px-1.5 py-0.5 text-[10px] font-medium">{{ $signals['distance_meters'] }} m away</span>
                @elseif(!empty($signals['purok_match']))
                  <span class="rounded bg-slate-100 text-slate-700 px-1.5 py-0.5 text-[10px] font-medium">Same purok</span>
                @endif
                @if(!empty($signals['landmark_match']))
                  <span class="rounded bg-blue-50 text-blue-700 border border-blue-200 px-1.5 py-0.5 text-[10px] font-medium">Landmark match</span>
                @endif
                @if(!empty($signals['ai_reason']))
                  <span class="rounded bg-purple-50 text-purple-700 border border-purple-200 px-1.5 py-0.5 text-[10px] font-medium">AI evaluated</span>
                @endif
              </div>
            @endif

            {{-- Excerpt of description --}}
            <p class="text-xs text-slate-700 bg-slate-50 rounded-lg p-2 border border-slate-100 m-0">
              {{ \Illuminate\Support\Str::limit($candidate->description, 140) }}
            </p>

            {{-- AI / Rule explanation if present --}}
            @if(!empty($signals['ai_reason']))
              <div class="text-[11px] text-purple-900 bg-purple-50/60 rounded-lg p-2 border border-purple-100 italic">
                <i class="fa-solid fa-sparkles text-purple-600 mr-1"></i> {{ $signals['ai_reason'] }}
              </div>
            @endif

            {{-- Action buttons row --}}
            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-slate-100">
              {{-- Left group: Compare & Dismiss --}}
              <div class="flex items-center gap-1.5">
                <button type="button" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-bold px-2.5 py-1 transition"
                        data-open-dialog="compare-modal-{{ $suggestion->id }}">
                  <i class="fa-solid fa-columns mr-1 text-slate-500"></i> Compare
                </button>
                <form method="POST" action="{{ route('admin.reports.duplicate.dismiss', [$report, $suggestion->id]) }}" class="inline">
                  @csrf
                  @method('PATCH')
                  <input type="hidden" name="note" value="Dismissed by staff during review">
                  <button type="submit" class="rounded-lg border border-transparent hover:border-slate-300 text-slate-500 hover:text-slate-800 text-xs font-semibold px-2 py-1 transition">
                    Dismiss
                  </button>
                </form>
              </div>

              {{-- Right group: Link, Mark Related, or Recurring / Reopen --}}
              <div class="flex items-center gap-1.5">
                @if($candidateIsClosed)
                  {{-- Closed Candidate actions --}}
                  <button type="button" class="rounded-lg border border-amber-300 bg-amber-50 hover:bg-amber-100 text-amber-800 text-xs font-bold px-2.5 py-1 transition"
                          data-open-dialog="mark-reference-modal"
                          data-reference-id="{{ $candidate->id }}"
                          data-reference-type="recurring">
                    <i class="fa-solid fa-repeat mr-1"></i> Mark Recurring
                  </button>
                  <button type="button" class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-2.5 py-1 transition"
                          data-open-dialog="reopen-and-link-modal"
                          data-primary-id="{{ $candidate->id }}"
                          data-primary-code="{{ $candidate->tracking_code }}">
                    <i class="fa-solid fa-folder-open mr-1"></i> Reopen &amp; Link
                  </button>
                @elseif($canMergeDuplicate && ! $candidateIsEmergency && ! $isLinked)
                  <button type="button" class="rounded-lg border border-slate-300 bg-white hover:bg-slate-50 text-slate-700 text-xs font-semibold px-2 py-1 transition"
                          data-open-dialog="mark-reference-modal"
                          data-reference-id="{{ $candidate->id }}"
                          data-reference-type="related">
                    Mark Related
                  </button>
                  <button type="button" class="rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold px-2.5 py-1 transition shadow-sm"
                          data-open-dialog="duplicate-modal"
                          data-duplicate-candidate-id="{{ $candidate->id }}">
                    <i class="fa-solid fa-link mr-1"></i> Link as duplicate
                  </button>
                @endif
              </div>
            </div>
          </article>

          {{-- Individual Compare Modal for this suggestion --}}
          <dialog id="compare-modal-{{ $suggestion->id }}" class="review-modal max-w-4xl w-full">
            <div class="bg-white rounded-2xl overflow-hidden flex flex-col max-h-[85vh]">
              <header class="review-modal-header border-b border-slate-200 px-4 py-3 flex items-center justify-between">
                <div class="flex items-center gap-2">
                  <i class="fa-solid fa-columns text-blue-600"></i>
                  <strong class="text-sm font-bold text-slate-900">Compare Concerns: {{ $report->tracking_code }} vs {{ $candidate->tracking_code }}</strong>
                </div>
                <button type="button" class="review-modal-close text-slate-400 hover:text-slate-600" data-close-modal aria-label="Close">&times;</button>
              </header>

              <div class="p-4 overflow-y-auto space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                  {{-- Column 1: Current Report --}}
                  <div class="rounded-xl border-2 border-blue-200 bg-blue-50/20 p-3 space-y-3">
                    <div class="flex items-center justify-between border-b border-blue-100 pb-2">
                      <span class="text-xs font-extrabold text-blue-900 uppercase tracking-wide">Current Report</span>
                      <span class="font-mono text-xs font-bold text-blue-700">{{ $report->tracking_code }}</span>
                    </div>

                    <div class="space-y-2 text-xs">
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Submitted</span>
                        <span class="text-slate-800 font-medium">{{ $report->created_at?->format('M d, Y h:i A') }}</span>
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Reporter (Staff only)</span>
                        <span class="text-slate-800 font-medium">
                          {{ $report->reporter_name ?? 'Anonymous' }}
                          @if($report->reporter_phone || $report->reporter_email)
                            ({{ $report->reporter_phone ?? $report->reporter_email }})
                          @endif
                        </span>
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Category &amp; Status</span>
                        <div class="flex items-center gap-1.5 mt-0.5">
                          <span class="font-semibold text-slate-800">{{ $report->category?->name ?? 'Uncategorized' }}</span>
                          <x-status-badge :status="$report->status" class="text-[10px]" />
                        </div>
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Location</span>
                        <span class="text-slate-800 font-medium">{{ $report->purok?->name ?? 'No purok' }} @if($report->landmark) · {{ $report->landmark }} @endif</span>
                        @if($report->lat && $report->lng)
                          <div class="text-[10px] text-blue-600 font-mono mt-0.5">({{ $report->lat }}, {{ $report->lng }})</div>
                        @endif
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Description</span>
                        <p class="text-xs text-slate-800 bg-white p-2.5 rounded-lg border border-slate-200 mt-1 leading-relaxed">
                          {{ $report->description }}
                        </p>
                      </div>
                      @if($report->photos->isNotEmpty())
                        <div>
                          <span class="text-slate-500 font-semibold block text-[10px] uppercase mb-1">Photos ({{ $report->photos->count() }})</span>
                          <div class="flex gap-1.5 overflow-x-auto">
                            @foreach($report->photos as $p)
                              <img src="{{ route('admin.reports.photos.show', [$report, $p]) }}" class="h-16 w-16 rounded-lg object-cover border border-slate-200">
                            @endforeach
                          </div>
                        </div>
                      @endif
                    </div>
                  </div>

                  {{-- Column 2: Candidate Report --}}
                  <div class="rounded-xl border border-slate-200 bg-white p-3 space-y-3">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                      <span class="text-xs font-extrabold text-slate-600 uppercase tracking-wide">Candidate Match</span>
                      <a href="{{ route('admin.reports.show', $candidate) }}" target="_blank" class="font-mono text-xs font-bold text-blue-700 hover:underline">
                        {{ $candidate->tracking_code }} <i class="fa-solid fa-arrow-up-right-from-square text-[10px]"></i>
                      </a>
                    </div>

                    <div class="space-y-2 text-xs">
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Submitted</span>
                        <span class="text-slate-800 font-medium">{{ $candidate->created_at?->format('M d, Y h:i A') }}</span>
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Reporter (Staff only)</span>
                        <span class="text-slate-800 font-medium">
                          {{ $candidate->reporter_name ?? 'Anonymous' }}
                          @if($candidate->reporter_phone || $candidate->reporter_email)
                            ({{ $candidate->reporter_phone ?? $candidate->reporter_email }})
                          @endif
                        </span>
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Category &amp; Status</span>
                        <div class="flex items-center gap-1.5 mt-0.5">
                          <span class="font-semibold text-slate-800">{{ $candidateCategory }}</span>
                          <x-status-badge :status="$candidate->status" class="text-[10px]" />
                        </div>
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Location</span>
                        <span class="text-slate-800 font-medium">{{ $candidatePurok ?? 'No purok' }} @if($candidate->landmark) · {{ $candidate->landmark }} @endif</span>
                        @if($candidate->lat && $candidate->lng)
                          <div class="text-[10px] text-blue-600 font-mono mt-0.5">({{ $candidate->lat }}, {{ $candidate->lng }})</div>
                        @endif
                      </div>
                      <div>
                        <span class="text-slate-500 font-semibold block text-[10px] uppercase">Description</span>
                        <p class="text-xs text-slate-800 bg-slate-50 p-2.5 rounded-lg border border-slate-200 mt-1 leading-relaxed">
                          {{ $candidate->description }}
                        </p>
                      </div>
                      @if($candidate->photos->isNotEmpty())
                        <div>
                          <span class="text-slate-500 font-semibold block text-[10px] uppercase mb-1">Photos ({{ $candidate->photos->count() }})</span>
                          <div class="flex gap-1.5 overflow-x-auto">
                            @foreach($candidate->photos as $p)
                              <img src="{{ route('admin.reports.photos.show', [$candidate, $p]) }}" class="h-16 w-16 rounded-lg object-cover border border-slate-200">
                            @endforeach
                          </div>
                        </div>
                      @endif
                    </div>
                  </div>
                </div>
              </div>

              <footer class="review-modal-footer border-t border-slate-200 px-4 py-3 flex items-center justify-between bg-slate-50">
                <button type="button" class="review-button review-button-outline" data-close-modal>Close</button>
                <div class="flex items-center gap-2">
                  @if($canMergeDuplicate && ! $candidateIsEmergency && ! $isLinked)
                    <button type="button" class="review-button review-button-primary"
                            data-close-modal
                            data-open-dialog="duplicate-modal"
                            data-duplicate-candidate-id="{{ $candidate->id }}">
                      Link as Duplicate
                    </button>
                  @endif
                </div>
              </footer>
            </div>
          </dialog>
        @endforeach
      </div>
    @endif
  </div>

  {{-- Confirmed References (Related, Recurring, Supplemental) --}}
  @if(isset($confirmedReferenceLinks) && $confirmedReferenceLinks->isNotEmpty())
    <div class="space-y-2 pt-2 border-t border-slate-200">
      <h3 class="text-xs font-bold text-slate-900 flex items-center gap-1.5 m-0">
        <i class="fa-solid fa-paperclip text-slate-500"></i>
        <span>Referenced Reports ({{ $confirmedReferenceLinks->count() }})</span>
      </h3>
      <div class="space-y-1.5">
        @foreach($confirmedReferenceLinks as $refLink)
          @php
            $targetReport = $refLink->concern_id === $report->id ? $refLink->primaryConcern : $refLink->concern;
          @endphp
          @if($targetReport)
            <div class="flex items-center justify-between p-2 rounded-lg border border-slate-200 bg-white text-xs">
              <div class="flex items-center gap-2">
                <span class="font-mono font-bold text-blue-700">{{ $targetReport->tracking_code }}</span>
                <span class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold uppercase text-slate-600">{{ $refLink->relationship_type }}</span>
                <span class="text-slate-500 text-[11px] truncate max-w-[200px]">{{ $refLink->reason }}</span>
              </div>
              <a href="{{ route('admin.reports.show', $targetReport) }}" class="text-blue-600 hover:underline text-[11px] font-bold">View →</a>
            </div>
          @endif
        @endforeach
      </div>
    </div>
  @endif
</div>
