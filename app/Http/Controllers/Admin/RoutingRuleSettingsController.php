<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\RoutingRule;
use App\Models\User;
use App\Services\SettingsManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class RoutingRuleSettingsController extends Controller
{
    private const AUDITED_FIELDS = ['category_id', 'partner_agency_id', 'default_assignee_id', 'within_authority', 'jurisdiction_note'];

    public function index(): View
    {
        return view('admin.settings.routing-rules.index', [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'partnerAgencies' => PartnerAgency::query()->orderBy('name')->get(['id', 'name']),
            'routingRules' => RoutingRule::query()
                ->with(['category:id,name', 'partnerAgency:id,name', 'defaultAssignee:id,name'])
                ->orderBy('category_id')
                ->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.settings.routing-rules.form', [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'partnerAgencies' => PartnerAgency::query()->orderBy('name')->get(['id', 'name']),
            'staffUsers' => User::query()->whereIn('role', ['admin', 'staff'])->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'routingRule' => new RoutingRule,
        ]);
    }

    public function edit(RoutingRule $routingRule): View
    {
        return view('admin.settings.routing-rules.form', [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'partnerAgencies' => PartnerAgency::query()->orderBy('name')->get(['id', 'name']),
            'staffUsers' => User::query()->whereIn('role', ['admin', 'staff'])->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'routingRule' => $routingRule,
        ]);
    }

    public function store(Request $request, SettingsManagementService $settingsManagementService): RedirectResponse
    {
        $rule = new RoutingRule;
        $settingsManagementService->save(
            $rule,
            $this->validatedAttributes($request),
            $request->user(),
            self::AUDITED_FIELDS
        );

        return redirect()->route('admin.settings.routing-rules.index')->with('success', 'Routing rule added.');
    }

    public function update(
        Request $request,
        RoutingRule $routingRule,
        SettingsManagementService $settingsManagementService
    ): RedirectResponse {
        $settingsManagementService->save(
            $routingRule,
            $this->validatedAttributes($request, $routingRule),
            $request->user(),
            self::AUDITED_FIELDS
        );

        return redirect()->route('admin.settings.routing-rules.index')->with('success', 'Routing rule updated.');
    }

    public function destroy(
        Request $request,
        RoutingRule $routingRule,
        SettingsManagementService $settingsManagementService
    ): RedirectResponse {
        $settingsManagementService->delete($routingRule, $request->user(), self::AUDITED_FIELDS);

        return redirect()->route('admin.settings.routing-rules.index')->with('success', 'Routing rule deleted.');
    }

    /**
     * @return array{category_id: int, partner_agency_id: int|null, default_assignee_id: int|null, within_authority: bool, jurisdiction_note: string|null}
     */
    private function validatedAttributes(Request $request, ?RoutingRule $routingRule = null): array
    {
        $request->merge([
            'partner_agency_id' => $request->input('partner_agency_id') ?? $request->input('office_id'),
        ]);

        $categoryRule = Rule::unique('routing_rules', 'category_id');
        if ($routingRule !== null) {
            $categoryRule->ignore($routingRule->id);
        }

        $withinAuthority = $request->boolean('within_authority');

        $attributes = $request->validate([
            'category_id' => ['required', 'integer', 'exists:categories,id', $categoryRule],
            'partner_agency_id' => [Rule::requiredIf(! $withinAuthority), 'nullable', 'integer', 'exists:partner_agencies,id'],
            'default_assignee_id' => ['nullable', 'integer', 'exists:users,id'],
            'within_authority' => ['required', 'boolean'],
            'jurisdiction_note' => ['nullable', 'string', 'max:2000'],
        ], [
            'category_id.unique' => 'A routing rule already exists for this category.',
            'partner_agency_id.required' => 'Select a partner agency for beyond-authority categories.',
            'jurisdiction_note.max' => 'The jurisdiction note cannot exceed 2000 characters.',
        ]);
        $attributes['category_id'] = (int) $attributes['category_id'];
        $attributes['partner_agency_id'] = $withinAuthority ? null : ($attributes['partner_agency_id'] ? (int) $attributes['partner_agency_id'] : null);
        $attributes['default_assignee_id'] = $withinAuthority && ! empty($attributes['default_assignee_id']) ? (int) $attributes['default_assignee_id'] : null;
        $attributes['within_authority'] = $withinAuthority;

        return $attributes;
    }
}
