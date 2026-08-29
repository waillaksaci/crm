<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadConversionTest extends TestCase
{
    use RefreshDatabase;

    public function test_converting_a_lead_creates_a_customer_a_primary_contact_and_links_the_lead(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create([
            'name' => 'John Smith',
            'company' => 'Smith LLC',
            'status' => 'qualified',
        ]);

        $response = $this->actingAs($user)->post(route('leads.convert', $lead));

        $customer = Customer::where('company_name', 'Smith LLC')->firstOrFail();

        $response->assertRedirect(route('customers.show', $customer));
        $this->assertDatabaseHas('customers', [
            'company_name' => 'Smith LLC',
            'user_id' => $user->id,
        ]);
        $this->assertDatabaseHas('contacts', [
            'customer_id' => $customer->id,
            'first_name' => 'John',
            'last_name' => 'Smith',
            'is_primary' => true,
        ]);
        $this->assertSame($customer->id, $lead->fresh()->customer_id);
    }

    public function test_converting_with_deal_details_also_creates_a_deal_in_the_prospecting_stage(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create(['status' => 'qualified']);

        $this->actingAs($user)->post(route('leads.convert', $lead), [
            'deal_title' => 'Initial Deal',
            'deal_value' => 500,
        ]);

        $customer = $lead->fresh()->customer;

        $this->assertDatabaseHas('deals', [
            'customer_id' => $customer->id,
            'user_id' => $user->id,
            'title' => 'Initial Deal',
            'value' => 500,
            'stage' => 'prospecting',
        ]);
    }

    public function test_the_converted_lead_has_status_converted_a_converted_at_timestamp_and_a_customer_id(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create(['status' => 'qualified']);

        $this->actingAs($user)->post(route('leads.convert', $lead));

        $lead->refresh();

        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'status' => 'converted',
        ]);
        $this->assertNotNull($lead->converted_at);
        $this->assertNotNull($lead->customer_id);
    }

    public function test_converting_an_already_converted_lead_fails_and_creates_no_duplicate_customer(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create(['status' => 'qualified']);

        $this->actingAs($user)->post(route('leads.convert', $lead));

        $customersCountAfterFirstConversion = Customer::count();

        $response = $this->actingAs($user)->post(route('leads.convert', $lead->fresh()));

        $response->assertForbidden();
        $this->assertSame($customersCountAfterFirstConversion, Customer::count());
    }

    public function test_a_user_gets_403_converting_another_users_lead(): void
    {
        $user = User::factory()->create();
        $otherLead = Lead::factory()->for(User::factory())->create(['status' => 'qualified']);

        $response = $this->actingAs($user)->post(route('leads.convert', $otherLead));

        $response->assertForbidden();
        $this->assertDatabaseHas('leads', [
            'id' => $otherLead->id,
            'status' => 'qualified',
        ]);
    }

    public function test_a_converted_lead_cannot_be_edited_or_deleted(): void
    {
        $user = User::factory()->create();
        $lead = Lead::factory()->for($user)->create([
            'status' => 'converted',
            'converted_at' => now(),
        ]);

        $this->actingAs($user)->get(route('leads.edit', $lead))->assertForbidden();
        $this->actingAs($user)->put(route('leads.update', $lead), [
            'name' => 'Changed Name',
            'status' => 'new',
        ])->assertForbidden();
        $this->actingAs($user)->delete(route('leads.destroy', $lead))->assertForbidden();

        $this->assertDatabaseHas('leads', ['id' => $lead->id]);
    }
}
