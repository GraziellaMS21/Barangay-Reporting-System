<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BoundaryDataset;
use App\Models\CaseType;
use App\Models\EmergencyContact;
use App\Models\EscalationDestination;
use App\Models\PartnerAgency;
use App\Models\Purok;
use App\Models\ReportTemplate;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SetupGuideService
{
    public const REQUIRED_STEPS = [1, 2, 3];

    public const TOTAL_STEPS = 9;

    /**
     * Compute all 9 setup guide steps with done state derived strictly from real database state.
     *
     * @return array<int, array<string, mixed>>
     */
    public function steps(): array
    {
        $teamDone = $this->isTeamDone();
        $signatoriesDone = $this->isSignatoriesDone();
        $routingDone = $this->isRoutingDone();
        $puroksDone = $this->isPuroksDone();
        $agenciesDone = $this->isAgenciesDone();
        $contactsDone = $this->isEmergencyContactsDone();
        $calendarDone = $this->isCalendarDone();
        $kpDone = $this->isKpDone();

        $allConfigured = $teamDone && $signatoriesDone && $routingDone
            && $puroksDone && $agenciesDone && $contactsDone && $calendarDone && $kpDone;

        return [
            1 => [
                'number' => 1,
                'key' => 'team',
                'title' => 'Team',
                'required' => true,
                'done' => $teamDone,
                'unlocks' => 'Staff triage, report assignment, and Barangay Secretary signatory resolution.',
                'if_skipped' => 'Required step: without an active Barangay Secretary, reports lack an assigned secretary and official documents print blank signature lines.',
            ],
            2 => [
                'number' => 2,
                'key' => 'signatories',
                'title' => 'Signatories',
                'required' => true,
                'done' => $signatoriesDone,
                'unlocks' => 'Clean official referral letters, summons, blotter extracts, and KP certificates without the DRAFT watermark.',
                'if_skipped' => 'Required step: every generated referral letter and KP printable will display the "Draft - Pending Barangay Confirmation" watermark.',
            ],
            3 => [
                'number' => 3,
                'key' => 'routing',
                'title' => 'Routing',
                'required' => true,
                'done' => $routingDone,
                'unlocks' => 'Automatic default assignees for internal concerns and confirmed external partner agency routing per category.',
                'if_skipped' => 'Required step: incoming concerns have no default staff handler and staff must pick an assignee manually on every report.',
            ],
            4 => [
                'number' => 4,
                'key' => 'puroks',
                'title' => 'Puroks & Boundaries',
                'required' => false,
                'done' => $puroksDone,
                'unlocks' => 'Accurate purok dropdowns on resident reports and optional map boundary auto-detection.',
                'if_skipped' => 'Seeded Purok 1–7 names remain unverified and GPS pin auto-detection stays disabled until a boundary dataset is uploaded.',
            ],
            5 => [
                'number' => 5,
                'key' => 'agencies',
                'title' => 'Partner Agencies',
                'required' => false,
                'done' => $agenciesDone,
                'unlocks' => 'Complete agency contact details on referral letters and agency portal invitations.',
                'if_skipped' => 'Referral letters will use generic agency contact placeholders and agencies cannot receive portal invitations.',
            ],
            6 => [
                'number' => 6,
                'key' => 'emergency_contacts',
                'title' => 'Emergency Contacts',
                'required' => false,
                'done' => $contactsDone,
                'unlocks' => 'Verified local police, fire, health, and barangay hotlines shown to residents.',
                'if_skipped' => 'Contacts without a real number stay hidden from residents (only 911 is shown).',
            ],
            7 => [
                'number' => 7,
                'key' => 'calendar',
                'title' => 'Calendar',
                'required' => false,
                'done' => $calendarDone,
                'unlocks' => 'Accurate statutory working-day calculations for KP mediation deadlines and overdue alerts.',
                'if_skipped' => 'Local barangay/city holidays are excluded from statutory deadline calculations.',
            ],
            8 => [
                'number' => 8,
                'key' => 'kp',
                'title' => 'Katarungang Pambarangay',
                'required' => false,
                'done' => $kpDone,
                'unlocks' => 'Official KP dispute categories, escalation venues, statutory deadline days, and clean statutory report templates.',
                'if_skipped' => 'KP templates remain marked as Draft and statutory case rules remain unconfirmed in the pending register.',
            ],
            9 => [
                'number' => 9,
                'key' => 'review',
                'title' => 'Review & Finish',
                'required' => false,
                'done' => $allConfigured,
                'unlocks' => 'Full operational readiness summary and dry-run verification checklist.',
                'if_skipped' => 'You can return to this checklist anytime from the dashboard, topbar badge, or floating setup guide.',
            ],
        ];
    }

    /**
     * Three readiness levels computed from real database state.
     *
     * @return array<string, array{label: string, ready: bool, description: string, missing_steps: array<int, int>}>
     */
    public function readiness(): array
    {
        $steps = $this->steps();

        $reportsReady = $steps[1]['done'] && $steps[3]['done'];
        $barangayConfirmed = Setting::whereIn('key', ['barangay.name', 'barangay.hall_address'])
            ->where('is_confirmed', false)
            ->doesntExist();
        $documentsReady = $steps[2]['done'] && $barangayConfirmed;
        $casesReady = $steps[8]['done'] && $steps[2]['done'];

        return [
            'reports' => [
                'label' => 'Ready for reports',
                'ready' => $reportsReady,
                'description' => 'Team (Barangay Secretary) and category routing rules are configured.',
                'missing_steps' => array_values(array_filter([
                    $steps[1]['done'] ? null : 1,
                    $steps[3]['done'] ? null : 3,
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

    public function isPuroksDone(): bool
    {
        $hasActivePuroks = Purok::query()->where('is_active', true)->exists();
        if (! $hasActivePuroks) {
            return false;
        }

        return AuditLog::query()->where('action', 'setup_guide.puroks_confirmed')->exists()
            || Purok::query()->whereNotNull('boundary_geometry')->exists();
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
        if (BoundaryDataset::query()->where('is_official', true)->where('status', 'active')->exists()) {
            return 'official';
        }

        if (BoundaryDataset::query()->where('status', 'active')->exists()
            || Purok::query()->whereNotNull('boundary_geometry')->exists()) {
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
