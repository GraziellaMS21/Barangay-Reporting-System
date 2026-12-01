<?php

namespace App\Services;

use App\Models\ComplaintIntake;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ComplaintAiReview
{
    public const FIELDS = [
        'what_happened' => 'summary',
        'who_involved' => 'persons_involved',
        'when_happened' => 'incident_datetime',
        'where_happened' => 'incident_location',
        'relief_requested' => 'desired_remedy',
    ];

    public const MIN_NARRATIVE_LENGTH = 10;

    public function __construct(private AuditLogger $audit) {}

    public static function narrative(ComplaintIntake $complaint): string
    {
        $narrative = $complaint->what_happened;
        if (blank($narrative)) {
            $narrative = $complaint->incident_narrative;
            if (filled($complaint->why_how_happened) && $complaint->why_how_happened !== $narrative) {
                $narrative .= "\n\nCircumstances:\n".$complaint->why_how_happened;
            }
        }

        return trim((string) $narrative);
    }

    public static function basis(string $narrative): string
    {
        return hash('sha256', trim(str_replace("\r\n", "\n", $narrative)));
    }

    public function originals(ComplaintIntake $complaint): array
    {
        return $complaint->original_particulars ?? [
            'what_happened' => $complaint->incident_narrative
                ?? (($complaint->field_provenance['what_happened'] ?? null) === 'ai' ? null : $complaint->what_happened),
            'who_involved' => ($complaint->field_provenance['who_involved'] ?? null) === 'ai' ? null : $complaint->who_involved,
            'when_happened' => ($complaint->field_provenance['when_happened'] ?? null) === 'ai' ? null : $complaint->when_happened?->format('Y-m-d\TH:i'),
            'where_happened' => ($complaint->field_provenance['where_happened'] ?? null) === 'ai' ? null : $complaint->where_happened,
            'relief_requested' => $complaint->rights_and_relief
                ?? (($complaint->field_provenance['relief_requested'] ?? null) === 'ai' ? null : $complaint->relief_requested),
        ];
    }

    public function state(ComplaintIntake $complaint, ?string $narrative = null): array
    {
        $metadata = $complaint->ai_analysis_metadata ?? [];
        $narrative ??= self::narrative($complaint);
        $stored = $complaint->ai_suggestions ?? [];
        $status = match (true) {
            $complaint->ai_status === 'processing' && ($metadata['expires_at'] ?? 0) > time() => 'analyzing',
            in_array($complaint->ai_status, ['processing', 'failed'], true) => 'failed',
            $complaint->ai_status === 'done' && (filled($metadata['result_id'] ?? null) || filled($stored)) => 'ready',
            default => 'idle',
        };
        $stale = $status === 'ready' && ($metadata['basis'] ?? null) !== self::basis($narrative);
        $suggestions = [];
        foreach (self::FIELDS as $field => $key) {
            $value = $stored[$key] ?? $stored[$field] ?? null;
            if (is_string($value) && filled($value) && ! preg_match('/^not (specified|stated|provided)\b/i', $value)) {
                $suggestions[$field] = $value;
            }
        }

        return [
            'status' => $status,
            'stale' => $stale,
            'confidence' => is_numeric($complaint->ai_confidence) ? (float) $complaint->ai_confidence : null,
            'suggestions' => $status === 'ready' ? $suggestions : [],
            'result_id' => $metadata['result_id'] ?? null,
            'message' => $status === 'failed' ? ($metadata['failure_reason'] ?? 'AI suggestions are unavailable. You can continue manually.') : null,
        ];
    }

    public function validatedActions(?string $json): array
    {
        if ($json === null) {
            return [];
        }

        $fields = implode(',', array_keys(self::FIELDS));

        return Validator::make(['ai_actions' => json_decode($json, true)], [
            'ai_actions' => ['present', 'array', 'list', 'max:50'],
            'ai_actions.*' => ['required', 'array:action,before,after,result_id'],
            'ai_actions.*.action' => ['required', Rule::in(['use_original', 'use_ai', 'accept_ai', 'accept_all'])],
            'ai_actions.*.before' => ['required', 'array:'.$fields],
            'ai_actions.*.after' => ['required', 'array:'.$fields],
            'ai_actions.*.before.*' => ['nullable', 'string', 'max:5000'],
            'ai_actions.*.after.*' => ['nullable', 'string', 'max:5000'],
            'ai_actions.*.result_id' => ['nullable', 'uuid'],
        ])->validate()['ai_actions'];
    }

    public function recordDecisions(ComplaintIntake $complaint, User $actor, array $old, array $final, array $originals, array $actions): array
    {
        $state = $this->state($complaint);
        $selected = [];
        foreach ($actions as $event) {
            $before = $event['before'];
            $after = $event['after'];
            $action = $event['action'];
            if (array_diff_key($before, $after) || array_diff_key($after, $before) || ($action !== 'accept_all' && count($after) !== 1)) {
                continue;
            }

            $this->audit->log($actor, 'complaint_intake.ai_'.$action, $complaint, ['draft' => $before], [
                'draft' => $after,
                'result_id' => $event['result_id'] ?? null,
            ]);
            foreach ($after as $field => $value) {
                if ($action === 'use_original' && $this->value($value, $field) === $this->value($originals[$field] ?? null, $field)) {
                    $selected[$field] = 'original';
                } elseif ($action !== 'use_original' && filled($state['result_id'])
                    && ($event['result_id'] ?? null) === $state['result_id']
                    && array_key_exists($field, $state['suggestions'])
                    && $this->value($value, $field) === $this->value($state['suggestions'][$field], $field)) {
                    $selected[$field] = 'ai_suggestion';
                } else {
                    unset($selected[$field]);
                }
            }
        }

        $decisions = $complaint->ai_review_decisions ?? [];
        foreach (Arr::only($final, array_keys(self::FIELDS)) as $field => $value) {
            $latest = collect($actions)->last(fn (array $action): bool => array_key_exists($field, $action['after']));
            if ($latest === null && isset($decisions[$field]) && $this->value($old[$field] ?? null, $field) === $this->value($value, $field)) {
                continue;
            }

            $source = isset($selected[$field]) && $this->value($latest['after'][$field], $field) === $this->value($value, $field)
                ? $selected[$field]
                : ($latest === null && $this->value($originals[$field] ?? null, $field) === $this->value($value, $field) ? 'original' : 'edited');
            $decisions[$field] = [
                'source' => $source,
                'user_id' => $actor->id,
                'recorded_at' => now()->toIso8601String(),
                'result_id' => $latest['result_id'] ?? $state['result_id'],
            ];
        }

        return $decisions;
    }

    private function value(?string $value, string $field): string
    {
        $value = trim(str_replace("\r\n", "\n", (string) $value));
        if ($field === 'when_happened' && preg_match('/^\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}$/D', $value)) {
            $value = str_replace('T', ' ', $value).':00';
        }

        return $value;
    }
}
