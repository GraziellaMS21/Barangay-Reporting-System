<?php

namespace Database\Seeders;

use App\Models\Office;
use Illuminate\Database\Seeder;

class OfficeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $offices = [
            [
                'name' => 'Committee on Health and Sanitation',
                'type' => 'internal',
                'description' => 'Barangay committee that handles solid waste collection, clogged canals, and sanitation concerns, led by a kagawad with BHWs and utility workers.',
                'is_internal' => true,
                'is_external' => false,
                'contact' => 'Barangay Hall · Committee on Health and Sanitation',
                'contact_person' => null,
                'contact_phone' => null,
                'address' => 'Barangay Calarian Hall',
                'default_assignee_id' => null,
                'is_active' => true,
            ],
            [
                'name' => 'Committee on Infrastructure',
                'type' => 'internal',
                'description' => 'Barangay committee that handles footpaths, local drainage clearing, and minor community facility repairs, led by a kagawad with tanods and maintenance workers.',
                'is_internal' => true,
                'is_external' => false,
                'contact' => 'Barangay Hall · Committee on Infrastructure',
                'contact_person' => null,
                'contact_phone' => null,
                'address' => 'Barangay Calarian Hall',
                'default_assignee_id' => null,
                'is_active' => true,
            ],
            [
                'name' => 'City Engineering Office',
                'type' => 'external',
                'description' => 'Handles city-maintained roads, major drainage lines, and public infrastructure works.',
                'is_internal' => false,
                'is_external' => true,
                'contact' => null,
                'contact_person' => null,
                'contact_email' => null,
                'contact_phone' => null,
                'address' => 'City Engineers Office, Zamboanga City Hall',
                'is_active' => true,
            ],
            [
                'name' => 'City Health Office',
                'type' => 'external',
                'description' => 'Handles public health hazards, disease outbreaks, and sanitation inspections.',
                'is_internal' => false,
                'is_external' => true,
                'contact' => null,
                'contact_person' => null,
                'contact_email' => null,
                'contact_phone' => null,
                'address' => 'City Health Office, Pettit Barracks, Zamboanga City',
                'is_active' => true,
            ],
            [
                'name' => 'Public Utility Office',
                'type' => 'external',
                'description' => 'Handles streetlights, power poles, and public utility lines.',
                'is_internal' => false,
                'is_external' => true,
                'contact' => null,
                'contact_person' => null,
                'contact_email' => null,
                'contact_phone' => null,
                'address' => 'Public Utility Office, Don Pablo Lorenzo St., Zamboanga City',
                'is_active' => true,
            ],
            [
                'name' => 'City Social Welfare and Development Office (CSWDO)',
                'type' => 'external',
                'description' => 'Handles social welfare cases, child protection, family mediation, and social assistance.',
                'is_internal' => false,
                'is_external' => true,
                'contact' => null,
                'contact_person' => null,
                'contact_email' => null,
                'contact_phone' => null,
                'address' => 'City Hall Complex, Pettit Barracks, Zamboanga City',
                'is_active' => true,
            ],
        ];

        // Existing databases: rename the old "Office" rows in place so ids, staff and routing rules stay linked.
        foreach ([
            'Barangay Sanitation Office' => 'Committee on Health and Sanitation',
            'Barangay Infrastructure Office' => 'Committee on Infrastructure',
        ] as $oldName => $newName) {
            if (Office::where('name', $oldName)->exists() && ! Office::where('name', $newName)->exists()) {
                Office::where('name', $oldName)->update(['name' => $newName]);
            }
        }

        foreach ($offices as $office) {
            Office::firstOrCreate(['name' => $office['name']], $office);
        }
    }
}