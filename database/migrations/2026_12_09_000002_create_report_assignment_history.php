<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('report_assignment_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('acknowledged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('active_report_id')->nullable()->unique()->constrained('reports')->cascadeOnDelete();
            foreach (['sent_at', 'acknowledged_at', 'in_progress_at', 'resolved_at', 'ended_at'] as $column) {
                $table->timestamp($column)->nullable();
            }
            $table->text('end_reason')->nullable();
        });

        $this->backfill();
    }

    public function backfill(): void
    {
        DB::table('reports')->whereNotNull('assigned_to')
            ->when(Schema::hasTable('offices'), fn ($q) => $q->whereNotExists(fn ($query) => $query->selectRaw('1')->from('offices')
                ->whereColumn('offices.id', 'reports.office_id')->where('is_external', true)))
            ->whereIn('status', ['routed', 'in_progress', 'on_hold', 'needs_info', 'awaiting_confirmation', 'resolved'])
            ->orderBy('id')->chunkById(200, function ($reports): void {
                foreach ($reports as $report) {
                    $logs = DB::table('status_logs')->where('report_id', $report->id);
                    $sent = (clone $logs)->where('to_status', 'routed')->where('notify_user_id', $report->assigned_to)->latest('id')->first();
                    $boundary = (clone $logs)->whereIn('to_status', ['returned_to_staff', 'referred'])->latest('id')->value('id');
                    if ($sent && $sent->id <= $boundary) {
                        $sent = null;
                    }
                    $work = (clone $logs)->where('user_id', $report->assigned_to)->where('id', '>', $sent?->id ?? $boundary ?? 0);
                    DB::table('report_assignment_history')->insert([
                        'report_id' => $report->id,
                        'active_report_id' => $report->id,
                        'assignee_id' => $report->assigned_to,
                        'sent_at' => $sent?->created_at,
                        'sent_by' => $sent?->user_id,
                        'in_progress_at' => in_array($report->status, ['in_progress', 'on_hold', 'needs_info', 'awaiting_confirmation', 'resolved'], true)
                            ? (clone $work)->whereIn('to_status', ['in_progress', 'on_hold'])->oldest('id')->value('created_at') : null,
                        'resolved_at' => in_array($report->status, ['awaiting_confirmation', 'resolved'], true)
                            ? ($work->where('to_status', 'awaiting_confirmation')->latest('id')->value('created_at') ?? $report->resolved_at) : null,
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_assignment_history');
    }
};
