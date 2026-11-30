<a class="text-sm font-semibold text-blue-800" href="{{ route('assignments.index') }}">&larr; Assigned to me</a>
@if($errors->any())
    <ul class="form-errors" role="alert">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
@endif
<div class="grid min-w-0 gap-4 lg:grid-cols-2">
    <div class="min-w-0 space-y-4">
        <x-ui.card :title="$report->tracking_code">
            <p class="text-sm font-semibold">{{ $report->category?->name ?? 'Unclassified' }} &middot; {{ $report->urgency ?? 'No priority' }}</p>
            <p class="my-2">
                @if($report->status === 'awaiting_confirmation' && setting('closure_mode') === 'staff_verification')
                    <strong>For Verification</strong>
                @else
                    <x-status-badge :status="$report->status" />
                @endif
            </p>
            <p class="whitespace-pre-wrap break-words text-sm">{{ $report->staff_description ?: $report->description }}</p>
            <p class="mt-3 text-sm"><strong>Location:</strong> {{ collect([$report->purok?->name, $report->landmark])->filter()->implode(' · ') ?: 'Not provided' }}</p>
            @if($report->lat !== null && $report->lng !== null)
                <a class="text-sm underline" href="https://www.google.com/maps/search/?api=1&amp;query={{ $report->lat }},{{ $report->lng }}" target="_blank" rel="noopener">View location on map</a>
            @endif
            <div class="mt-3 flex flex-wrap gap-2">
                @foreach($report->photos as $photo)
                    <a href="{{ route('assignments.photos.show', [$report, $photo]) }}"><img class="size-20 rounded-lg object-cover" src="{{ route('assignments.photos.show', [$report, $photo]) }}" alt="Concern photo {{ $loop->iteration }}"></a>
                @endforeach
                @if($report->photos->isEmpty() && $report->photo_path)
                    <a href="{{ route('assignments.photo', $report) }}">View concern photo</a>
                @endif
            </div>
        </x-ui.card>
        @if($instruction)
            <x-ui.card title="Instruction to assignee">
                <p class="whitespace-pre-wrap break-words text-sm">{{ $instruction }}</p>
            </x-ui.card>
        @endif
    </div>
    @if($canWork)
        <div class="min-w-0 space-y-4">
            <x-ui.card title="Log progress update">
                <form method="POST" action="{{ route('assignments.updates.store', $report) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <x-ui.form-field name="update_type" label="Update type" required>
                        <select id="update_type" name="update_type" class="w-full rounded-lg border border-slate-300 p-2" required>
                            @foreach(\App\Support\AssignmentWorkspace::UPDATE_TYPES as $type)
                                <option value="{{ $type }}" @selected(old('update_type') === $type)>{{ \App\Models\Report::UPDATE_TYPES[$type]['label'] }}</option>
                            @endforeach
                        </select>
                    </x-ui.form-field>
                    <x-ui.form-field name="expected_completion_date" label="Expected completion date">
                        <input id="expected_completion_date" name="expected_completion_date" type="date" min="{{ today()->toDateString() }}" value="{{ old('expected_completion_date') }}" class="w-full rounded-lg border border-slate-300 p-2">
                    </x-ui.form-field>
                    <x-ui.form-field name="message" label="Message to resident">
                        <textarea id="message" name="message" maxlength="2000" class="w-full rounded-lg border border-slate-300 p-2">{{ old('message') }}</textarea>
                    </x-ui.form-field>
                    <x-ui.form-field name="internal_note" label="Internal note">
                        <textarea id="internal_note" name="internal_note" maxlength="2000" class="w-full rounded-lg border border-slate-300 p-2">{{ old('internal_note') }}</textarea>
                    </x-ui.form-field>
                    <x-ui.form-field name="photos" label="Progress photos" hint="Up to 5 photos, 5 MB each.">
                        <input id="photos" type="file" name="photos[]" accept="{{ config('reports.proof_photos.accept') }}" multiple class="w-full text-sm">
                    </x-ui.form-field>
                    <button class="btn btn-navy">Post update</button>
                </form>
            </x-ui.card>
            <x-ui.card title="Mark resolved">
                <form method="POST" action="{{ route('assignments.resolve', $report) }}" enctype="multipart/form-data" class="space-y-3">
                    @csrf
                    <x-ui.form-field name="note" label="Resolution note" required>
                        <textarea id="note" name="note" maxlength="2000" required class="w-full rounded-lg border border-slate-300 p-2">{{ old('note') }}</textarea>
                    </x-ui.form-field>
                    <x-ui.form-field name="proof_photos" label="Proof photos" hint="Up to 5 photos, 5 MB each.">
                        <input id="proof_photos" type="file" name="proof_photos[]" accept="{{ config('reports.proof_photos.accept') }}" multiple class="w-full text-sm">
                    </x-ui.form-field>
                    <button class="btn btn-navy">Mark resolved</button>
                </form>
            </x-ui.card>
            <x-ui.card title="Return to staff">
                <form method="POST" action="{{ route('assignments.return', $report) }}" class="space-y-3">
                    @csrf
                    <x-ui.form-field name="reason" label="Reason" required>
                        <textarea id="reason" name="reason" maxlength="1000" required class="w-full rounded-lg border border-slate-300 p-2">{{ old('reason') }}</textarea>
                    </x-ui.form-field>
                    <button class="btn btn-outline">Return to staff</button>
                </form>
            </x-ui.card>
        </div>
    @endif
</div>
@include('assignments.thread', ['staffThread' => false])
        <x-ui.card title="Timeline">
            <ol class="divide-y divide-slate-200">
                @forelse($timeline as $entry)
                    @php
                        $addressed = (int) $entry->notify_user_id === (int) auth()->id();
                        $instruction = $addressed && $entry->to_status === 'routed' ? $entry->internal_note : null;
                        $rework = $addressed && $entry->from_status === 'awaiting_confirmation' && $entry->to_status === 'in_progress';
                    @endphp
                    <li class="py-3 text-sm">
                        <strong>{{ $rework ? 'Returned for rework' : $entry->update_title }}</strong>
                        <p class="text-xs text-slate-600">{{ $entry->created_at->format('M j, Y g:i A') }} &middot; {{ $entry->user?->name ?? 'System' }}</p>
                        @if($entry->visible_to_resident || $rework)<p class="break-words">{{ $entry->note }}</p>@endif
                        @if((int) $entry->user_id === (int) auth()->id() && $entry->update_type && $entry->internal_note)<p class="break-words"><strong>Your internal note:</strong> {{ $entry->internal_note }}</p>@endif
                        @if($instruction)<p class="break-words"><strong>Instruction to assignee:</strong> {{ $instruction }}</p>@endif
                    </li>
                @empty
                    <li class="text-sm text-slate-600">No updates to show.</li>
                @endforelse
            </ol>
        </x-ui.card>
