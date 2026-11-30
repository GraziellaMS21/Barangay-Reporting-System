              <h3 class="font-bold">For Verification</h3>
              @php
                $proposal = $report->resolutionProofs->sortByDesc('id')->first();
              @endphp
              @if($proposal)
                <p class="text-xs text-slate-600">Submitted by {{ $proposal->user?->name ?? 'Assignee' }}</p>
                <p class="whitespace-pre-wrap text-sm">{{ $proposal->note }}</p>
                @if($proposal->no_photo_reason)
                  <p class="text-sm">Reason no proof photo was submitted: {{ $proposal->no_photo_reason }}</p>
                @endif
              @endif
              <div class="flex flex-wrap gap-2">
                @foreach($report->proofPhotos as $photo)
                  @php
                    $proofUrl = route('admin.reports.proof-photos.show', [$report, $photo]);
                  @endphp
                  <a href="{{ $proofUrl }}" target="_blank" rel="noopener">
                    <img src="{{ $proofUrl }}" alt="Resolution proof photo {{ $loop->iteration }}" class="size-20 rounded-lg object-cover" loading="lazy">
                  </a>
                @endforeach
              </div>
              @php
                $assignedBy = \Illuminate\Support\Facades\DB::table('report_assignment_history')
                    ->where('active_report_id', $report->id)
                    ->value('sent_by');
                $canVerify = auth()->user()?->isAdmin()
                    || (int) $report->reviewed_by === (int) auth()->id()
                    || ((int) $assignedBy > 0 && (int) $assignedBy === (int) auth()->id())
                    || (auth()->user()?->isStaff() && auth()->user()?->hasPermission('reports.assign'));
              @endphp
              @if($canVerify)
                <form method="POST" action="{{ route('admin.reports.close', $report) }}" class="space-y-2">
                  @csrf
                  <button class="btn btn-navy" name="verification_action" value="close">Verify &amp; close</button>
                </form>
                <form method="POST" action="{{ route('admin.reports.close', $report) }}" class="space-y-2">
                  @csrf
                  <label for="rework-reason" class="block text-xs font-semibold">Reason for rework</label>
                  <textarea id="rework-reason" name="reason" required maxlength="1000" class="w-full rounded-lg border border-slate-300 p-2">{{ old('reason') }}</textarea>
                  <button class="btn btn-outline" name="verification_action" value="rework">Send back to assignee</button>
                </form>
              @endif
