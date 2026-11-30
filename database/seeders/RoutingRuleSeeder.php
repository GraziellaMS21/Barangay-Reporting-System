<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Office;
use App\Models\RoutingRule;
use Illuminate\Database\Seeder;

class RoutingRuleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $officeMap = [
            'drainage' => 'Committee on Health and Sanitation',
            'garbage' => 'Committee on Health and Sanitation',
            'road-damage' => 'City Engineering Office',
            'streetlight' => 'Public Utility Office',
            'flooding' => 'Committee on Infrastructure',
            'other' => 'Committee on Health and Sanitation',
        ];

        foreach ($officeMap as $slug => $name) {
            $category = Category::query()->where('slug', $slug)->first();
            $office = Office::query()->where('name', $name)->first();

            if ($category && $office) {
                // Authority follows the office: an external office (city, utility) means the barangay
                // cannot resolve it itself and must refer it.
                $withinAuthority = ! $office->is_external;

                RoutingRule::firstOrCreate(
                    ['category_id' => $category->id],
                    [
                        'office_id' => $office->id,
                        'within_authority' => $withinAuthority,
                        'jurisdiction_note' => $withinAuthority
                            ? 'Handled within barangay authority.'
                            : "Beyond barangay scope; refer to the {$office->name}.",
                    ]
                );
            }
        }
    }
}