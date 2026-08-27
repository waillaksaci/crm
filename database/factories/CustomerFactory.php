<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_name' => fake()->company(),
            'email' => fake()->companyEmail(),
            'phone' => fake()->numerify('+1 ###-###-####'),
            'website' => fake()->url(),
            'industry' => fake()->randomElement([
                'Technology', 'Retail', 'Manufacturing', 'Healthcare',
                'Finance', 'Construction', 'Education',
            ]),
            'address' => fake()->address(),
            'status' => fake()->boolean(80) ? 'active' : 'inactive',
        ];
    }
}
