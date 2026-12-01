<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\People\UpdateSignatoriesRequest;
use App\Models\DocumentType;
use App\Models\DocumentTypeSignatory;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\SignatoryResolver;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class SignatoryController extends Controller
{
    /**
     * Canonical document matrix per PLACEHOLDERS.md B2 and config/documents.php.
     *
     * @return array<string, array{label: string, roles: array<string, string>}>
     */
    public static function documentMatrixDefinitions(): array
    {
        $configured = config('documents.types', []);
        $defaults = [
            'referral_letter' => 'External Referral Letter',
            'summons' => 'Summons',
            'case_endorsement' => 'Case Endorsement Letter',
            'certificate_to_file_action' => 'Certification to File Action (CFA)',
            'settlement_agreement' => 'Amicable Settlement Agreement',
            'monthly_report' => 'Monthly Compliance Report (DILG)',
            'annual_report' => 'Annual Accomplishment Report (DILG)',
        ];

        $matrix = [];
        foreach ($defaults as $docKey => $label) {
            $matrix[$docKey] = [
                'label' => $configured[$docKey]['label'] ?? $label,
                'roles' => [
                    'prepared_by' => 'Prepared by',
                    'noted_by' => 'Noted by',
                    'approved_by' => 'Approved by',
                ],
            ];
        }

        foreach ($configured as $docKey => $meta) {
            if (! isset($matrix[$docKey])) {
                $matrix[$docKey] = [
                    'label' => $meta['label'] ?? ucwords(str_replace('_', ' ', $docKey)),
                    'roles' => [
                        'prepared_by' => 'Prepared by',
                        'noted_by' => 'Noted by',
                        'approved_by' => 'Approved by',
                    ],
                ];
            }
        }

        if (Schema::hasTable('document_types')) {
            DocumentType::query()->active()->with('signatories')->get()->each(function (DocumentType $doc) use (&$matrix): void {
                $roles = [];
                foreach ($doc->signatories as $sig) {
                    $roles[$sig->role] = DocumentTypeSignatory::ROLES[$sig->role] ?? ucwords(str_replace('_', ' ', $sig->role));
                }
                if ($roles === []) {
                    $roles = ['prepared_by' => 'Prepared by', 'approved_by' => 'Approved by'];
                }
                $matrix[$doc->key] = [
                    'label' => $doc->name,
                    'roles' => $roles,
                ];
            });
        }

        return $matrix;
    }

    public function __construct(
        protected SignatoryResolver $signatoryResolver,
        protected AuditLogger $audit,
    ) {}

    public function edit(): View
    {
        $definitions = self::documentMatrixDefinitions();
        $positions = BarangayPosition::options();
        $signatoryUsers = User::query()
            ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
            ->where('is_active', true)
            ->orderByDesc('is_signatory')
            ->orderBy('name')
            ->get(['id', 'name', 'position', 'is_signatory']);
        $allAssignments = SignatoryAssignment::query()->with('user')->get();

        $matrixRows = [];
        $resolvedPreviews = [];
        foreach ($definitions as $docType => $meta) {
            $docAssignments = $allAssignments->where('document_type', $docType);
            $byRole = [];

            foreach ($meta['roles'] as $roleKey => $roleHuman) {
                $match = $docAssignments->first(function (SignatoryAssignment $a) use ($roleKey, $roleHuman): bool {
                    $norm = strtolower(str_replace(' ', '_', $a->role_label));

                    return $norm === $roleKey || strcasecmp($a->role_label, $roleHuman) === 0;
                });

                if ($roleKey === 'approved_by' && ! $match) {
                    $match = $docAssignments->first(fn (SignatoryAssignment $a) => in_array(strtolower($a->role_label), ['presided by', 'presided_by'], true));
                }

                if ($roleKey === 'noted_by' && ! $match) {
                    $match = $docAssignments->first(fn (SignatoryAssignment $a) => in_array(strtolower($a->role_label), ['attested by', 'attested_by'], true));
                }

                $byRole[$roleKey] = $match;
            }

            $matrixRows[$docType] = [
                'label' => $meta['label'],
                'assignments' => $byRole,
                'is_confirmed' => $docAssignments->isNotEmpty() && $docAssignments->every(fn (SignatoryAssignment $a) => $a->is_confirmed),
            ];

            $resolvedPreviews[$docType] = $this->signatoryResolver->forDocument($docType);
        }

        $unconfirmedCount = $allAssignments->where('is_confirmed', false)->count();

        return view('admin.signatories.edit', compact(
            'matrixRows',
            'positions',
            'signatoryUsers',
            'resolvedPreviews',
            'unconfirmedCount'
        ));
    }

    public function update(UpdateSignatoriesRequest $request): RedirectResponse
    {
        $submitted = $request->validated('assignments', []);
        $confirmAll = $request->boolean('confirm_all');
        $actor = $request->user();

        $roleSortOrder = [
            'prepared_by' => 1,
            'noted_by' => 2,
            'approved_by' => 3,
        ];

        $roleLabels = [
            'prepared_by' => 'Prepared by',
            'noted_by' => 'Noted by',
            'approved_by' => 'Approved by',
        ];

        DB::transaction(function () use ($submitted, $confirmAll, $actor, $roleSortOrder, $roleLabels): void {
            foreach ($submitted as $docType => $roles) {
                if (! is_array($roles)) {
                    continue;
                }

                foreach ($roles as $roleKey => $selection) {
                    $humanLabel = $roleLabels[$roleKey] ?? ucwords(str_replace('_', ' ', (string) $roleKey));

                    $existing = SignatoryAssignment::query()
                        ->where('document_type', $docType)
                        ->whereIn('role_label', array_filter([
                            $roleKey,
                            $humanLabel,
                            $roleKey === 'approved_by' ? 'Presided by' : null,
                            $roleKey === 'noted_by' ? 'Attested by' : null,
                        ]))
                        ->first();

                    if (empty($selection)) {
                        if ($existing) {
                            $old = $existing->toArray();
                            $existing->delete();
                            $this->audit->log($actor, 'signatory.removed', $existing, $old, []);
                        }

                        continue;
                    }

                    [$userId, $positionCode] = $this->parseSelection((string) $selection);

                    if ($existing) {
                        $old = $existing->toArray();
                        $existing->update([
                            'role_label' => $humanLabel,
                            'user_id' => $userId,
                            'position' => $positionCode,
                            'sort_order' => $roleSortOrder[$roleKey] ?? 1,
                            'is_confirmed' => $confirmAll ? true : $existing->is_confirmed,
                        ]);
                        $this->audit->log($actor, 'signatory.updated', $existing, $old, $existing->fresh()->toArray());
                    } else {
                        $created = SignatoryAssignment::create([
                            'document_type' => $docType,
                            'role_label' => $humanLabel,
                            'user_id' => $userId,
                            'position' => $positionCode,
                            'sort_order' => $roleSortOrder[$roleKey] ?? 1,
                            'is_confirmed' => $confirmAll,
                        ]);
                        $this->audit->log($actor, 'signatory.created', $created, [], $created->toArray());
                    }
                }
            }
        });

        return redirect()->route('admin.signatories.edit')->with('success', 'Signatories matrix updated.');
    }

    /**
     * Parse a selection string into [user_id, position].
     *
     * @return array{0: int|null, 1: string|null}
     */
    private function parseSelection(string $selection): array
    {
        if (str_starts_with($selection, 'user:')) {
            $uid = (int) substr($selection, 5);
            $user = User::query()->find($uid);

            return [$uid, $user?->position];
        }

        if (str_starts_with($selection, 'pos:')) {
            return [null, substr($selection, 4)];
        }

        if (ctype_digit($selection)) {
            $uid = (int) $selection;
            $user = User::query()->find($uid);

            return [$uid, $user?->position];
        }

        return [null, $selection];
    }
}
