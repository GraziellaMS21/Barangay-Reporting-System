<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PartnerAgencyRequest;
use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\Referral;
use App\Models\RoutingRule;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class SetupGuideAgencyController extends Controller
{
    public function __construct(
        protected AuditLogger $audit,
    ) {}

    public function store(PartnerAgencyRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $code = trim((string) ($validated['code'] ?? ''));
        if ($code === '') {
            $code = Str::slug($validated['name']);
        }

        $agency = PartnerAgency::create([
            'name' => trim($validated['name']),
            'code' => $code,
            'contact_person' => $this->nullableTrim($validated['contact_person'] ?? null),
            'contact_phone' => $this->nullableTrim($validated['contact_phone'] ?? $validated['phone'] ?? null),
            'contact_email' => $this->nullableTrim($validated['contact_email'] ?? $validated['email'] ?? null),
            'is_active' => true,
        ]);

        $this->audit->log($request->user(), 'partner_agency.created', $agency, [], [
            'name' => $agency->name,
        ]);

        return response()->json([
            'message' => "Partner agency '{$agency->name}' added.",
            'row' => $this->formatRow($agency),
        ], 201);
    }

    public function update(PartnerAgencyRequest $request, PartnerAgency $agency): JsonResponse
    {
        $validated = $request->validated();
        $old = [
            'name' => $agency->name,
            'contact_person' => $agency->contact_person,
            'contact_phone' => $agency->contact_phone,
            'contact_email' => $agency->contact_email,
        ];

        $agency->update([
            'name' => trim($validated['name']),
            'contact_person' => array_key_exists('contact_person', $validated)
                ? $this->nullableTrim($validated['contact_person'])
                : $agency->contact_person,
            'contact_phone' => array_key_exists('contact_phone', $validated)
                ? $this->nullableTrim($validated['contact_phone'])
                : $agency->contact_phone,
            'contact_email' => array_key_exists('contact_email', $validated)
                ? $this->nullableTrim($validated['contact_email'])
                : $agency->contact_email,
        ]);

        $this->audit->log($request->user(), 'partner_agency.updated', $agency, $old, [
            'name' => $agency->name,
            'contact_person' => $agency->contact_person,
            'contact_phone' => $agency->contact_phone,
            'contact_email' => $agency->contact_email,
        ]);

        return response()->json([
            'message' => "Partner agency '{$agency->name}' updated.",
            'row' => $this->formatRow($agency),
        ]);
    }

    public function toggle(Request $request, PartnerAgency $agency): JsonResponse
    {
        $oldActive = $agency->is_active;
        $agency->update(['is_active' => ! $oldActive]);

        $this->audit->log(
            $request->user(),
            $agency->is_active ? 'partner_agency.reactivated' : 'partner_agency.deactivated',
            $agency,
            ['is_active' => $oldActive],
            ['is_active' => $agency->is_active]
        );

        return response()->json([
            'message' => $agency->is_active
                ? "Partner agency '{$agency->name}' reactivated."
                : "Partner agency '{$agency->name}' deactivated.",
            'row' => $this->formatRow($agency),
        ]);
    }

    public function destroy(Request $request, PartnerAgency $agency): JsonResponse
    {
        if ($this->isReferenced($agency)) {
            return response()->json([
                'message' => 'This partner agency is referenced by existing records and cannot be deleted; deactivate it instead.',
            ], 422);
        }

        $this->audit->log($request->user(), 'partner_agency.deleted', $agency, [
            'name' => $agency->name,
        ], []);

        $agency->delete();

        return response()->json([
            'message' => "Partner agency '{$agency->name}' deleted.",
        ]);
    }

    public function isReferenced(PartnerAgency $agency): bool
    {
        return $agency->users()->exists()
            || Referral::query()->where('partner_agency_id', $agency->id)->exists()
            || RoutingRule::query()->where('partner_agency_id', $agency->id)->exists()
            || Category::query()->where('default_partner_agency_id', $agency->id)->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(PartnerAgency $agency): array
    {
        $activeAccounts = $agency->users()->where('is_active', true)->count();

        return [
            'id' => $agency->id,
            'cells' => [
                'name' => $agency->name,
                'contact_person' => $agency->contact_person ?? '',
                'contact_phone' => $agency->contact_phone ?? '',
                'contact_email' => $agency->contact_email ?? '',
                'portal_accounts' => "{$activeAccounts} active",
            ],
            'is_active' => $agency->is_active,
            'is_system' => false,
            'is_referenced' => $this->isReferenced($agency),
            'update_url' => route('admin.setup-guide.agencies.update', $agency),
            'toggle_url' => route('admin.setup-guide.agencies.toggle', $agency),
            'delete_url' => route('admin.setup-guide.agencies.destroy', $agency),
        ];
    }

    protected function nullableTrim(?string $val): ?string
    {
        $trimmed = trim((string) $val);

        return $trimmed !== '' ? $trimmed : null;
    }
}
