<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CaseType;
use App\Models\Category;
use App\Models\DocumentType;
use App\Models\DocumentTypeSignatory;
use App\Models\EmergencyContact;
use App\Models\EscalationDestination;
use App\Models\PartnerAgency;
use App\Models\Permission;
use App\Models\Position;
use App\Models\Purok;
use App\Models\ReportTemplate;
use App\Models\RoutingRule;
use App\Models\Setting;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SetupGuideService;
use App\Services\SignatoryResolver;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use App\Support\WorkingDays;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SetupGuideController extends Controller
{
    public function __construct(
        protected SetupGuideService $guide,
        protected SignatoryResolver $signatoryResolver,
        protected AuditLogger $audit,
    ) {}

    public function index(): RedirectResponse
    {
        return redirect()->route('admin.setup-guide.step', [
            'step' => $this->guide->firstIncompleteStep(),
        ]);
    }

    public function step(int $step): View|RedirectResponse
    {
        if ($step < 1 || $step > SetupGuideService::TOTAL_STEPS) {
            return redirect()->route('admin.setup-guide.index');
        }

        $steps = $this->guide->steps();
        $currentStep = $steps[$step];
        $readiness = $this->guide->readiness();

        $data = [
            'stepNumber' => $step,
            'currentStep' => $currentStep,
            'steps' => $steps,
            'readiness' => $readiness,
        ];

        if ($step === 1) {
            $data['staffUsers'] = User::query()
                ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'role', 'position', 'is_active', 'is_signatory']);
            $data['positions'] = BarangayPosition::options();
            $data['presets'] = config('permission_presets.presets', []);
            $data['permissionGroups'] = Permission::query()->orderBy('group')->orderBy('label')->get()->groupBy('group');
            $positionController = app(PositionController::class);
            $allPositions = Position::query()->ordered()->get();
            $data['positionRows'] = $allPositions->map(fn ($p) => $positionController->formatRow($p))->values()->all();
            $data['inactivePositionKeys'] = $allPositions->where('is_active', false)->pluck('key')->all();
        } elseif ($step === 2) {
            $activeOfficials = User::query()
                ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'role', 'position', 'is_signatory']);

            $data['activeOfficials'] = $activeOfficials;
            $data['currentPunongBarangayId'] = $activeOfficials
                ->firstWhere('position', BarangayPosition::PUNONG_BARANGAY)?->id;
            $data['currentSecretaryId'] = $activeOfficials
                ->firstWhere('position', BarangayPosition::BARANGAY_SECRETARY)?->id;

            $docTypes = DocumentType::query()->active()->orderBy('id')->pluck('key');
            if ($docTypes->isEmpty()) {
                $docTypes = SignatoryAssignment::query()
                    ->select('document_type')
                    ->distinct()
                    ->orderBy('document_type')
                    ->pluck('document_type');
            }

            $preview = [];
            foreach ($docTypes as $docType) {
                $preview[$docType] = $this->signatoryResolver->forDocument($docType);
            }
            $data['signatoryPreview'] = $preview;
            $docController = app(DocumentTypeController::class);
            $data['documentTypeRows'] = DocumentType::query()
                ->with('signatories')
                ->orderBy('id')
                ->get()
                ->map(fn ($d) => $docController->formatRow($d))
                ->values()
                ->all();
            $data['signatoryRoles'] = DocumentTypeSignatory::ROLES;
        } elseif ($step === 3) {
            $agencyController = app(SetupGuideAgencyController::class);
            $data['agencyRows'] = PartnerAgency::query()
                ->orderBy('name')
                ->get()
                ->map(fn ($a) => $agencyController->formatRow($a))
                ->values()
                ->all();
        } elseif ($step === 4) {
            $routingRules = RoutingRule::query()
                ->with(['category', 'partnerAgency', 'defaultAssignee'])
                ->orderBy('category_id')
                ->get();
            $partnerAgencies = PartnerAgency::query()
                ->active()
                ->orderBy('name')
                ->get(['id', 'name']);

            $data['routingRules'] = $routingRules;
            $data['staffUsers'] = User::query()
                ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'position']);
            $data['partnerAgencies'] = $partnerAgencies;
            $data['hasActiveAgency'] = $partnerAgencies->isNotEmpty();
            $data['externalInactiveWarnings'] = $routingRules->filter(
                fn (RoutingRule $r): bool => ! $r->within_authority && (! $r->partnerAgency || ! $r->partnerAgency->is_active)
            );

            $catController = app(SetupGuideCategoryController::class);
            $data['categoryRows'] = Category::query()
                ->where('is_confidential', false)
                ->orderBy('name')
                ->get()
                ->map(fn ($c) => $catController->formatRow($c))
                ->values()
                ->all();
        } elseif ($step === 5) {
            $data['puroks'] = Purok::query()
                ->visibleInCurrentEnvironment()
                ->orderBy('id')
                ->get();
            $data['boundaryStatus'] = $this->guide->boundaryStatus();
        } elseif ($step === 6) {
            $data['contacts'] = EmergencyContact::query()
                ->ordered()
                ->get();
        } elseif ($step === 7) {
            $data['holidays'] = (array) setting('calendar.holidays', []);
            $data['workingDays'] = WorkingDays::configuredWorkingDays();
            $data['calendarConfirmed'] = $this->guide->isCalendarDone();
        } elseif ($step === 8) {
            $data['caseTypes'] = CaseType::query()->orderBy('sort_order')->orderBy('name')->get();
            $data['destinations'] = EscalationDestination::query()->orderBy('sort_order')->orderBy('name')->get();
            $data['templates'] = ReportTemplate::query()->orderBy('id')->get();
            $data['caseSettings'] = Setting::query()
                ->whereIn('key', [
                    'cases.mediation_deadline_days',
                    'cases.hearing_interval_days',
                    'cases.settlement_repudiation_days',
                    'cases.enabled',
                    'records.lookback_years',
                ])
                ->orderBy('key')
                ->get();
        } elseif ($step === 9) {
            $data['pendingSettingsCount'] = Setting::pendingForRegister()->count();
            $data['pendingSignatoriesCount'] = SignatoryAssignment::where('is_confirmed', false)->count();
            $data['pendingKpCount'] = CaseType::where('is_confirmed', false)->count()
                + EscalationDestination::where('is_confirmed', false)->count()
                + ReportTemplate::where('is_confirmed', false)->count();
        }

        return view('admin.setup-guide.step', $data);
    }

    public function store(Request $request, int $step): RedirectResponse
    {
        if ($step < 1 || $step >= SetupGuideService::TOTAL_STEPS) {
            return redirect()->route('admin.setup-guide.index');
        }

        $actor = $request->user();
        $stepKey = SetupGuideService::STEP_KEYS[$step];

        if ($step === 1) {
            if ($request->filled('name') || $request->filled('email')) {
                $presets = array_keys(config('permission_presets.presets', []));
                $validated = $request->validate([
                    'name' => ['required', 'string', 'max:255'],
                    'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                    'password' => ['required', 'string', 'min:8'],
                    'position' => ['nullable', 'string', BarangayPosition::validationRule()],
                    'preset' => ['nullable', 'string', Rule::in($presets)],
                    'permissions' => ['nullable', 'array'],
                    'permissions.*' => ['string', 'exists:permissions,slug'],
                ]);

                $position = $validated['position'] ?? null;
                $staff = User::create([
                    'name' => $validated['name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($validated['password']),
                    'role' => UserRole::STAFF,
                    'position' => $position,
                    'is_active' => true,
                    'is_signatory' => in_array($position, [
                        BarangayPosition::PUNONG_BARANGAY,
                        BarangayPosition::BARANGAY_SECRETARY,
                    ], true),
                    'must_change_password' => true,
                ]);

                if (! empty($validated['permissions'])) {
                    $staff->permissions()->sync(Permission::whereIn('slug', $validated['permissions'])->pluck('id'));
                } elseif (! empty($validated['preset'])) {
                    $presetSlugs = config("permission_presets.presets.{$validated['preset']}.permissions", []);
                    if (! empty($presetSlugs)) {
                        $staff->permissions()->sync(Permission::whereIn('slug', $presetSlugs)->pluck('id'));
                    }
                }

                $this->audit->log($actor, 'setup_guide.staff_created', $staff, [], [
                    'email' => $staff->email,
                    'position' => $staff->position,
                ]);

                if ($request->has('add_another')) {
                    return redirect()->route('admin.setup-guide.step', ['step' => 1])
                        ->with('success', "Staff account {$staff->name} created.");
                }
            }

            if (! $this->guide->isTeamDone()) {
                return back()->withErrors([
                    'team' => 'At least one active user must hold the Barangay Secretary position before continuing.',
                ]);
            }

            $this->guide->confirmStep($stepKey, $actor);

            return redirect()->route('admin.setup-guide.step', ['step' => 2])
                ->with('success', 'Team configuration confirmed.');
        }

        if ($step === 2) {
            $validated = $request->validate([
                'punong_barangay_user_id' => [
                    'required',
                    Rule::exists('users', 'id')->where('is_active', true),
                ],
                'barangay_secretary_user_id' => [
                    'required',
                    'different:punong_barangay_user_id',
                    Rule::exists('users', 'id')->where('is_active', true),
                ],
            ]);

            DB::transaction(function () use ($validated, $actor, $stepKey): void {
                $pb = User::findOrFail($validated['punong_barangay_user_id']);
                $sec = User::findOrFail($validated['barangay_secretary_user_id']);

                User::query()
                    ->where('position', BarangayPosition::PUNONG_BARANGAY)
                    ->where('id', '!=', $pb->id)
                    ->update(['position' => null]);

                User::query()
                    ->where('position', BarangayPosition::BARANGAY_SECRETARY)
                    ->where('id', '!=', $sec->id)
                    ->update(['position' => null]);

                $pb->update([
                    'position' => BarangayPosition::PUNONG_BARANGAY,
                    'is_signatory' => true,
                ]);
                $sec->update([
                    'position' => BarangayPosition::BARANGAY_SECRETARY,
                    'is_signatory' => true,
                ]);

                SignatoryAssignment::query()->get()->each(function (SignatoryAssignment $assignment) use ($actor): void {
                    $assignment->update([
                        'is_confirmed' => true,
                        'confirmed_by' => $actor?->id,
                        'confirmed_at' => now(),
                    ]);
                });

                DocumentTypeSignatory::query()->get()->each(function (DocumentTypeSignatory $sig) use ($actor): void {
                    $sig->update([
                        'is_confirmed' => true,
                        'confirmed_by' => $actor?->id,
                        'confirmed_at' => now(),
                    ]);
                });

                $this->guide->confirmStep($stepKey, $actor);
                $this->audit->log($actor, 'setup_guide.signatories_confirmed', 'SetupGuide', [], [
                    'punong_barangay_user_id' => $pb->id,
                    'barangay_secretary_user_id' => $sec->id,
                ]);
            });

            return redirect()->route('admin.setup-guide.step', ['step' => 3])
                ->with('success', 'Signatories assigned and confirmed across official documents.');
        }

        if ($step === 3) {
            $validated = $request->validate([
                'agencies' => ['nullable', 'array'],
                'agencies.*.contact_person' => ['nullable', 'string', 'max:255'],
                'agencies.*.contact_phone' => ['nullable', 'string', 'max:100'],
                'agencies.*.contact_email' => ['nullable', 'email', 'max:255'],
            ]);

            DB::transaction(function () use ($validated, $actor, $stepKey): void {
                foreach ($validated['agencies'] ?? [] as $agencyId => $row) {
                    $agency = PartnerAgency::find((int) $agencyId);
                    if (! $agency) {
                        continue;
                    }
                    $person = trim((string) ($row['contact_person'] ?? ''));
                    $phone = trim((string) ($row['contact_phone'] ?? ''));
                    $email = trim((string) ($row['contact_email'] ?? ''));

                    $agency->update([
                        'contact_person' => $person !== '' ? $person : null,
                        'contact_phone' => $phone !== '' ? $phone : null,
                        'contact_email' => $email !== '' ? $email : null,
                    ]);
                }

                $this->guide->confirmStep($stepKey, $actor);
                $this->audit->log($actor, 'setup_guide.agencies_updated', 'SetupGuide', [], [
                    'agency_count' => count($validated['agencies'] ?? []),
                ]);
            });

            return redirect()->route('admin.setup-guide.step', ['step' => 4])
                ->with('success', 'Partner agencies confirmed.');
        }

        if ($step === 4) {
            $rules = RoutingRule::query()->get()->keyBy('id');

            $validated = $request->validate([
                'rules' => ['required', 'array'],
                'rules.*.within_authority' => ['required', 'boolean'],
                'rules.*.default_assignee_id' => ['nullable'],
                'rules.*.partner_agency_id' => ['nullable', 'integer', Rule::exists('partner_agencies', 'id')->where('is_active', true)],
            ]);

            foreach ($validated['rules'] as $ruleId => $row) {
                $withinAuthority = filter_var($row['within_authority'], FILTER_VALIDATE_BOOLEAN);
                if ($withinAuthority) {
                    $assigneeRaw = (string) ($row['default_assignee_id'] ?? '');
                    if ($assigneeRaw === '') {
                        return back()->withErrors([
                            "rules.{$ruleId}.default_assignee_id" => 'Every internal category must have a default staff assignee or Manual pick on triage.',
                        ])->withInput();
                    }
                    if ($assigneeRaw !== 'manual_pick' && ! User::where('id', (int) $assigneeRaw)->where('is_active', true)->exists()) {
                        return back()->withErrors([
                            "rules.{$ruleId}.default_assignee_id" => 'Selected staff assignee must be an active user.',
                        ])->withInput();
                    }
                } elseif (empty($row['partner_agency_id'])) {
                    return back()->withErrors([
                        "rules.{$ruleId}.partner_agency_id" => 'Every external category must have an active partner agency.',
                    ])->withInput();
                }
            }

            DB::transaction(function () use ($validated, $rules, $actor, $stepKey): void {
                foreach ($validated['rules'] as $ruleId => $row) {
                    $rule = $rules->get((int) $ruleId);
                    if (! $rule) {
                        continue;
                    }
                    $withinAuthority = filter_var($row['within_authority'], FILTER_VALIDATE_BOOLEAN);
                    $assigneeRaw = (string) ($row['default_assignee_id'] ?? '');
                    $assigneeId = ($withinAuthority && $assigneeRaw !== '' && $assigneeRaw !== 'manual_pick')
                        ? (int) $assigneeRaw
                        : null;

                    $rule->update([
                        'within_authority' => $withinAuthority,
                        'default_assignee_id' => $assigneeId,
                        'partner_agency_id' => $withinAuthority ? null : (int) $row['partner_agency_id'],
                    ]);
                }

                $this->guide->confirmStep($stepKey, $actor);
                $this->audit->log($actor, 'setup_guide.routing_confirmed', 'SetupGuide', [], [
                    'rule_count' => count($validated['rules']),
                ]);
            });

            return redirect()->route('admin.setup-guide.step', ['step' => 5])
                ->with('success', 'Category routing rules confirmed.');
        }

        if ($step === 5) {
            $validated = $request->validate([
                'puroks' => ['nullable', 'array'],
                'puroks.*.name' => ['required', 'string', 'max:255'],
                'puroks.*.is_active' => ['nullable', 'boolean'],
            ]);

            DB::transaction(function () use ($validated, $actor, $stepKey): void {
                foreach ($validated['puroks'] ?? [] as $purokId => $row) {
                    $purok = Purok::find((int) $purokId);
                    if (! $purok) {
                        continue;
                    }
                    $purok->update([
                        'name' => trim($row['name']),
                        'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    ]);
                }

                $this->guide->confirmStep($stepKey, $actor);
                $this->audit->log($actor, 'setup_guide.puroks_confirmed', 'SetupGuide', [], [
                    'purok_count' => count($validated['puroks'] ?? []),
                ]);
            });

            return redirect()->route('admin.setup-guide.step', ['step' => 6])
                ->with('success', 'Puroks confirmed.');
        }

        if ($step === 6) {
            $validated = $request->validate([
                'contacts' => ['required', 'array'],
                'contacts.*.number' => ['nullable', 'string', 'max:50'],
                'contacts.*.is_active' => ['nullable', 'boolean'],
            ]);

            DB::transaction(function () use ($validated, $actor, $stepKey): void {
                foreach ($validated['contacts'] as $contactId => $row) {
                    $contact = EmergencyContact::find((int) $contactId);
                    if (! $contact) {
                        continue;
                    }
                    $num = trim((string) ($row['number'] ?? ''));
                    $contact->update([
                        'number' => $num !== '' ? $num : 'N/A',
                        'is_active' => filter_var($row['is_active'] ?? false, FILTER_VALIDATE_BOOLEAN),
                    ]);
                }

                $this->guide->confirmStep($stepKey, $actor);
                $this->audit->log($actor, 'setup_guide.emergency_contacts_updated', 'SetupGuide', [], [
                    'contact_count' => count($validated['contacts']),
                ]);
            });

            return redirect()->route('admin.setup-guide.step', ['step' => 7])
                ->with('success', 'Emergency contacts updated.');
        }

        if ($step === 7) {
            $this->guide->confirmSettingKeys(['calendar.holidays'], $actor);
            $this->guide->confirmStep($stepKey, $actor);
            $this->audit->log($actor, 'setup_guide.calendar_confirmed', 'SetupGuide', [], []);

            return redirect()->route('admin.setup-guide.step', ['step' => 8])
                ->with('success', 'Calendar holidays and working days confirmed.');
        }

        if ($step === 8) {
            $request->validate([
                'confirm_kp_items' => ['required', 'accepted'],
            ], [
                'confirm_kp_items.accepted' => 'Please check the box to confirm these Katarungang Pambarangay values with the barangay.',
            ]);

            DB::transaction(function () use ($actor, $stepKey): void {
                CaseType::query()->where('is_confirmed', false)->get()->each(fn (CaseType $m) => $m->update([
                    'is_confirmed' => true,
                    'confirmed_by' => $actor?->id,
                    'confirmed_at' => now(),
                ]));
                EscalationDestination::query()->where('is_confirmed', false)->get()->each(fn (EscalationDestination $m) => $m->update([
                    'is_confirmed' => true,
                    'confirmed_by' => $actor?->id,
                    'confirmed_at' => now(),
                ]));
                ReportTemplate::query()->where('is_confirmed', false)->get()->each(fn (ReportTemplate $m) => $m->update([
                    'is_confirmed' => true,
                    'confirmed_by' => $actor?->id,
                    'confirmed_at' => now(),
                ]));
                $this->guide->confirmSettingKeys([
                    'cases.mediation_deadline_days',
                    'cases.hearing_interval_days',
                    'cases.settlement_repudiation_days',
                    'cases.enabled',
                    'records.lookback_years',
                ], $actor);

                $this->guide->confirmStep($stepKey, $actor);
                $this->audit->log($actor, 'setup_guide.kp_confirmed', 'SetupGuide', [], []);
            });

            return redirect()->route('admin.setup-guide.step', ['step' => 9])
                ->with('success', 'Katarungang Pambarangay settings confirmed.');
        }

        return redirect()->route('admin.setup-guide.step', ['step' => 9]);
    }

    public function skip(Request $request, int $step): RedirectResponse
    {
        if (in_array($step, SetupGuideService::REQUIRED_STEPS, true)) {
            return back()->withErrors([
                'skip' => "Step {$step} is required and cannot be skipped.",
            ]);
        }

        if ($step < 1 || $step >= SetupGuideService::TOTAL_STEPS) {
            return redirect()->route('admin.setup-guide.index');
        }

        $stepKey = SetupGuideService::STEP_KEYS[$step];
        $this->guide->skipStep($stepKey, $request->user());

        return redirect()->route('admin.setup-guide.step', ['step' => $step + 1])
            ->with('info', 'Step skipped. It remains on your Setup Guide checklist.');
    }
}
