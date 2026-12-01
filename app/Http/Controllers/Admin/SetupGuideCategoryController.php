<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CategoryRoutingRequest;
use App\Models\Category;
use App\Models\RoutingRule;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SetupGuideCategoryController extends Controller
{
    public const SYSTEM_SLUGS = [
        'drainage',
        'garbage',
        'road-damage',
        'streetlight',
        'flooding',
        'other',
        'vawc',
        'child-protection',
        'confidential-incident',
    ];

    public function __construct(
        protected AuditLogger $audit,
    ) {}

    public function store(CategoryRoutingRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $slug = Str::slug($validated['name']);
        if ($slug === '' || Category::query()->where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $isInternal = $validated['handling_mode'] === 'internal';
        $assigneeRaw = (string) ($validated['default_assignee_id'] ?? '');
        $assigneeId = ($isInternal && $assigneeRaw !== '' && $assigneeRaw !== 'manual_pick')
            ? (int) $assigneeRaw
            : null;
        $agencyId = ! $isInternal ? (int) $validated['partner_agency_id'] : null;

        [$category, $rule] = DB::transaction(function () use ($validated, $slug, $isInternal, $assigneeId, $agencyId): array {
            $category = Category::create([
                'name' => trim($validated['name']),
                'slug' => $slug,
                'risk_weight' => (int) ($validated['risk_weight'] ?? 20),
                'default_partner_agency_id' => $agencyId,
                'is_active' => true,
            ]);

            $rule = RoutingRule::create([
                'category_id' => $category->id,
                'within_authority' => $isInternal,
                'default_assignee_id' => $assigneeId,
                'partner_agency_id' => $agencyId,
                'jurisdiction_note' => $isInternal ? 'Internal barangay handling.' : 'External partner agency referral.',
            ]);

            return [$category, $rule];
        });

        $this->audit->log($request->user(), 'category.created', $category, [], [
            'name' => $category->name,
            'slug' => $category->slug,
            'risk_weight' => $category->risk_weight,
            'within_authority' => $rule->within_authority,
        ]);

        return response()->json([
            'message' => "Category '{$category->name}' added.",
            'row' => $this->formatRow($category),
        ], 201);
    }

    public function toggle(Request $request, Category $category): JsonResponse
    {
        $oldActive = $category->is_active;
        $category->update(['is_active' => ! $oldActive]);

        $this->audit->log(
            $request->user(),
            $category->is_active ? 'category.reactivated' : 'category.deactivated',
            $category,
            ['is_active' => $oldActive],
            ['is_active' => $category->is_active]
        );

        return response()->json([
            'message' => $category->is_active
                ? "Category '{$category->name}' reactivated."
                : "Category '{$category->name}' deactivated.",
            'row' => $this->formatRow($category),
        ]);
    }

    public function destroy(Request $request, Category $category): JsonResponse
    {
        if (in_array($category->slug, self::SYSTEM_SLUGS, true)) {
            return response()->json([
                'message' => 'Seeded categories cannot be deleted; deactivate them instead.',
            ], 422);
        }

        if ($category->reports()->exists()) {
            return response()->json([
                'message' => 'Categories referenced by reports cannot be deleted; deactivate them instead.',
            ], 422);
        }

        $this->audit->log($request->user(), 'category.deleted', $category, [
            'name' => $category->name,
            'slug' => $category->slug,
        ], []);

        $category->routingRules()->delete();
        $category->delete();

        return response()->json([
            'message' => "Category '{$category->name}' deleted.",
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function formatRow(Category $category): array
    {
        $rule = $category->routingRules()->with(['defaultAssignee', 'partnerAgency'])->first();
        $mode = ($rule?->within_authority ?? true) ? 'internal' : 'external';

        return [
            'id' => $category->id,
            'cells' => [
                'name' => $category->name,
                'handling_mode' => $mode === 'internal' ? 'Internal' : 'External',
                'risk_weight' => (string) $category->risk_weight,
            ],
            'is_active' => $category->is_active,
            'is_system' => in_array($category->slug, self::SYSTEM_SLUGS, true),
            'is_referenced' => $category->reports()->exists(),
            'toggle_url' => route('admin.setup-guide.categories.toggle', $category),
            'delete_url' => route('admin.setup-guide.categories.destroy', $category),
        ];
    }
}
