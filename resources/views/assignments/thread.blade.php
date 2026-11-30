@if($thread !== null)
    <x-ui.card title="Coordination thread">
        @if($thread['unread'] > 0)
            <p class="mb-2 text-xs font-semibold text-blue-800">{{ $thread['unread'] }} unread</p>
        @endif
        <ol class="max-h-96 space-y-3 overflow-y-auto">
            @forelse($thread['messages'] as $entry)
                <li class="rounded-lg bg-slate-50 p-3 text-sm">
                    <strong>{{ $entry->sender?->name ?? 'System' }}</strong>
                    <time class="text-xs text-slate-500">{{ $entry->created_at->format('M j, Y g:i A') }}</time>
                    <p class="whitespace-pre-wrap break-words">{{ $entry->body }}</p>
                    @if($entry->photo_path)
                        <a class="text-blue-800 underline" href="{{ route($staffThread ? 'admin.reports.thread.photo' : 'assignments.thread.photo', [$report, $entry]) }}">View attached photo</a>
                    @endif
                </li>
            @empty
                <li class="text-sm text-slate-600">No coordination messages yet.</li>
            @endforelse
        </ol>
        @if($report->assigned_to)
            <form class="mt-4 space-y-2" method="POST" action="{{ route($staffThread ? 'admin.reports.thread.store' : 'assignments.thread.store', $report) }}" enctype="multipart/form-data">
                @csrf
                <label class="block text-sm font-semibold" for="thread-body">Private message</label>
                <textarea class="w-full rounded-lg border border-slate-300 p-2 text-sm" id="thread-body" name="body" rows="2" required maxlength="2000">{{ old('body') }}</textarea>
                @error('body')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                <label class="block text-xs" for="thread-photo">Photo (optional)</label>
                <input class="w-full text-sm" id="thread-photo" name="attachment" type="file" accept="{{ config('reports.proof_photos.accept') }}">
                @error('attachment')<p class="text-sm text-red-700">{{ $message }}</p>@enderror
                <button class="btn btn-navy btn-small">Send message</button>
            </form>
        @endif
    </x-ui.card>
@endif
