<?php

namespace Database\Seeders;

use App\Models\PartnerAgency;
use Illuminate\Database\Seeder;

class PartnerAgencySeeder extends Seeder
{
    public function run(): void
    {
        $agencies = [
            [
                'name' => 'City Engineering Office',
                'code' => 'CEO',
                'contact_person' => 'City Engineering Desk',
                'contact_email' => 'engineering@zamboanga.gov.ph',
                'contact_phone' => '062-991-0001',
                'contact' => '062-991-0001',
                'address' => 'City Hall Complex, Zamboanga City',
                'description' => 'City-level road damage, drainage structures, and civil works beyond barangay authority.',
                'is_active' => true,
            ],
            [
                'name' => 'City Health Office',
                'code' => 'CHO',
                'contact_person' => 'City Health Surveillance Desk',
                'contact_email' => 'health@zamboanga.gov.ph',
                'contact_phone' => '062-991-0002',
                'contact' => '062-991-0002',
                'address' => 'Pettit Barracks, Zamboanga City',
                'description' => 'External public health, sanitation inspection, and clinical response agency.',
                'is_active' => true,
            ],
            [
                'name' => 'Public Utility Office',
                'code' => 'PUO',
                'contact_person' => 'Public Utility Dispatch',
                'contact_email' => 'utilities@zamboanga.gov.ph',
                'contact_phone' => '062-991-0003',
                'contact' => '062-991-0003',
                'address' => 'Zamboanga City Utility Operations Center',
                'description' => 'Streetlight poles, electrical lines, and public utility maintenance.',
                'is_active' => true,
            ],
            [
                'name' => 'City Social Welfare and Development Office (CSWDO)',
                'code' => 'CSWDO',
                'contact_person' => 'CSWDO Protection Desk',
                'contact_email' => 'cswdo@zamboanga.gov.ph',
                'contact_phone' => '062-991-0004',
                'contact' => '062-991-0004',
                'address' => 'City Hall Annex, Zamboanga City',
                'description' => 'Social welfare, VAWC, and child protection support referrals.',
                'is_active' => true,
            ],
        ];

        foreach ($agencies as $agency) {
            PartnerAgency::firstOrCreate(
                ['name' => $agency['name']],
                $agency
            );
        }
    }
}
