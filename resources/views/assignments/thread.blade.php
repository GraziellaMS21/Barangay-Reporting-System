@if($thread !== null)
    <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
            <div class="flex items-center gap-2">
                <div class="flex h-8 w-8 items-center justify-center rounded-lg bg-blue-50 text-blue-600">
                    <i class="fa-solid fa-comments text-sm"></i>
                </div>
                <div>
                    <h2 class="text-sm font-bold text-slate-900">Coordination thread</h2>
                    <p class="text-[11px] text-slate-500">Internal communication between assignee and intake desk</p>
                </div>
            </div>
            @if($thread['unread'] > 0)
                <span class="inline-flex items-center gap-1 rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-bold text-blue-800 border border-blue-200">
                    <span class="h-1.5 w-1.5 rounded-full bg-blue-600 animate-pulse"></span>
                    {{ $thread['unread'] }} unread
                </span>
            @endif
        </div>

        <ol class="max-h-96 space-y-3 overflow-y-auto pr-1">
            @forelse($thread['messages'] as $entry)
                @php
                    $isMe = (int) ($entry->sender_id ?? $entry->user_id) === (int) auth()->id();
                @endphp
                <li class="flex flex-col {{ $isMe ? 'items-end' : 'items-start' }}">
                    <div class="max-w-[85%] rounded-2xl px-4 py-2.5 shadow-2xs {{ $isMe ? 'bg-blue-600 text-white rounded-br-xs' : 'bg-slate-100 text-slate-800 rounded-bl-xs border border-slate-200/60' }}">
                        <div class="flex items-center gap-2 mb-1">
                            <strong class="text-xs font-semibold {{ $isMe ? 'text-blue-100' : 'text-slate-900' }}">
                                {{ $entry->sender?->name ?? 'System' }}
                                @if($entry->sender_role)
                                    <span class="text-[10px] font-normal uppercase opacity-75">({{ $entry->sender_role }})</span>
                                @endif
                            </strong>
                            <time class="text-[10px] {{ $isMe ? 'text-blue-200' : 'text-slate-400' }}">
                                {{ $entry->created_at->format('M j, Y g:i A') }}
                            </time>
                        </div>
                        <p class="text-xs whitespace-pre-wrap break-words leading-relaxed {{ $isMe ? 'text-white' : 'text-slate-700' }}">{{ $entry->body }}</p>
                        @if($entry->photo_path)
                            <div class="mt-2 pt-2 border-t {{ $isMe ? 'border-blue-500/40' : 'border-slate-200' }}">
                                <a class="inline-flex items-center gap-1 text-xs font-medium underline {{ $isMe ? 'text-blue-100 hover:text-white' : 'text-blue-700 hover:text-blue-900' }}" href="{{ route($staffThread ? 'admin.reports.thread.photo' : 'assignments.thread.photo', [$report, $entry]) }}">
                                    <i class="fa-solid fa-paperclip text-[10px]"></i>
                                    <span>View attached photo</span>
                                </a>
                            </div>
                        @endif
                    </div>
                </li>
            @empty
                <li class="p-6 text-center text-xs text-slate-500 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                    <i class="fa-regular fa-comment-dots text-xl text-slate-300 mb-1 block"></i>
                    No coordination messages yet. Use the message form below to post private updates {{ $staffThread ? 'to the assigned committee member' : 'to the intake officer' }}.
                </li>
            @endforelse
        </ol>

        @if($report->assigned_to)
            <form class="mt-4 border-t border-slate-100 pt-4 space-y-3" method="POST" action="{{ route($staffThread ? 'admin.reports.thread.store' : 'assignments.thread.store', $report) }}" enctype="multipart/form-data">
                @csrf
                <div>
                    <label class="block text-xs font-bold uppercase tracking-wider text-slate-700 mb-1" for="thread-body">
                        {{ $staffThread ? 'Private message to assignee (' . ($report->assignedUser?->name ?? 'Assignee') . ')' : 'Private message to intake desk' }}
                    </label>
                    <textarea class="w-full rounded-xl border border-slate-300 p-3 text-xs text-slate-800 shadow-2xs focus:border-blue-500 focus:outline-none focus:ring-1 focus:ring-blue-500" id="thread-body" name="body" rows="2" required maxlength="2000" placeholder="{{ $staffThread ? 'Type an internal note or query for the assignee...' : 'Type a note or query for the assigning officer...' }}">{{ old('body') }}</textarea>
                    @error('body')<p class="text-xs text-red-600 mt-1 font-semibold">{{ $message }}</p>@enderror
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <label class="inline-flex items-center gap-1.5 cursor-pointer text-xs font-medium text-slate-600 hover:text-slate-900 bg-slate-50 hover:bg-slate-100 px-3 py-1.5 rounded-lg border border-slate-200" for="thread-photo">
                            <i class="fa-solid fa-paperclip text-slate-400"></i>
                            <span>Attach photo (optional)</span>
                        </label>
                        <input class="sr-only" id="thread-photo" name="attachment" type="file" accept="{{ config('reports.proof_photos.accept') }}" onchange="document.getElementById('attachment-feedback').textContent = this.files[0]?.name || ''">
                        <span id="attachment-feedback" class="text-xs text-slate-500 truncate max-w-xs"></span>
                    </div>

                    <button class="btn btn-navy btn-small inline-flex items-center gap-1.5 rounded-lg px-4 py-2 text-xs font-semibold shadow-2xs">
                        <i class="fa-regular fa-paper-plane text-[10px]"></i>
                        <span>Send message</span>
                    </button>
                </div>
                @error('attachment')<p class="text-xs text-red-600 mt-1 font-semibold">{{ $message }}</p>@enderror
            </form>
        @endif
    </div>
@endif
