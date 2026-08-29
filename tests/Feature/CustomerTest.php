<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login_from_the_customer_index(): void
    {
        $response = $this->get(route('customers.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_an_authenticated_user_sees_only_their_own_customers_on_the_index(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();

        Customer::factory()->for($user)->create(['company_name' => 'Mine Inc']);
        Customer::factory()->for($otherUser)->create(['company_name' => 'Theirs Inc']);

        $response = $this->actingAs($user)->get(route('customers.index'));

        $response->assertOk();
        $response->assertSee('Mine Inc');
        $response->assertDontSee('Theirs Inc');
    }

    public function test_a_user_gets_403_viewing_another_users_customer(): void
    {
        $user = User::factory()->create();
        $otherCustomer = Customer::factory()->for(User::factory())->create();

        $response = $this->actingAs($user)->get(route('customers.show', $otherCustomer));

        $response->assertForbidden();
    }

    public function test_a_user_gets_403_updating_another_users_customer(): void
    {
        $user = User::factory()->create();
        $otherCustomer = Customer::factory()->for(User::factory())->create(['company_name' => 'Original Name']);

        $response = $this->actingAs($user)->put(route('customers.update', $otherCustomer), [
            'company_name' => 'Hijacked Name',
            'status' => 'active',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseHas('customers', [
            'id' => $otherCustomer->id,
            'company_name' => 'Original Name',
        ]);
    }

    public function test_a_user_gets_403_deleting_another_users_customer(): void
    {
        $user = User::factory()->create();
        $otherCustomer = Customer::factory()->for(User::factory())->create();

        $response = $this->actingAs($user)->delete(route('customers.destroy', $otherCustomer));

        $response->assertForbidden();
        $this->assertDatabaseHas('customers', ['id' => $otherCustomer->id]);
    }

    public function test_creating_a_customer_requires_a_company_name(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('customers.store'), [
            'company_name' => '',
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors('company_name');
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_creating_a_customer_rejects_an_invalid_email(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('customers.store'), [
            'company_name' => 'Acme Corp',
            'email' => 'not-an-email',
            'status' => 'active',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertDatabaseCount('customers', 0);
    }

    public function test_a_valid_submission_creates_the_customer_and_assigns_it_to_the_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('customers.store'), [
            'company_name' => 'Acme Corp',
            'email' => 'sales@acme.test',
            'status' => 'active',
        ]);

        $customer = Customer::where('company_name', 'Acme Corp')->firstOrFail();

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertDatabaseHas('customers', [
            'company_name' => 'Acme Corp',
            'email' => 'sales@acme.test',
            'user_id' => $user->id,
        ]);
    }

    public function test_a_user_can_update_their_own_customer(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create(['company_name' => 'Old Name']);

        $response = $this->actingAs($user)->put(route('customers.update', $customer), [
            'company_name' => 'New Name',
            'status' => 'active',
        ]);

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertDatabaseHas('customers', [
            'id' => $customer->id,
            'company_name' => 'New Name',
        ]);
    }

    public function test_a_user_can_delete_their_own_customer(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();

        $response = $this->actingAs($user)->delete(route('customers.destroy', $customer));

        $response->assertRedirect(route('customers.index'));
        $this->assertDatabaseMissing('customers', ['id' => $customer->id]);
    }
}
