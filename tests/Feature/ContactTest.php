<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_contact_created_for_a_customer_with_no_existing_contacts_becomes_primary_automatically(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();

        $response = $this->actingAs($user)->post(route('contacts.store', $customer), [
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'email' => 'jane@example.test',
        ]);

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertDatabaseHas('contacts', [
            'customer_id' => $customer->id,
            'first_name' => 'Jane',
            'last_name' => 'Doe',
            'is_primary' => true,
        ]);
    }

    public function test_marking_a_contact_primary_unmarks_the_customers_other_contacts(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $existingPrimary = Contact::factory()->for($customer)->create(['is_primary' => true]);

        $response = $this->actingAs($user)->post(route('contacts.store', $customer), [
            'first_name' => 'New',
            'last_name' => 'Primary',
            'is_primary' => '1',
        ]);

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertDatabaseHas('contacts', [
            'customer_id' => $customer->id,
            'first_name' => 'New',
            'last_name' => 'Primary',
            'is_primary' => true,
        ]);
        $this->assertDatabaseHas('contacts', [
            'id' => $existingPrimary->id,
            'is_primary' => false,
        ]);
    }

    public function test_a_user_gets_403_adding_a_contact_to_another_users_customer(): void
    {
        $user = User::factory()->create();
        $otherCustomer = Customer::factory()->for(User::factory())->create();

        $response = $this->actingAs($user)->post(route('contacts.store', $otherCustomer), [
            'first_name' => 'Intruder',
            'last_name' => 'Contact',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('contacts', [
            'customer_id' => $otherCustomer->id,
            'first_name' => 'Intruder',
        ]);
    }
}
