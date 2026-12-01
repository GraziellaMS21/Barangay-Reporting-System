<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConcernInfoRequest extends Model
{
    public const TYPE_BLOTTER = 'blotter';

    public const TYPE_COMPLAINT = 'complaint';

    public const STATUS_PENDING = 'pending';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'report_id',
        'form_type',
        'token_hash',
        'status',
        'expires_at',
        'created_by',
        'submitted_at',
        'submitted_data',
        'attachments',
        'converted_blotter_id',
        'converted_complaint_id',
        'converted_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'converted_at' => 'datetime',
            'submitted_data' => 'array',
            'attachments' => 'array',
        ];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(Report::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function convertedBlotter(): BelongsTo
    {
        return $this->belongsTo(Blotter::class, 'converted_blotter_id');
    }

    public function convertedComplaint(): BelongsTo
    {
        return $this->belongsTo(ComplaintIntake::class, 'converted_complaint_id');
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }

    /**
     * Generate a random unguessable 32-byte (64 hex chars) token and return [plain, hash].
     *
     * @return array{0: string, 1: string}
     */
    public static function generateTokenPair(): array
    {
        $plain = bin2hex(random_bytes(32));

        return [$plain, self::hashToken($plain)];
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED
            || ($this->status === self::STATUS_PENDING && $this->expires_at !== null && $this->expires_at->isPast());
    }

    public function isUsable(): bool
    {
        return $this->status === self::STATUS_PENDING && ! $this->isExpired();
    }

    public function effectiveStatus(): string
    {
        if ($this->status === self::STATUS_PENDING && $this->isExpired()) {
            return self::STATUS_EXPIRED;
        }

        return $this->status;
    }
}
