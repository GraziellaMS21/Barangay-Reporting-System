<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\PartnerAgency;
use App\Models\RoutingRule;
use Illuminate\Database\Seeder;

class RoutingRuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $externalMap = [
            'road-damage' => 'City Engineering Office',
            'streetlight' => 'Public Utility Office',
        ];

        $internalSlugs = ['drainage', 'garbage', 'flooding', 'other'];

        foreach ($externalMap as $slug => $agencyName) {
            $category = Category::query()->where('slug', $slug)->first();
            $agency = PartnerAgency::query()->where('name', $agencyName)->first();

            if ($category && $agency) {
                RoutingRule::firstOrCreate(
                    ['category_id' => $category->id],
                    [
                        'partner_agency_id' => $agency->id,
                        'within_authority' => false,
                        'jurisdiction_note' => "Beyond barangay scope; refer to the {$agency->name}.",
                    ]
                );
            }
        }

        foreach ($internalSlugs as $slug) {
            $category = Category::query()->where('slug', $slug)->first();

            if ($category) {
                RoutingRule::firstOrCreate(
                    ['category_id' => $category->id],
                    [
                        'partner_agency_id' => null,
                        'within_authority' => true,
                        'jurisdiction_note' => 'Handled within barangay authority.',
                    ]
                );
            }
        }
    }
}
