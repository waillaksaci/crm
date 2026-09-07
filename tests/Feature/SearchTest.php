<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SearchTest extends TestCase
{
    use RefreshDatabase;

    private function search(User $as, string $term): string
    {
        return $this->actingAs($as)
            ->get(route('search', ['q' => $term]))
            ->assertOk()
            ->getContent();
    }

    public function test_it_finds_the_users_records_across_every_type(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create([
            'company_name' => 'Zenith Manufacturing', 'industry' => 'Manufacturing',
        ]);
        Contact::factory()->for($customer)->create([
            'first_name' => 'Zenith', 'last_name' => 'Contact', 'email' => 'zc@example.test',
        ]);
        Lead::factory()->for($user)->create(['name' => 'Zenith Prospect', 'status' => 'new']);
        Deal::factory()->for($user)->for($customer)->create([
            'title' => 'Zenith package', 'value' => 4200, 'stage' => 'proposal',
        ]);

        $html = $this->search($user, 'Zenith');

        $this->assertStringContainsString('Zenith Manufacturing', $html);
        $this->assertStringContainsString('Zenith Contact', $html);
        $this->assertStringContainsString('Zenith Prospect', $html);
        $this->assertStringContainsString('Zenith package', $html);

        // Grouped, with a line of context per result.
        foreach (['Customers', 'Contacts', 'Leads', 'Deals'] as $label) {
            $this->assertStringContainsString($label, $html);
        }
        $this->assertStringContainsString('Manufacturing', $html);
        $this->assertStringContainsString('$4,200', $html);
        $this->assertStringContainsString('Proposal', $html);
        $this->assertStringContainsString('New', $html);
    }

    public function test_it_matches_secondary_columns(): void
    {
        $user = User::factory()->create();
        Customer::factory()->for($user)->create(['company_name' => 'Acme', 'email' => 'billing@quarry.test']);
        Lead::factory()->for($user)->create(['name' => 'Someone', 'company' => 'Quarry Holdings']);

        $html = $this->search($user, 'quarry');

        $this->assertStringContainsString('Acme', $html);
        $this->assertStringContainsString('Someone', $html);
    }

    public function test_it_returns_nothing_for_another_users_customer(): void
    {
        $mine = User::factory()->create();
        $theirs = User::factory()->create();

        $theirCustomer = Customer::factory()->for($theirs)->create(['company_name' => 'Hidden Industries']);
        Contact::factory()->for($theirCustomer)->create(['first_name' => 'Hidden', 'last_name' => 'Person']);
        Lead::factory()->for($theirs)->create(['name' => 'Hidden Lead']);
        Deal::factory()->for($theirs)->for($theirCustomer)->create(['title' => 'Hidden deal']);

        $html = $this->search($mine, 'Hidden');

        $this->assertStringContainsString('No matches for', $html);
        foreach (['Hidden Industries', 'Hidden Person', 'Hidden Lead', 'Hidden deal'] as $leak) {
            $this->assertStringNotContainsString($leak, $html, "leaked: {$leak}");
        }
    }

    public function test_contacts_of_another_users_customer_are_excluded(): void
    {
        $mine = User::factory()->create();
        $theirs = User::factory()->create();

        Contact::factory()->for(Customer::factory()->for($theirs)->create())
            ->create(['first_name' => 'Sharedname', 'last_name' => 'Theirs']);
        Contact::factory()->for(Customer::factory()->for($mine)->create())
            ->create(['first_name' => 'Sharedname', 'last_name' => 'Mine']);

        $html = $this->search($mine, 'Sharedname');

        $this->assertStringContainsString('Sharedname Mine', $html);
        $this->assertStringNotContainsString('Sharedname Theirs', $html);
    }

    public function test_each_type_is_limited_to_five_results(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create(['company_name' => 'Anchor Co']);

        for ($i = 1; $i <= 8; $i++) {
            Customer::factory()->for($user)->create(['company_name' => "Limitco {$i}"]);
            Lead::factory()->for($user)->create(['name' => "Limitlead {$i}"]);
            Deal::factory()->for($user)->for($customer)->create(['title' => "Limitdeal {$i}"]);
            Contact::factory()->for($customer)->create(['first_name' => 'Limitperson', 'last_name' => "N{$i}"]);
        }

        $html = $this->search($user, 'Limit');

        $this->assertSame(5, substr_count($html, 'Limitco '), 'customers');
        $this->assertSame(5, substr_count($html, 'Limitlead '), 'leads');
        $this->assertSame(5, substr_count($html, 'Limitdeal '), 'deals');
        $this->assertSame(5, substr_count($html, 'Limitperson '), 'contacts');
    }

    public function test_a_term_under_two_characters_is_rejected(): void
    {
        $user = User::factory()->create();
        Customer::factory()->for($user)->create(['company_name' => 'Acme']);

        $html = $this->search($user, 'A');

        $this->assertStringContainsString('Type at least two characters', $html);
        $this->assertStringNotContainsString('Acme', $html);
    }

    public function test_like_wildcards_in_the_term_are_matched_literally(): void
    {
        $user = User::factory()->create();
        Customer::factory()->for($user)->create(['company_name' => 'Data%Entry Ltd']);
        // Unescaped, LIKE '%a%e%' would match this too.
        Customer::factory()->for($user)->create(['company_name' => 'Unrelated Ltd']);

        $html = $this->search($user, 'a%e');

        $this->assertStringContainsString('Data%Entry Ltd', $html);
        $this->assertStringNotContainsString('Unrelated Ltd', $html);
    }

    public function test_search_requires_authentication(): void
    {
        $this->get(route('search', ['q' => 'anything']))->assertRedirect(route('login'));
    }

    public function test_a_search_box_is_reachable_at_both_breakpoints(): void
    {
        $html = $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        // One in the desktop header, one in the mobile panel, with distinct
        // ids so the labels and aria-controls stay unambiguous.
        $this->assertSame(2, substr_count($html, 'data-search-input'));
        $this->assertStringContainsString('id="global-search"', $html);
        $this->assertStringContainsString('id="mobile-search"', $html);
        $this->assertStringContainsString('aria-controls="global-search-results"', $html);
        $this->assertStringContainsString('aria-controls="mobile-search-results"', $html);
        $this->assertSame(1, substr_count($html, 'id="global-search-results"'));
        $this->assertSame(1, substr_count($html, 'id="mobile-search-results"'));
    }
}
