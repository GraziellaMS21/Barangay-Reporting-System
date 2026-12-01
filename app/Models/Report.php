<?php

namespace App\Models;

use App\Models\Concerns\BelongsToFiscalYear;
use App\Services\ReportStatusService;
use App\Support\ReportStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class Report extends Model
{
    use BelongsToFiscalYear, HasFactory;

    protected $hidden = [
        'resident_access_token_hash',
        'resident_access_token',
    ];

    public const SOURCE_WEB = 'web';

    public const SOURCE_VOICE = 'voice';

    public const SOURCE_PHONE_LOG = 'phone_log';

    public const STATUSES = [
        'submitted' => 'Submitted',
        'under_review' => 'Under Review',
        'routed' => 'Routed',
        'in_progress' => 'In Progress',
        'on_hold' => 'On Hold',
        'returned_to_staff' => 'Returned to Staff',
        'resolved' => 'Resolved',
        'referred' => 'Referred',
        'merged' => 'Merged',
        'no_action' => 'No Action',
        'emergency_flagged' => 'Emergency Flagged',
        'needs_info' => 'Needs Info',
        'awaiting_confirmation' => 'Awaiting Confirmation',
        'reopened' => 'Reopened',
    ];

    public const NO_ACTION_REASONS = [
        'not_barangay_matter' => 'Not a barangay matter',
        'emergency_redirected' => 'Emergency redirected to 911 / hotlines',
        'cannot_resolve' => 'Cannot be resolved',
        'invalid_report' => 'Invalid / Spam / Test report',
        'resident_unreachable' => 'Resident unreachable',
        'converted_to_case' => 'Converted to dispute case',
    ];

    public const UPDATE_TYPES = [
        'inspection_scheduled' => [
            'label' => 'Inspection scheduled',
            'status' => 'in_progress',
            'template' => 'An inspection has been scheduled for this report. Barangay staff will assess the site.',
            'message_required' => false,
        ],
        'work_started' => [
            'label' => 'Work started / Crew dispatched',
            'status' => 'in_progress',
            'template' => 'Our crew has been assigned to your report and will begin work soon.',
            'message_required' => false,
        ],
        'waiting_materials' => [
            'label' => 'Waiting on materials/equipment',
            'status' => 'in_progress',
            'template' => 'Work is temporarily paused while waiting for required materials or equipment to arrive.',
            'message_required' => false,
        ],
        'needs_resident_input' => [
            'label' => 'Needs resident input',
            'status' => 'needs_info',
            'template' => 'We need additional information from you to proceed with this report. Please provide more details.',
            'message_required' => true,
        ],
        'referred_agency' => [
            'label' => 'Referred to another office/agency',
            'status' => 'referred',
            'template' => 'This matter has been referred to the appropriate government office/agency for further action.',
            'message_required' => true,
        ],
        'cannot_resolve' => [
            'label' => 'Cannot be resolved',
            'status' => 'no_action',
            'template' => 'This report cannot be resolved by the barangay at this time. Please see the explanation above.',
            'message_required' => true,
        ],
    ];

    public const LIFECYCLE_GROUPS = [
        'needs_review' => [
            'label' => 'Needs review',
            'statuses' => ['returned_to_staff', 'submitted', 'under_review', 'reopened'],
        ],
        'in_progress' => [
            'label' => 'In progress',
            'statuses' => ['routed', 'in_progress', 'on_hold'],
        ],
        'waiting' => [
            'label' => 'Waiting on others',
            'statuses' => ['needs_info', 'awaiting_confirmation', 'referred'],
        ],
        'done' => [
            'label' => 'Done',
            'statuses' => ['resolved', 'no_action', 'merged'],
        ],
    ];

    public const STATUS_GROUPS = [
        'needs_review' => [
            'label' => 'Needs review',
            'statuses' => ['returned_to_staff', 'submitted', 'under_review', 'reopened'],
        ],
        'in_progress' => [
            'label' => 'In progress',
            'statuses' => ['routed', 'in_progress', 'on_hold'],
        ],
        'waiting' => [
            'label' => 'Waiting on others',
            'statuses' => ['needs_info', 'awaiting_confirmation', 'referred'],
        ],
        'done' => [
            'label' => 'Done',
            'statuses' => ['resolved', 'no_action', 'merged'],
        ],
        'all' => [
            'label' => 'All',
            'statuses' => null,
        ],
        'new' => [
            'label' => 'New',
            'statuses' => ['submitted', 'under_review'],
        ],
        'active' => [
            'label' => 'Active',
            'statuses' => ['routed', 'in_progress', 'needs_info', 'awaiting_confirmation', 'reopened'],
        ],
        'resolved' => [
            'label' => 'Resolved',
            'statuses' => ['resolved'],
        ],
        'closed-other' => [
            'label' => 'Others',
            'statuses' => ['referred', 'merged', 'no_action'],
        ],
    ];

    public const MANUAL_STATUSES = [
        'under_review',
        'routed',
        'in_progress',
        'needs_info',
        'awaiting_confirmation',
        'resolved',
        'no_action',
    ];

    public const CLOSED_STATUSES = [
        'resolved',
        'no_action',
        'merged',
        'referred',
    ];

    public const WORKLOAD_CLOSED_STATUSES = [
        'resolved',
        'no_action',
        'merged',
    ];

    protected $fillable = [
        'fiscal_year_id',
        'tracking_code',
        'resident_access_token_hash',
        'resident_access_token',
        'status',
        'source',
        'no_action_reason',
        'description',
        'staff_description',
        'description_provenance',
        'description_decided_by',
        'description_decided_at',
        'photo_mismatch',
        'reviewed_by',
        'reviewed_at',
        'review_note',
        'photo_path',
        'lat',
        'lng',
        'purok_id',
        'landmark',
        'jurisdiction_status',
        'jurisdiction_note',
        'jurisdiction_assessed_by',
        'jurisdiction_assessed_at',
        'reporter_email',
        'reporter_name',
        'reporter_contact',
        'status',
        'ai_status',
        'category_id',
        'office_id',
        'urgency',
        'resident_category_id',
        'resident_purok_id',
        'resident_landmark',
        'summary',
        'is_emergency',
        'priority_score',
        'merged_into_id',
        'primary_report_id',
        'resolved_at',
        'report_type',
        'answers',
        'is_ongoing',
        'is_recurring',
        'people_at_risk',
        'is_anonymous',
        'preferred_contact',
        'consent_at',
        'consent_recorded_by',
        'assigned_to',
        'due_at',
        'escalated_at',
        'resolution_confirmed_at',
        'reopened_count',
    ];

    protected function casts(): array
    {
        return [
            'is_emergency' => 'boolean',
            'photo_mismatch' => 'boolean',
            'lat' => 'float',
            'lng' => 'float',
            'resolved_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'description_decided_at' => 'datetime',
            'jurisdiction_assessed_at' => 'datetime',
            'answers' => 'array',
            'is_ongoing' => 'boolean',
            'is_recurring' => 'boolean',
            'people_at_risk' => 'boolean',
            'is_anonymous' => 'boolean',
            'consent_at' => 'datetime',
            'due_at' => 'datetime',
            'escalated_at' => 'datetime',
            'resolution_confirmed_at' => 'datetime',
            'resident_access_token' => 'encrypted',
        ];
    }

    public function consentRecordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'consent_recorded_by');
    }

    public function scopeAssignedWorkspaceVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where('status', '!=', 'returned_to_staff')->where(function (Builder $visible) use ($user): void {
            $visible->where('assigned_to', $user->id);

            if (config('reports.assignee_committee_visibility', false) && $user->office_id) {
                $visible->orWhere('office_id', $user->office_id);
            }
        });
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', self::CLOSED_STATUSES);
    }

    public function purok(): BelongsTo
    {
        return $this->belongsTo(Purok::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function residentCategory(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'resident_category_id');
    }

    public function residentPurok(): BelongsTo
    {
        return $this->belongsTo(Purok::class, 'resident_purok_id');
    }

    public function office(): BelongsTo
    {
        return $this->belongsTo(Office::class);
    }

    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    public function primaryReport(): BelongsTo
    {
        return $this->belongsTo(self::class, 'primary_report_id');
    }

    public function linkedReports(): HasMany
    {
        return $this->hasMany(self::class, 'primary_report_id');
    }

    public function complaintIntakes(): HasMany
    {
        return $this->hasMany(ComplaintIntake::class, 'source_report_id');
    }

    public function blotters(): HasMany
    {
        return $this->hasMany(Blotter::class, 'source_report_id');
    }

    public function linkedComplaintIntake(): ?ComplaintIntake
    {
        return $this->complaintIntakes()->first();
    }

    public function linkedBlotter(): ?Blotter
    {
        return $this->blotters()->first();
    }

    public function canRecordInBlotter(): bool
    {
        return ! in_array($this->status, self::CLOSED_STATUSES, true)
            && ! $this->is_emergency
            && $this->status !== 'emergency_flagged'
            && in_array($this->status, ['submitted', 'under_review', 'reopened', 'returned_to_staff', 'needs_info'], true);
    }

    public function canEndorseToIntake(): bool
    {
        return ! in_array($this->status, self::CLOSED_STATUSES, true)
            && ! $this->is_emergency
            && $this->status !== 'emergency_flagged'
            && in_array($this->status, ['submitted', 'under_review', 'reopened', 'returned_to_staff', 'needs_info'], true)
            && ! $this->complaintIntakes()->exists();
    }

    public function canTakeNoAction(): bool
    {
        if (in_array($this->status, self::CLOSED_STATUSES, true)) {
            return false;
        }

        return app(ReportStatusService::class)->canTransition($this->status, ReportStatus::NO_ACTION);
    }

    public function canFlagEmergency(): bool
    {
        return ! $this->is_emergency
            && $this->status !== 'emergency_flagged'
            && ! in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function canWithdrawRouting(): bool
    {
        return in_array($this->status, ['routed', 'in_progress', 'on_hold'], true)
            && ! in_array($this->status, self::CLOSED_STATUSES, true);
    }

    public function canOpenInfoChat(): bool
    {
        return $this->infoRequests()->exists()
            || in_array($this->status, ['submitted', 'under_review', 'reopened', 'routed', 'in_progress', 'needs_info'], true);
    }

    public function canOpenInfoChatInHeader(): bool
    {
        return $this->canOpenInfoChat()
            && ($this->reviewWorkspaceStep() > 1 || $this->isLinkedDuplicate() || in_array($this->status, self::CLOSED_STATUSES, true));
    }

    public function canMergeDuplicate(): bool
    {
        return ! $this->is_emergency
            && $this->status !== 'emergency_flagged'
            && in_array($this->status, ['submitted', 'under_review', 'reopened', 'returned_to_staff'], true);
    }

    public function isRouteable(): bool
    {
        return $this->reviewWorkspaceStep() < 3
            && in_array($this->status, ['submitted', 'under_review', 'reopened', 'needs_info', 'returned_to_staff'], true)
            && ! $this->is_emergency
            && $this->status !== 'emergency_flagged';
    }

    public function hasHeaderActions(): bool
    {
        if ($this->canOpenInfoChatInHeader()) {
            return true;
        }
        if ($this->canWithdrawRouting()) {
            return true;
        }
        if ($this->canFlagEmergency()) {
            return true;
        }
        if ($this->canMergeDuplicate() && ! $this->isLinkedDuplicate()) {
            return true;
        }
        if ($this->status === 'merged' || $this->isLinkedDuplicate()) {
            return true;
        }
        if ($this->isRouteable()) {
            return true;
        }

        return false;
    }

    public function reportLinksAsChild(): HasMany
    {
        return $this->hasMany(ReportLink::class, 'concern_id');
    }

    public function reportLinksAsPrimary(): HasMany
    {
        return $this->hasMany(ReportLink::class, 'primary_concern_id');
    }

    public function confirmedDuplicateLink(): HasOne
    {
        return $this->hasOne(ReportLink::class, 'concern_id')
            ->where('relationship_type', ReportLink::TYPE_DUPLICATE)
            ->where('status', ReportLink::STATUS_CONFIRMED);
    }

    public function isLinkedDuplicate(): bool
    {
        return $this->primary_report_id !== null;
    }

    public function isPrimary(): bool
    {
        return $this->primary_report_id === null && $this->linkedReports()->exists();
    }

    public function rootPrimary(): self
    {
        $visited = [$this->id];
        $current = $this;
        while ($current->primary_report_id !== null && $current->primaryReport) {
            if (in_array($current->primary_report_id, $visited, true)) {
                break;
            }
            $visited[] = $current->primary_report_id;
            $current = $current->primaryReport;
        }

        return $current;
    }

    public function getEffectiveStatusAttribute(): string
    {
        if ($this->isLinkedDuplicate() && $this->primaryReport) {
            return $this->primaryReport->status;
        }

        return $this->status;
    }

    public function aiResult(): HasOne
    {
        return $this->hasOne(ReportAiResult::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function latestWorkspaceActivity(): HasOne
    {
        return $this->hasOne(StatusLog::class)->latestOfMany();
    }

    public function workspaceCompletionUpdate(): HasOne
    {
        return $this->hasOne(StatusLog::class)->ofMany(['id' => 'max'], fn (Builder $query) => $query->whereNotNull('expected_completion_date'));
    }

    public function statusLogs(): HasMany
    {
        return $this->hasMany(StatusLog::class)->oldest();
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(Referral::class);
    }

    public function proofPhotos(): HasMany
    {
        return $this->hasMany(ReportProofPhoto::class)->oldest('id');
    }

    public function activeReferral(): HasOne
    {
        return $this->hasOne(Referral::class)
            ->whereNotIn('status', ['closed'])
            ->latestOfMany('id');
    }

    public function duplicateSuggestions(): HasMany
    {
        return $this->hasMany(ReportLink::class, 'concern_id')
            ->where('relationship_type', ReportLink::TYPE_DUPLICATE);
    }

    public function notificationLogs(): HasMany
    {
        return $this->hasMany(NotificationLog::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function internalNotes(): HasMany
    {
        return $this->hasMany(InternalNote::class);
    }

    public function infoRequests(): HasMany
    {
        return $this->hasMany(InfoRequest::class);
    }

    public function concernInfoRequests(): HasMany
    {
        return $this->hasMany(ConcernInfoRequest::class)->orderByDesc('created_at');
    }

    public function resolutionProofs(): HasMany
    {
        return $this->hasMany(ResolutionProof::class);
    }

    public function audio(): HasOne
    {
        return $this->hasOne(ReportAudio::class)->latestOfMany('id');
    }

    public function audios(): HasMany
    {
        return $this->hasMany(ReportAudio::class);
    }

    public function hasUnverifiedAudio(): bool
    {
        if (! $this->relationLoaded('audio')) {
            $this->load('audio');
        }

        return $this->audio !== null && $this->audio->needsVerification();
    }

    public function feedback(): HasOne
    {
        return $this->hasOne(Feedback::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ReportPhoto::class);
    }

    public function getRecommendedOffice(): ?Office
    {
        if ($this->office_id) {
            return $this->office;
        }

        $category = $this->category;
        if ($category) {
            $rule = RoutingRule::query()
                ->where('category_id', $category->id)
                ->first();

            return $rule?->office;
        }

        return null;
    }

    /**
     * Describe responsibility without changing the canonical workflow.
     *
     * Assignment is only responsibility. Acceptance happens when the report is
     * routed internally or referred externally. Intake statuses stay "not yet
     * accepted" even if a staff member is assigned for review.
     *
     * @return array{
     *     assigned: bool,
     *     accepted: bool,
     *     accepted_internal: bool,
     *     accepted_external: bool,
     *     under_review: bool,
     *     label: string,
     *     short_label: string,
     *     tone: string
     * }
     */
    public function reviewWorkspaceStep(): int
    {
        return match ($this->status) {
            'returned_to_staff' => 2,
            'routed', 'in_progress', 'on_hold', 'for_verification', 'awaiting_confirmation',
            'resolved', 'closed', 'referred', 'merged', 'no_action' => 3,
            default => $this->reviewed_at ? 2 : 1,
        };
    }

    public function responsibilityState(): array
    {
        $status = $this->status;
        $acceptedExternally = $status === 'referred';
        $acceptedInternally = in_array($status, [
            'routed',
            'in_progress',
            'awaiting_confirmation',
            'on_hold',
            'resolved',
            'no_action',
        ], true);
        $accepted = $acceptedInternally || $acceptedExternally;
        $assigned = $this->assigned_to !== null;
        $underReview = ! $accepted && in_array($status, [
            'submitted',
            'under_review',
            'reopened',
            'needs_info',
            'emergency_flagged',
        ], true);

        if ($status === 'returned_to_staff') {
            $assigned = false;
            $label = 'Returned to staff - needs rerouting';
            $shortLabel = 'Needs rerouting';
            $tone = 'gray';
        } elseif ($acceptedExternally) {
            $label = 'Accepted — external agency';
            $shortLabel = 'Accepted (external)';
            $tone = 'slate';
        } elseif ($acceptedInternally) {
            $label = 'Accepted — internal';
            $shortLabel = 'Accepted (internal)';
            $tone = 'green';
        } elseif ($assigned) {
            $label = 'Assigned for review';
            $shortLabel = 'Assigned';
            $tone = 'blue';
        } else {
            $label = 'Not yet accepted';
            $shortLabel = 'Unassigned';
            $tone = 'gray';
        }

        return [
            'assigned' => $assigned,
            'accepted' => $accepted,
            'accepted_internal' => $acceptedInternally,
            'accepted_external' => $acceptedExternally,
            'under_review' => $underReview,
            'label' => $label,
            'short_label' => $shortLabel,
            'tone' => $tone,
        ];
    }

    public function getNextAction(): array
    {
        $isEmergency = $this->is_emergency || $this->status === 'emergency_flagged';
        $isClosed = in_array($this->status, self::CLOSED_STATUSES, true);
        $dueText = null;
        $dueTone = 'gray';

        if ($this->due_at && ! $isClosed) {
            if ($this->due_at->isPast()) {
                $dueText = 'Overdue by '.$this->due_at->diffForHumans(null, true);
                $dueTone = 'red';
            } else {
                $dueText = 'Due in '.$this->due_at->diffForHumans(null, true);
                $dueTone = $this->due_at->diffInHours(now()) <= 12 ? 'amber' : 'blue';
            }
        }

        if ($isEmergency) {
            return [
                'actor' => 'Captain / Tanod',
                'actor_tone' => 'red',
                'action' => 'Immediate response',
                'due_text' => $dueText ?? 'Urgent',
                'due_tone' => 'red',
            ];
        }

        if ($this->hasUnverifiedAudio()) {
            return [
                'actor' => 'Staff',
                'actor_tone' => 'amber',
                'action' => 'Verify audio',
                'due_text' => $dueText,
                'due_tone' => 'amber',
            ];
        }

        return match ($this->status) {
            'submitted' => [
                'actor' => 'Staff',
                'actor_tone' => 'blue',
                'action' => 'Triage & route',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
            'under_review' => [
                'actor' => 'Staff',
                'actor_tone' => 'blue',
                'action' => 'Confirm routing',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
            'routed' => [
                'actor' => $this->office?->name ?? 'Office',
                'actor_tone' => 'blue',
                'action' => 'Start fieldwork',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
            'in_progress' => [
                'actor' => $this->assignee?->name ?? ($this->office?->name ?? 'Field crew'),
                'actor_tone' => 'purple',
                'action' => 'Propose fix & proof',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
            'needs_info' => [
                'actor' => 'Resident',
                'actor_tone' => 'amber',
                'action' => 'Awaiting clarification',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
            'awaiting_confirmation' => [
                'actor' => 'Resident',
                'actor_tone' => 'amber',
                'action' => 'Confirm fixed / Rate',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
            'reopened' => [
                'actor' => 'Staff',
                'actor_tone' => 'red',
                'action' => 'Investigate dispute',
                'due_text' => $dueText,
                'due_tone' => 'red',
            ],
            'referred' => [
                'actor' => $this->activeReferral?->agencyDisplayName() ?? 'External Agency',
                'actor_tone' => 'slate',
                'action' => $this->activeReferral?->isUnacknowledgedDue() ? 'Unacknowledged — follow-up due' : ($this->activeReferral?->isOverdue() ? 'Overdue' : 'Agency follow-up'),
                'due_text' => $this->activeReferral?->isUnacknowledgedDue() ? 'Unacknowledged — follow-up due' : ($this->activeReferral?->expected_completion_date ? 'Due '.$this->activeReferral->expected_completion_date->format('M d') : ($this->activeReferral?->follow_up_at ? 'Follow up '.$this->activeReferral->follow_up_at->format('M d') : null)),
                'due_tone' => ($this->activeReferral?->isOverdue() || $this->activeReferral?->isUnacknowledgedDue()) ? 'red' : 'slate',
            ],
            'resolved' => [
                'actor' => 'Completed',
                'actor_tone' => 'green',
                'action' => 'Verified fixed',
                'due_text' => null,
                'due_tone' => 'green',
            ],
            'no_action' => [
                'actor' => 'Closed',
                'actor_tone' => 'slate',
                'action' => 'No action taken',
                'due_text' => null,
                'due_tone' => 'slate',
            ],
            'merged' => [
                'actor' => 'Closed',
                'actor_tone' => 'slate',
                'action' => 'Merged into duplicate',
                'due_text' => null,
                'due_tone' => 'slate',
            ],
            default => [
                'actor' => 'Staff',
                'actor_tone' => 'blue',
                'action' => 'Review report',
                'due_text' => $dueText,
                'due_tone' => $dueTone,
            ],
        };
    }

    /**
     * Single source of truth for the staff-decided working description,
     * falling back to the immutable resident-submitted description.
     */
    public function effectiveDescription(): string
    {
        $staff = trim((string) ($this->staff_description ?? ''));

        return $staff !== '' ? (string) $this->staff_description : (string) $this->description;
    }

    /**
     * Determine provenance ('ai', 'original', or 'staff_edited') for a decided description.
     */
    public function resolveDescriptionProvenance(string $text, ?string $hint = null): string
    {
        $aiSummary = $this->aiResult?->summary;
        if ($hint === 'ai' && is_string($aiSummary) && trim($aiSummary) !== '' && trim($text) === trim($aiSummary)) {
            return 'ai';
        }
        if ($hint === 'original' || trim($text) === trim((string) $this->description)) {
            return 'original';
        }
        if (is_string($aiSummary) && trim($aiSummary) !== '' && trim($text) === trim($aiSummary)) {
            return 'ai';
        }

        return 'staff_edited';
    }

    public static function generateTrackingCode(): string
    {
        do {
            $code = 'BRG-'.strtoupper(Str::random(6));
        } while (static::where('tracking_code', $code)->exists());

        return $code;
    }

    public static function generateResidentAccessToken(): string
    {
        return bin2hex(random_bytes(32));
    }
}
