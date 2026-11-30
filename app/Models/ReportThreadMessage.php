<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class ReportThreadMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['report_id', 'sender_id', 'sender_role', 'body', 'photo_path'];

    public static function openFor(Report $report, User $user): array
    {
        $query = self::query()->where('report_id', $report->id);
        $unread = (clone $query)->unreadBy($user)->count();
        $messages = $query->with('sender:id,name')->orderBy('id')->get();
        if ($messages->isNotEmpty()) {
            DB::table('report_thread_reads')->updateOrInsert(
                ['report_id' => $report->id, 'user_id' => $user->id],
                ['last_message_id' => $messages->last()->id]
            );
        }

        return compact('messages', 'unread');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function scopeUnreadBy(Builder $query, User $user): Builder
    {
        return $query->where('sender_id', '!=', $user->id)
            ->where('id', '>', fn ($reads) => $reads->from('report_thread_reads')
                ->selectRaw('COALESCE(MAX(last_message_id), 0)')
                ->whereColumn('report_thread_reads.report_id', 'report_thread_messages.report_id')
                ->where('user_id', $user->id));
    }
}
