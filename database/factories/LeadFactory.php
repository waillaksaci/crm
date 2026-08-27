<?php

namespace Database\Factories;

use App\Models\Lead;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lead>
 */
class LeadFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'company' => fake()->company(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('+1 ###-###-####'),
            'source' => fake()->randomElement([
                'Website', 'Referral', 'Cold Call',
                'Trade Show', 'LinkedIn', 'Email Campaign',
            ]),
            // Weighted toward the early stages of the pipeline. 'converted' is
            // never produced here: the seeder assigns it together with the
            // converted_at timestamp so the two can never disagree.
            'status' => fake()->randomElement([
                'new', 'new', 'new', 'new',
                'contacted', 'contacted', 'contacted',
                'qualified', 'qualified',
                'unqualified',
            ]),
        ];
    }
}
