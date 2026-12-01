<?php

namespace App\Services;

use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\Referral;
use App\Models\Report;
use App\Models\RoutingRule;
use App\Models\User;
use Illuminate\Support\Collection;

class RoutingService
{
    public function __construct(private readonly ReferralService $referralService) {}

    public function recommendedPartnerAgency(Category $category): ?PartnerAgency
    {
        $rule = RoutingRule::query()
            ->with('partnerAgency')
            ->where('category_id', $category->id)
            ->first();

        $ruleAgency = $rule?->partnerAgency;
        if ($ruleAgency && $ruleAgency->is_active) {
            return $ruleAgency;
        }

        $defaultAgency = $category->defaultPartnerAgency;
        if ($defaultAgency && $defaultAgency->is_active) {
            return $defaultAgency;
        }

        return null;
    }

    /**
     * @param  Collection<int, Category>  $categories
     * @return array<int, array{partner_agency_id: int|null, partner_agency_name: string|null, within_authority: bool, reason: string, default_assignee_id: int|null}>
     */
    public function decisionsForCategories(Collection $categories): array
    {
        $rules = RoutingRule::query()
            ->with('partnerAgency')
            ->whereIn('category_id', $categories->modelKeys())
            ->get()
            ->keyBy('category_id');

        return $categories->mapWithKeys(function (Category $category) use ($rules): array {
            $rule = $rules->get($category->id);
            $candidate = $rule?->partnerAgency ?? $category->defaultPartnerAgency;
            $agency = ($candidate && $candidate->is_active)
                ? $candidate
                : (($category->defaultPartnerAgency && $category->defaultPartnerAgency->is_active) ? $category->defaultPartnerAgency : null);

            $withinAuthority = $rule !== null
                ? (bool) $rule->within_authority
                : ($agency === null);

            return [$category->id => [
                'partner_agency_id' => $agency?->id,
                'partner_agency_name' => $agency?->name,
                'within_authority' => $withinAuthority,
                'reason' => $rule?->jurisdiction_note ?? ($withinAuthority ? 'Handled within Barangay Calarian.' : 'Referred to partner agency.'),
                'default_assignee_id' => $rule?->default_assignee_id ?? $category->default_assignee_id,
            ]];
        })->all();
    }

    /**
     * @return array{partner_agency: PartnerAgency|null, within_authority: bool, jurisdiction_note: string, default_assignee_id: int|null}
     */
    public function decisionForCategory(Category $category): array
    {
        $rule = RoutingRule::query()
            ->with('partnerAgency')
            ->where('category_id', $category->id)
            ->first();
        $candidate = $rule?->partnerAgency ?? $category->defaultPartnerAgency;
        $agency = ($candidate && $candidate->is_active)
            ? $candidate
            : (($category->defaultPartnerAgency && $category->defaultPartnerAgency->is_active) ? $category->defaultPartnerAgency : null);

        $withinAuthority = $rule !== null
            ? (bool) $rule->within_authority
            : ($agency === null);

        return [
            'partner_agency' => $agency,
            'within_authority' => $withinAuthority,
            'jurisdiction_note' => $rule?->jurisdiction_note ?? ($withinAuthority ? 'Handled within Barangay Calarian.' : 'Referred to partner agency.'),
            'default_assignee_id' => $rule?->default_assignee_id ?? $category->default_assignee_id,
        ];
    }

    public function decisionFor(Report $report): array
    {
        $category = $report->category;
        if (! $category) {
            return [
                'partner_agency' => null,
                'within_authority' => false,
                'jurisdiction_note' => 'Category not yet assigned.',
                'default_assignee_id' => null,
            ];
        }

        return $this->decisionForCategory($category);
    }

    /**
     * Legacy entry point for creating a referral. Delegates to ReferralService so
     * every referral gets a REF number, a real letter and the "prepared" status.
     */
    public function createReferral(Report $report, ?PartnerAgency $agency = null, ?User $user = null): ?Referral
    {
        $agency ??= $this->recommendedPartnerAgency($report->category ?? throw new \RuntimeException('Report must include a category to route.'));

        if (! $agency) {
            return null;
        }

        return $this->referralService->prepareReferral($report, $agency, $user);
    }
}
