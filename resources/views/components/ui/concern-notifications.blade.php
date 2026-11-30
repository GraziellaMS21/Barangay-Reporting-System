@props(['internal' => false])
@php
    $user = auth()->user();
    $messages = \App\Models\ReportThreadMessage::query()->unreadBy($user)
        ->where('sender_role', $internal ? 'staff' : 'assignee')
        ->when($internal, fn ($query) => $query->whereHas('report', fn ($reports) => $reports->where('assigned_to', $user->id)->where('status', '!=', 'returned_to_staff')))
        ->with('report:id,tracking_code')->latest('id')->limit(5)->get();
    $activity = collect();
    if ($internal || setting('closure_mode') === 'staff_verification') {
        $query = \App\Models\StatusLog::query()->where('notify_user_id', $user->id);
        if ($internal) {
            $query->whereHas('report', fn ($reports) => $reports->where('assigned_to', $user->id)->where('status', '!=', 'returned_to_staff'));
            $query->where(fn ($logs) => $logs->where('to_status', 'routed')->orWhere('update_type', 'review_info_edited')
                ->orWhere(fn ($rework) => $rework->where('to_status', 'in_progress')
                    ->whereIn('from_status', ['awaiting_confirmation', 'resolved'])));
        }
        $activity = $query->where('created_at', '>=', now()->subDays(7))->latest('id')->limit(5)->get();
    }
@endphp
<details class="relative">
    <summary class="cursor-pointer list-none text-sm" aria-label="Concern notifications">
        <i class="fa-solid fa-bell" aria-hidden="true"></i> {{ $messages->count() + $activity->count() }}
    </summary>
    <div class="absolute right-0 z-40 mt-2 w-56 rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700 shadow-lg">
        @foreach($messages as $message)
            <a class="block py-1" href="{{ route($internal ? 'assignments.show' : 'admin.reports.show', $message->report_id) }}">New message on {{ $message->report->tracking_code }}</a>
        @endforeach
        @foreach($activity as $entry)
            <a class="block py-1" href="{{ route($internal ? 'assignments.show' : 'admin.reports.show', $entry->report_id) }}">{{ $entry->update_type === 'review_info_edited' ? 'Review info updated' : ($internal ? ($entry->to_status === 'routed' ? 'Assigned concern' : ($entry->from_status === 'resolved' ? 'Reopened concern' : 'Returned for rework')) : ($entry->to_status === 'awaiting_confirmation' ? 'For Verification' : $entry->update_title)) }} &middot; {{ $entry->created_at->diffForHumans() }}</a>
        @endforeach
        @if($messages->isEmpty() && $activity->isEmpty())
            No recent concern notifications.
        @endif
    </div>
</details>
