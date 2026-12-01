<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\RoutingRule;
use Illuminate\Database\Seeder;

class RoutingRuleSeeder extends Seeder
{
    /**
     * Seed default routing rules for civic categories.
     * All default rules start as Internal (within_authority = true) with no external agency.
     */
    public function run(): void
    {
        $rules = [
            'drainage' => 'Internal barangay drainage & canal maintenance.',
            'garbage' => 'Internal barangay solid waste collection.',
            'road-damage' => 'Pending assignment or referral once partner agencies are configured.',
            'streetlight' => 'Pending assignment or referral once partner agencies are configured.',
            'flooding' => 'Internal barangay DRRMC response.',
            'other' => 'General barangay concern assessment.',
        ];

        foreach ($rules as $slug => $note) {
            $category = Category::where('slug', $slug)->first();
            if (! $category) {
                continue;
            }

            RoutingRule::firstOrCreate(
                ['category_id' => $category->id],
                [
                    'partner_agency_id' => null,
                    'default_assignee_id' => null,
                    'within_authority' => true,
                    'jurisdiction_note' => $note,
                ]
            );
        }
    }
}
