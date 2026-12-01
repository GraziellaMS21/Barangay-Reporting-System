<?php

namespace Database\Factories;

use App\Models\PartnerAgency;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PartnerAgency>
 */
class PartnerAgencyFactory extends Factory
{
    protected $model = PartnerAgency::class;

    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
            'code' => strtoupper(fake()->unique()->lexify('AGY-???')),
            'description' => fake()->sentence(),
            'contact_person' => fake()->name(),
            'contact_email' => fake()->safeEmail(),
            'contact_phone' => '0917'.fake()->numerify('#######'),
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }
}
