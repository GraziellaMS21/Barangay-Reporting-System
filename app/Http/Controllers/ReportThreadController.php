<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreReportThreadMessageRequest;
use App\Models\Report;
use App\Models\ReportThreadMessage;
use App\Support\AssignmentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportThreadController extends Controller
{
    public function store(StoreReportThreadMessageRequest $request, Report $report): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();
        DB::transaction(function () use ($report, $data, $user): void {
            $current = Report::query()->lockForUpdate()->findOrFail($report->id);
            abort_unless($current->assigned_to && (! AssignmentWorkspace::appliesTo($user) || (int) $current->assigned_to === (int) $user->id), 403);
            ReportThreadMessage::create([
                'report_id' => $current->id,
                'sender_id' => $user->id,
                'sender_role' => AssignmentWorkspace::appliesTo($user) ? 'assignee' : 'staff',
                'body' => $data['body'],
                'photo_path' => isset($data['attachment']) ? $data['attachment']->store('report_thread_photos', 'local') : null,
            ]);
        });

        return back()->with('success', 'Message sent.');
    }

    public function photo(Request $request, Report $report, ReportThreadMessage $message): StreamedResponse
    {
        abort_unless(AssignmentWorkspace::canCoordinate($request->user()), 403);
        abort_if(AssignmentWorkspace::appliesTo($request->user()) && (int) $report->assigned_to !== (int) $request->user()->id, 403);
        abort_unless((int) $message->report_id === (int) $report->id && $message->photo_path && Storage::disk('local')->exists($message->photo_path), 404);

        return Storage::disk('local')->response($message->photo_path);
    }
}
