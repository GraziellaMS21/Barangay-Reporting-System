<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\DocumentTypeRequest;
use App\Models\BarangayCase;
use App\Models\DocumentType;
use App\Models\DocumentTypeSignatory;
use App\Models\SignatoryAssignment;
use App\Services\AuditLogger;
use App\Services\SignatoryResolver;
use App\Support\BarangayPosition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class DocumentTypeController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
        protected SignatoryResolver $signatoryResolver,
    ) {}

    public function store(DocumentTypeRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $rawKey = trim((string) ($validated['key'] ?? ''));
        $key = $rawKey !== ''
            ? $rawKey
            : Str::snake(Str::slug($validated['name'], '_'));

        if ($key === '' || DocumentType::query()->where('key', $key)->exists()) {
            return response()->json([
                'message' => 'A document type with that key already exists.',
                'errors' => ['key' => ['A document type with that key already exists.']],
            ], 422);
        }

        $roles = $this->normalizeRoles($request);
        if ($roles === []) {
            $roles = ['prepared_by', 'approved_by'];
        }

        $docType = DB::transaction(function () use ($validated, $key, $roles): DocumentType {
            $doc = DocumentType::create([
                'name' => trim($validated['name']),
                'key' => $key,
                'is_system' => false,
                'is_active' => true,
                'requires_watermark_until_confirmed' => true,
                'template_view' => 'admin.cases.printables.generic',
                'body_template' => $validated['body_template'] ?? "Case No.: {{case_no}}\nDate: {{date}}\nParties: {{parties}}\n\nIssued by {{barangay_name}}.",
            ]);

            foreach ($roles as $idx => $roleKey) {
                $defaultPos = $roleKey === 'prepared_by'
                    ? BarangayPosition::BARANGAY_SECRETARY
                    : BarangayPosition::PUNONG_BARANGAY;

                DocumentTypeSignatory::create([
                    'document_type_id' => $doc->id,
                    'role' => $roleKey,
                    'assigned_position' => $defaultPos,
                    'sort_order' => $idx + 1,
                    'is_confirmed' => false,
                ]);

                SignatoryAssignment::firstOrCreate(
                    [
                        'document_type' => $doc->key,
                        'role_label' => DocumentTypeSignatory::ROLES[$roleKey] ?? ucwords(str_replace('_', ' ', $roleKey)),
                    ],
                    [
                        'position' => $defaultPos,
                        'sort_order' => $idx + 1,
                        'is_confirmed' => false,
                    ]
                );
            }

            return $doc->load('signatories');
        });

        $this->audit->log($request->user(), 'document_type.created', $docType, [], [
            'key' => $docType->key,
            'name' => $docType->name,
            'roles' => $roles,
        ]);

        return response()->json([
            'message' => "Document type '{$docType->name}' added.",
            'row' => $this->formatRow($docType),
        ], 201);
    }

    public function update(DocumentTypeRequest $request, DocumentType $documentType): JsonResponse
    {
        $validated = $request->validated();
        $old = ['name' => $documentType->name];

        $documentType->update([
            'name' => trim($validated['name']),
            'body_template' => array_key_exists('body_template', $validated)
                ? $validated['body_template']
                : $documentType->body_template,
        ]);

        $this->audit->log($request->user(), 'document_type.updated', $documentType, $old, [
            'name' => $documentType->name,
        ]);

        return response()->json([
            'message' => "Document type '{$documentType->name}' updated.",
            'row' => $this->formatRow($documentType->load('signatories')),
        ]);
    }

    public function toggle(Request $request, DocumentType $documentType): JsonResponse
    {
        $oldActive = $documentType->is_active;
        $documentType->update(['is_active' => ! $oldActive]);

        $this->audit->log(
            $request->user(),
            $documentType->is_active ? 'document_type.reactivated' : 'document_type.deactivated',
            $documentType,
            ['is_active' => $oldActive],
            ['is_active' => $documentType->is_active]
        );

        return response()->json([
            'message' => $documentType->is_active
                ? "Document type '{$documentType->name}' reactivated."
                : "Document type '{$documentType->name}' deactivated.",
            'row' => $this->formatRow($documentType->load('signatories')),
        ]);
    }

    public function destroy(Request $request, DocumentType $documentType): JsonResponse
    {
        if ($documentType->is_system) {
            return response()->json([
                'message' => 'System document types cannot be deleted; deactivate them instead.',
            ], 422);
        }

        $this->audit->log($request->user(), 'document_type.deleted', $documentType, [
            'key' => $documentType->key,
            'name' => $documentType->name,
        ], []);

        SignatoryAssignment::query()->where('document_type', $documentType->key)->delete();
        $documentType->delete();

        return response()->json([
            'message' => "Document type '{$documentType->name}' deleted.",
        ]);
    }

    public function printGeneric(Request $request, DocumentType $documentType, ?BarangayCase $case = null): View
    {
        abort_unless($documentType->is_active, 404);

        $case?->loadMissing(['caseType', 'purok', 'caseParties.party']);

        $signatories = $this->signatoryResolver->forDocument($documentType->key, now(), $case);
        $allConfirmed = ! empty($signatories) && collect($signatories)->every(fn (array $s): bool => ! empty($s['is_confirmed']));
        $isConfirmed = ! $documentType->requires_watermark_until_confirmed || $allConfirmed;

        $partiesText = $case
            ? $case->caseParties->map(fn ($cp) => $cp->party?->full_name)->filter()->implode(' vs. ')
            : 'N/A';
        if ($partiesText === '') {
            $partiesText = 'N/A';
        }

        $template = $documentType->body_template ?: "Case No.: {{case_no}}\nDate: {{date}}\nParties: {{parties}}\n\nIssued by {{barangay_name}}.";
        $body = strtr($template, [
            '{{case_no}}' => $case?->case_number ?? 'N/A',
            '{{date}}' => now()->format('F d, Y'),
            '{{parties}}' => $partiesText,
            '{{barangay_name}}' => (string) setting('barangay.name', 'Barangay Calarian'),
        ]);

        return view('admin.cases.printables.generic', [
            'documentType' => $documentType,
            'case' => $case,
            'body' => $body,
            'signatories' => $signatories,
            'isConfirmed' => $isConfirmed,
        ]);
    }

    /**
     * @return list<string>
     */
    protected function normalizeRoles(Request $request): array
    {
        $roles = $request->input('roles');
        if (is_string($roles)) {
            $roles = array_filter(array_map('trim', explode(',', $roles)));
        } elseif (is_array($roles)) {
            $roles = array_filter(array_map('trim', $roles));
        } else {
            $single = trim((string) $request->input('role', ''));
            $roles = $single !== '' ? [$single] : [];
        }

        $allowed = array_keys(DocumentTypeSignatory::ROLES);

        return array_values(array_intersect($roles, $allowed));
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(DocumentType $doc): array
    {
        $doc->loadMissing('signatories');
        $roleList = $doc->signatories->pluck('role')->implode(', ');

        return [
            'id' => $doc->id,
            'cells' => [
                'name' => $doc->name,
                'key' => $doc->key,
                'role' => $doc->signatories->first()?->role ?? 'prepared_by',
                'roles_summary' => $roleList,
            ],
            'is_active' => $doc->is_active,
            'is_system' => $doc->is_system,
            'is_referenced' => false,
            'update_url' => route('admin.document-types.update', $doc),
            'toggle_url' => route('admin.document-types.toggle', $doc),
            'delete_url' => route('admin.document-types.destroy', $doc),
        ];
    }
}
