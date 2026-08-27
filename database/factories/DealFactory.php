<?php

namespace Database\Factories;

use App\Models\Deal;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Deal>
 */
class DealFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->randomElement([
                'Technology', 'Retail', 'Manufacturing', 'Healthcare',
                'Finance', 'Construction', 'Education',
            ]).' package for '.fake()->company(),
            'value' => fake()->randomFloat(2, 1000, 90000),
            // Most deals sit early in the pipeline; a few are already closed.
            'stage' => fake()->randomElement([
                'prospecting', 'prospecting', 'prospecting', 'prospecting',
                'qualification', 'qualification', 'qualification',
                'proposal', 'proposal', 'proposal',
                'negotiation', 'negotiation',
                'won', 'won',
                'lost',
            ]),
            'expected_close_date' => fake()->dateTimeBetween('now', '+6 months')->format('Y-m-d'),
        ];
    }
}
