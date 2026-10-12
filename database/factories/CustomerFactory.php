<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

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
        $company = fake()->company();

        // Email and website stay on names reserved for examples (RFC 2606),
        // so demo data and screenshots never point at a domain someone owns.
        return [
            'company_name' => $company,
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('+1 ###-###-####'),
            'website' => 'https://example.com/'.Str::slug($company),
            'industry' => fake()->randomElement([
                'Technology', 'Retail', 'Manufacturing', 'Healthcare',
                'Finance', 'Construction', 'Education',
            ]),
            'address' => fake()->address(),
            'status' => fake()->boolean(80) ? 'active' : 'inactive',
        ];
    }
}
