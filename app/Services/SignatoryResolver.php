<?php

namespace App\Services;

use App\Models\BarangayCase;
use App\Models\DocumentType;
use App\Models\DocumentTypeSignatory;
use App\Models\SignatoryAssignment;
use App\Models\User;
use App\Support\BarangayPosition;
use App\Support\UserRole;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class SignatoryResolver
{
    public const ROLE_LABELS = [
        'prepared_by' => 'Prepared by',
        'noted_by' => 'Noted by',
        'approved_by' => 'Approved by',
        'presided_by' => 'Presided by',
        'attested_by' => 'Attested by',
    ];

    /**
     * Resolve document signatories for printables and official reports.
     * Return shape: [['label' => 'Prepared by', 'name' => '...', 'position' => '...', 'signature_path' => null], ...]
     * Every consumer must render a blank signature line when the array is empty.
     *
     * @return array<int, array{label: string, name: string, position: string, signature_path: ?string, signature_data_uri?: ?string, is_confirmed?: bool}>
     */
    public function forDocument(string $documentType, ?CarbonInterface $asOf = null, ?BarangayCase $case = null): array
    {
        $normalizedType = match ($documentType) {
            'cfa' => 'certificate_to_file_action',
            'settlement' => 'settlement_agreement',
            'hearing_notice' => 'conciliation_notice',
            default => $documentType,
        };

        $date = ($asOf ?? now())->toDateString();

        $legacyAssignments = SignatoryAssignment::query()
            ->with('user')
            ->where('document_type', $normalizedType)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($legacyAssignments->isEmpty() && $normalizedType !== $documentType) {
            $legacyAssignments = SignatoryAssignment::query()
                ->with('user')
                ->where('document_type', $documentType)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
        }

        if (Schema::hasTable('document_types')) {
            $docType = DocumentType::query()
                ->with('signatories.user')
                ->where('key', $normalizedType)
                ->first();

            if ($docType && $docType->signatories->isNotEmpty()) {
                $resolved = [];
                foreach ($docType->signatories as $sig) {
                    $label = self::ROLE_LABELS[strtolower($sig->role)] ?? DocumentTypeSignatory::ROLES[$sig->role] ?? $sig->role;
                    $legacyMatch = $legacyAssignments->first(fn ($a) => strtolower($a->role_label) === strtolower($label) || strtolower($a->role_label) === strtolower($sig->role));

                    $effectivePosition = $legacyMatch?->position ?? $sig->assigned_position;
                    $effectiveUserId = $legacyMatch?->user_id ?? $sig->user_id;
                    $effectiveUser = $legacyMatch?->user ?? $sig->user;
                    $effectiveConfirmed = (bool) ($sig->is_confirmed || ($legacyMatch?->is_confirmed ?? false));

                    $proxy = new SignatoryAssignment([
                        'role_label' => $label,
                        'position' => $effectivePosition,
                        'user_id' => $effectiveUserId,
                    ]);
                    if ($effectiveUser) {
                        $proxy->setRelation('user', $effectiveUser);
                    }

                    $signer = $this->resolveUserForAssignment($normalizedType, $proxy, $date, $case);
                    $signatureDataUri = ($signer && ! empty($signer->signature_path))
                        ? $this->encodeSignatureBase64($signer->signature_path)
                        : null;
                    $positionTitle = BarangayPosition::label($signer?->position ?? $effectivePosition) ?? 'Barangay Official';

                    $resolved[] = [
                        'label' => $label,
                        'name' => $signer?->name ?? '____________________',
                        'position' => $positionTitle,
                        'signature_path' => $signer?->signature_path,
                        'signature_data_uri' => $signatureDataUri,
                        'is_confirmed' => $effectiveConfirmed,
                    ];
                }

                return $resolved;
            }
        }

        $assignments = $legacyAssignments;

        if ($assignments->isEmpty()) {
            return [];
        }

        $resolved = [];

        foreach ($assignments as $assignment) {
            if (! $assignment->user_id && empty($assignment->position)) {
                continue;
            }

            $label = self::ROLE_LABELS[strtolower($assignment->role_label)] ?? $assignment->role_label;
            $signer = $this->resolveUserForAssignment($normalizedType, $assignment, $date, $case);

            $signatureDataUri = null;
            if ($signer && ! empty($signer->signature_path)) {
                $signatureDataUri = $this->encodeSignatureBase64($signer->signature_path);
            }

            $positionTitle = BarangayPosition::label($signer?->position ?? $assignment->position) ?? 'Barangay Official';

            $resolved[] = [
                'label' => $label,
                'name' => $signer?->name ?? '____________________',
                'position' => $positionTitle,
                'signature_path' => $signer?->signature_path,
                'signature_data_uri' => $signatureDataUri,
                'is_confirmed' => (bool) $assignment->is_confirmed,
            ];
        }

        return $resolved;
    }

    protected function resolveUserForAssignment(
        string $documentType,
        SignatoryAssignment $assignment,
        string $date,
        ?BarangayCase $case
    ): ?User {
        // Case-specific Pangkat Chairman override for Certificate to File Action (REVISION_2 5.4, PLACEHOLDERS B2)
        if (
            $documentType === 'certificate_to_file_action'
            && $case !== null
            && ! empty($case->pangkat_chairman_user_id)
            && in_array(strtolower($assignment->role_label), ['approved_by', 'approved by'], true)
        ) {
            $caseChairman = User::query()->find($case->pangkat_chairman_user_id);

            if ($caseChairman) {
                return $caseChairman;
            }
        }

        // Direct user account assignment takes precedence when configured
        if ($assignment->user_id) {
            $assignedUser = $assignment->relationLoaded('user')
                ? $assignment->user
                : User::query()->find($assignment->user_id);

            if ($assignedUser && $assignedUser->is_active) {
                return $assignedUser;
            }
        }

        if (empty($assignment->position)) {
            return null;
        }

        // Active incumbent whose term covers $date
        $incumbent = User::query()
            ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
            ->where('position', $assignment->position)
            ->where('is_active', true)
            ->where(function ($query) use ($date): void {
                $query->whereNull('term_start')->orWhereDate('term_start', '<=', $date);
            })
            ->where(function ($query) use ($date): void {
                $query->whereNull('term_end')->orWhereDate('term_end', '>=', $date);
            })
            ->orderByDesc('is_signatory')
            ->orderByDesc('term_start')
            ->orderByDesc('id')
            ->first();

        if ($incumbent) {
            return $incumbent;
        }

        // Fallback to any active user holding the position
        return User::query()
            ->whereIn('role', [UserRole::ADMIN, UserRole::STAFF])
            ->where('position', $assignment->position)
            ->where('is_active', true)
            ->orderByDesc('is_signatory')
            ->orderByDesc('id')
            ->first();
    }

    public function encodeSignatureBase64(?string $path): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (Storage::disk('private')->exists($path)) {
            $contents = Storage::disk('private')->get($path);

            return 'data:image/png;base64,'.base64_encode($contents);
        }

        return null;
    }
}
