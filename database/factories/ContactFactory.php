<?php

namespace Database\Factories;

use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->numerify('+1 ###-###-####'),
            'job_title' => fake()->randomElement([
                'CEO', 'Sales Manager', 'Procurement Officer',
                'CTO', 'Office Manager', 'Accountant',
            ]),
            'is_primary' => false,
        ];
    }
}
