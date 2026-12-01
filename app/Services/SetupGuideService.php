<?php

namespace App\Services;

use App\Models\BoundaryDataset;
use App\Models\CaseType;
use App\Models\EmergencyContact;
use App\Models\EscalationDestination;
use App\Models\PartnerAgency;
use App\Models\Purok;
use App\Models\ReportTemplate;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\SetupStep;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SetupGuideService
{
    public const REQUIRED_STEPS = [1, 2, 4];

    public const TOTAL_STEPS = 9;

    public const STEP_KEYS = [
        1 => 'team',
        2 => 'signatories',
        3 => 'agencies',
        4 => 'routing',
        5 => 'puroks',
        6 => 'emergency_contacts',
        7 => 'calendar',
        8 => 'kp',
        9 => 'review',
    ];

    /**
     * Compute all 9 setup guide steps with configured/skipped/not_started state
     * derived strictly from setup_steps.confirmed_at and skipped_at.
     *
     * @return array<int, array<string, mixed>>
     */
    public function steps(): array
    {
        $records = SetupStep::query()->get()->keyBy('step_key');

        $definitions = [
            1 => [
                'key' => 'team',
                'title' => 'Team',
                'required' => true,
                'unlocks' => 'Staff triage, report assignment, and Barangay Secretary signatory resolution.',
                'if_skipped' => 'Required step: without an active Barangay Secretary, reports lack an assigned secretary and official documents print blank signature lines.',
            ],
            2 => [
                'key' => 'signatories',
                'title' => 'Signatories',
                'required' => true,
                'unlocks' => 'Clean official referral letters, summons, blotter extracts, and KP certificates without the DRAFT watermark.',
                'if_skipped' => 'Required step: every generated referral letter and KP printable will display the "Draft - Pending Barangay Confirmation" watermark.',
            ],
            3 => [
                'key' => 'agencies',
                'title' => 'Partner Agencies',
                'required' => false,
                'unlocks' => 'External referral targets, complete agency contact details on referral letters, and agency portal invitations.',
                'if_skipped' => 'External (Partner Agency) routing remains unavailable until at least one active partner agency is added.',
            ],
            4 => [
                'key' => 'routing',
                'title' => 'Routing',
                'required' => true,
                'unlocks' => 'Automatic default assignees for internal concerns and confirmed external partner agency routing per category.',
                'if_skipped' => 'Required step: incoming concerns have no default staff handler and staff must pick an assignee manually on every report.',
            ],
            5 => [
                'key' => 'puroks',
                'title' => 'Puroks & Boundaries',
                'required' => false,
                'unlocks' => 'Accurate purok dropdowns on resident reports and optional map boundary auto-detection.',
                'if_skipped' => 'Resident report form falls back to landmark/free-text entry and GPS pin auto-detection stays disabled.',
            ],
            6 => [
                'key' => 'emergency_contacts',
                'title' => 'Emergency Contacts',
                'required' => false,
                'unlocks' => 'Verified local police, fire, health, and barangay hotlines shown to residents.',
                'if_skipped' => 'Contacts without a real number stay hidden from residents (only 911 is shown).',
            ],
            7 => [
                'key' => 'calendar',
                'title' => 'Calendar',
                'required' => false,
                'unlocks' => 'Accurate statutory working-day calculations for KP mediation deadlines and overdue alerts.',
                'if_skipped' => 'Local barangay/city holidays are excluded from statutory deadline calculations.',
            ],
            8 => [
                'key' => 'kp',
                'title' => 'Katarungang Pambarangay',
                'required' => false,
                'unlocks' => 'Official KP dispute categories, escalation venues, statutory deadline days, and clean statutory report templates.',
                'if_skipped' => 'KP templates remain marked as Draft and statutory case rules remain unconfirmed in the pending register.',
            ],
        ];

        $steps = [];
        $allConfigured = true;

        foreach ($definitions as $num => $def) {
            /** @var SetupStep|null $record */
            $record = $records->get($def['key']);
            $done = $record?->isConfirmed() ?? false;
            $skipped = $record?->isSkipped() ?? false;

            if (! $done) {
                $allConfigured = false;
            }

            $steps[$num] = array_merge($def, [
                'number' => $num,
                'done' => $done,
                'skipped' => $skipped,
                'status' => $done ? 'configured' : ($skipped ? 'skipped' : 'not_started'),
                'confirmed_at' => $record?->confirmed_at,
                'skipped_at' => $record?->skipped_at,
            ]);
        }

        $steps[9] = [
            'number' => 9,
            'key' => 'review',
            'title' => 'Review & Finish',
            'required' => false,
            'done' => $allConfigured,
            'skipped' => false,
            'status' => $allConfigured ? 'configured' : 'not_started',
            'unlocks' => 'Full operational readiness summary and dry-run verification checklist.',
            'if_skipped' => 'You can return to this checklist anytime from the dashboard, topbar badge, or floating setup guide.',
            'confirmed_at' => null,
            'skipped_at' => null,
        ];

        return $steps;
    }

    public function confirmStep(string $stepKey, ?User $actor): SetupStep
    {
        return SetupStep::updateOrCreate(
            ['step_key' => $stepKey],
            [
                'confirmed_at' => now(),
                'confirmed_by' => $actor?->id,
                'skipped_at' => null,
                'skipped_by' => null,
            ]
        );
    }

    public function skipStep(string $stepKey, ?User $actor): SetupStep
    {
        return SetupStep::updateOrCreate(
            ['step_key' => $stepKey],
            [
                'confirmed_at' => null,
                'confirmed_by' => null,
                'skipped_at' => now(),
                'skipped_by' => $actor?->id,
            ]
        );
    }

    /**
     * Three readiness levels computed from explicit step confirmations and confirmed settings.
     *
     * @return array<string, array{label: string, ready: bool, description: string, missing_steps: array<int, int>}>
     */
    public function readiness(): array
    {
        $steps = $this->steps();

        $reportsReady = $steps[1]['done'] && $steps[4]['done'];
        $barangayConfirmed = Setting::whereIn('key', ['barangay.name', 'barangay.hall_address'])
            ->where('is_confirmed', false)
            ->doesntExist();
        $documentsReady = $steps[2]['done'] && $barangayConfirmed;
        $casesReady = $steps[8]['done'] && $steps[2]['done'];

        return [
            'reports' => [
                'label' => 'Ready for reports',
                'ready' => $reportsReady,
                'description' => 'Team (Barangay Secretary) and category routing rules are confirmed.',
                'missing_steps' => array_values(array_filter([
                    $steps[1]['done'] ? null : 1,
                    $steps[4]['done'] ? null : 4,
                ])),
            ],
            'documents' => [
                'label' => 'Ready for clean documents',
                'ready' => $documentsReady,
                'description' => 'Official signatories are assigned and confirmed (no DRAFT watermark).',
                'missing_steps' => array_values(array_filter([
                    $steps[2]['done'] ? null : 2,
                ])),
            ],
            'cases' => [
                'label' => 'Ready for cases',
                'ready' => $casesReady,
                'description' => 'Katarungang Pambarangay case types, venues, deadlines, and templates are confirmed.',
                'missing_steps' => array_values(array_filter([
                    $steps[2]['done'] ? null : 2,
                    $steps[8]['done'] ? null : 8,
                ])),
            ],
        ];
    }

    public function firstIncompleteStep(): int
    {
        foreach ($this->steps() as $number => $step) {
            if ($number < 9 && ! $step['done']) {
                return $number;
            }
        }

        return 9;
    }

    public function isTeamDone(): bool
    {
        return User::query()
            ->where('position', BarangayPosition::BARANGAY_SECRETARY)
            ->where('is_active', true)
            ->exists();
    }

    public function isSignatoriesDone(): bool
    {
        $assignments = SignatoryAssignment::query()->with('user')->get();
        if ($assignments->isEmpty()) {
            return false;
        }

        $activeByPosition = User::query()
            ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
            ->where('is_active', true)
            ->whereNotNull('position')
            ->get()
            ->groupBy('position');

        foreach ($assignments as $assignment) {
            if (! $assignment->is_confirmed) {
                return false;
            }

            $hasDirectUser = $assignment->user && $assignment->user->is_active;
            $hasPositionUser = $assignment->position
                && $activeByPosition->has($assignment->position)
                && $activeByPosition->get($assignment->position)->isNotEmpty();

            if (! $hasDirectUser && ! $hasPositionUser) {
                return false;
            }
        }

        return true;
    }

    public function isRoutingDone(): bool
    {
        $rules = RoutingRule::query()->with(['defaultAssignee', 'partnerAgency'])->get();
        if ($rules->isEmpty()) {
            return false;
        }

        foreach ($rules as $rule) {
            if ($rule->within_authority) {
                if (! $rule->defaultAssignee || ! $rule->defaultAssignee->is_active) {
                    return false;
                }
            } else {
                if (! $rule->partnerAgency || ! $rule->partnerAgency->is_active) {
                    return false;
                }
            }
        }

        return true;
    }

    public function isAgenciesDone(): bool
    {
        $activeAgencies = PartnerAgency::query()->active()->get();
        if ($activeAgencies->isEmpty()) {
            return true;
        }

        foreach ($activeAgencies as $agency) {
            $hasPerson = trim((string) $agency->contact_person) !== '';
            $hasChannel = trim((string) $agency->contact_phone) !== '' || trim((string) $agency->contact_email) !== '';
            if (! $hasPerson || ! $hasChannel) {
                return false;
            }
        }

        return true;
    }

    public function isEmergencyContactsDone(): bool
    {
        $activeContacts = EmergencyContact::query()->active()->get();
        if ($activeContacts->isEmpty()) {
            return false;
        }

        return $activeContacts->every(fn (EmergencyContact $c): bool => $c->hasRealNumber());
    }

    public function isCalendarDone(): bool
    {
        return Setting::query()
            ->where('key', 'calendar.holidays')
            ->where('is_confirmed', true)
            ->exists();
    }

    public function isKpDone(): bool
    {
        $unconfirmedCaseTypes = CaseType::query()->where('is_confirmed', false)->exists();
        $unconfirmedDestinations = EscalationDestination::query()->where('is_confirmed', false)->exists();
        $unconfirmedTemplates = ReportTemplate::query()->where('is_confirmed', false)->exists();
        $unconfirmedCaseSettings = Setting::query()
            ->whereIn('key', [
                'cases.mediation_deadline_days',
                'cases.hearing_interval_days',
                'cases.settlement_repudiation_days',
                'cases.enabled',
                'records.lookback_years',
            ])
            ->where('is_confirmed', false)
            ->exists();

        return ! $unconfirmedCaseTypes && ! $unconfirmedDestinations && ! $unconfirmedTemplates && ! $unconfirmedCaseSettings;
    }

    public function boundaryStatus(): string
    {
        $activeDataset = BoundaryDataset::query()
            ->where('is_active', true)
            ->first(['id', 'source_authority', 'status']);

        if ($activeDataset) {
            $authority = strtolower(trim((string) $activeDataset->source_authority));
            if ($authority !== '' && ! str_contains($authority, 'provisional') && ! str_contains($authority, 'simulated')) {
                return 'official';
            }

            return 'provisional';
        }

        if (Purok::query()->whereNotNull('boundary_geometry')->exists()) {
            return 'provisional';
        }

        return 'none';
    }

    public function confirmSettingKeys(array $keys, ?User $actor): void
    {
        DB::transaction(function () use ($keys, $actor): void {
            Setting::query()->whereIn('key', $keys)->get()->each(function (Setting $setting) use ($actor): void {
                $setting->update([
                    'is_confirmed' => true,
                    'confirmed_by' => $actor?->id,
                    'confirmed_at' => now(),
                ]);
                Cache::forget("setting.{$setting->key}");
            });
        });
    }
}
