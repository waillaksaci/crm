<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\Deal;
use App\Models\Lead;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class CsvExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    /**
     * Parse the streamed body back into rows, so assertions are about the CSV
     * as a reader would see it rather than about the raw string.
     *
     * @return array<int, array<int, string>>
     */
    private function rows(TestResponse $response): array
    {
        $body = ltrim($response->streamedContent(), "\xEF\xBB\xBF");

        $handle = fopen('php://memory', 'r+');
        fwrite($handle, $body);
        rewind($handle);

        $rows = [];

        while (($row = fgetcsv($handle)) !== false) {
            $rows[] = $row;
        }

        fclose($handle);

        return $rows;
    }

    public function test_it_returns_a_streamed_csv_response(): void
    {
        Customer::factory()->for($this->user)->create();

        $response = $this->actingAs($this->user)->get(route('customers.export'));

        $response->assertOk();
        $this->assertInstanceOf(StreamedResponse::class, $response->baseResponse);
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment;', $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString(
            'customers-'.now()->format('Y-m-d').'.csv',
            $response->headers->get('Content-Disposition')
        );
    }

    public function test_it_exports_only_the_authenticated_users_records(): void
    {
        Customer::factory()->for($this->user)->create(['company_name' => 'Mine Ltd']);

        $other = User::factory()->create();
        Customer::factory()->for($other)->create(['company_name' => 'Theirs Ltd']);

        $body = $this->actingAs($this->user)->get(route('customers.export'))->streamedContent();

        $this->assertStringContainsString('Mine Ltd', $body);
        $this->assertStringNotContainsString('Theirs Ltd', $body);
    }

    public function test_leads_and_deals_are_also_scoped_to_the_user(): void
    {
        $other = User::factory()->create();
        $otherCustomer = Customer::factory()->for($other)->create();

        Lead::factory()->for($this->user)->create(['name' => 'My Lead']);
        Lead::factory()->for($other)->create(['name' => 'Their Lead']);

        $mine = Customer::factory()->for($this->user)->create();
        Deal::factory()->for($this->user)->for($mine)->create(['title' => 'My Deal']);
        Deal::factory()->for($other)->for($otherCustomer)->create(['title' => 'Their Deal']);

        $leads = $this->actingAs($this->user)->get(route('leads.export'))->streamedContent();
        $deals = $this->actingAs($this->user)->get(route('deals.export'))->streamedContent();

        $this->assertStringContainsString('My Lead', $leads);
        $this->assertStringNotContainsString('Their Lead', $leads);
        $this->assertStringContainsString('My Deal', $deals);
        $this->assertStringNotContainsString('Their Deal', $deals);
    }

    public function test_a_value_containing_a_comma_survives_the_round_trip(): void
    {
        // Seeded company names look like this, which is why escaping matters.
        Customer::factory()->for($this->user)->create([
            'company_name' => 'Hirthe, Ryan and Lesch',
            'industry' => 'Wholesale, Retail',
        ]);

        $rows = $this->rows($this->actingAs($this->user)->get(route('customers.export')));

        $this->assertSame('Hirthe, Ryan and Lesch', $rows[1][0]);
        $this->assertSame('Wholesale, Retail', $rows[1][3]);
    }

    public function test_quotes_and_newlines_survive_the_round_trip(): void
    {
        Customer::factory()->for($this->user)->create([
            'company_name' => 'The "Big" Co',
            'industry' => "Two\nLines",
        ]);

        $rows = $this->rows($this->actingAs($this->user)->get(route('customers.export')));

        $this->assertSame('The "Big" Co', $rows[1][0]);
        $this->assertSame("Two\nLines", $rows[1][3]);
    }

    public function test_it_respects_the_current_filters(): void
    {
        $reachable = Customer::factory()->for($this->user)
            ->create(['company_name' => 'Reachable Ltd', 'email' => 'a@b.test', 'phone' => '123']);
        Contact::factory()->for($reachable)->create();

        Customer::factory()->for($this->user)
            ->create(['company_name' => 'Unreachable Ltd', 'email' => null, 'phone' => null]);

        $filtered = $this->actingAs($this->user)
            ->get(route('customers.export', ['filter' => 'unreachable']))
            ->streamedContent();

        $this->assertStringContainsString('Unreachable Ltd', $filtered);
        $this->assertStringNotContainsString('Reachable Ltd', $filtered);

        // Unfiltered still exports everything.
        $all = $this->actingAs($this->user)->get(route('customers.export'))->streamedContent();
        $this->assertStringContainsString('Reachable Ltd', $all);
        $this->assertStringContainsString('Unreachable Ltd', $all);
    }

    public function test_deal_filters_are_respected(): void
    {
        $customer = Customer::factory()->for($this->user)->create();

        Deal::factory()->for($this->user)->for($customer)
            ->create(['title' => 'Dated deal', 'stage' => 'proposal', 'expected_close_date' => now()->addMonth()]);
        Deal::factory()->for($this->user)->for($customer)
            ->create(['title' => 'Undated deal', 'stage' => 'proposal', 'expected_close_date' => null]);

        $body = $this->actingAs($this->user)
            ->get(route('deals.export', ['filter' => 'without_close_date']))
            ->streamedContent();

        $this->assertStringContainsString('Undated deal', $body);
        $this->assertStringNotContainsString('Dated deal', $body);
    }

    public function test_the_columns_are_the_ones_asked_for(): void
    {
        Customer::factory()->for($this->user)->create();
        Lead::factory()->for($this->user)->create();
        $customer = Customer::factory()->for($this->user)->create();
        Deal::factory()->for($this->user)->for($customer)->create();

        $this->actingAs($this->user);

        $this->assertSame(
            ['Company name', 'Email', 'Phone', 'Industry', 'Status', 'Contacts', 'Deals', 'Created'],
            $this->rows($this->get(route('customers.export')))[0]
        );
        $this->assertSame(
            ['Name', 'Company', 'Email', 'Phone', 'Source', 'Status', 'Created', 'Converted'],
            $this->rows($this->get(route('leads.export')))[0]
        );
        $this->assertSame(
            ['Title', 'Customer', 'Value', 'Stage', 'Expected close date', 'Created'],
            $this->rows($this->get(route('deals.export')))[0]
        );
    }

    public function test_export_requires_authentication(): void
    {
        $this->get(route('customers.export'))->assertRedirect(route('login'));
    }

    public function test_the_list_pages_link_to_the_export_carrying_their_filters(): void
    {
        Customer::factory()->for($this->user)->create();

        $html = $this->actingAs($this->user)
            ->get(route('customers.index', ['filter' => 'unreachable']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Export CSV', $html);
        $this->assertStringContainsString('filter=unreachable', $html);
    }

    /**
     * The whole point of the feature: memory must not track row count.
     *
     * Asserted as a ratio rather than an absolute figure, since the baseline
     * differs by machine. Building the set in memory instead of streaming
     * would make the larger export roughly twenty times the smaller one.
     */
    public function test_memory_does_not_grow_with_the_number_of_rows(): void
    {
        DB::connection()->disableQueryLog();
        $this->actingAs($this->user);

        $measure = function (int $rows): int {
            Customer::query()->delete();

            // Inserted directly: hydrating factories would dwarf what is
            // being measured.
            foreach (array_chunk(range(1, $rows), 2000) as $batch) {
                DB::table('customers')->insert(array_map(fn ($i) => [
                    'user_id' => $this->user->id,
                    'team_id' => $this->user->team_id,
                    'company_name' => "Hirthe, Ryan and Lesch {$i}",
                    'status' => 'active',
                    'created_at' => now(),
                    'updated_at' => now(),
                ], $batch));
            }

            $response = $this->get(route('customers.export'))->baseResponse;

            gc_collect_cycles();
            memory_reset_peak_usage();
            $before = memory_get_usage();

            // Discard each 8KB rather than buffering the whole body, so the
            // output is not what gets measured.
            ob_start(fn ($chunk) => '', 8192);
            $response->sendContent();
            ob_end_clean();

            return memory_get_peak_usage() - $before;
        };

        $small = $measure(500);
        $large = $measure(10000);

        $this->assertLessThan(
            $small * 2,
            $large,
            sprintf('20x the rows allocated %.2fMB against %.2fMB: the export is not streaming',
                $large / 1048576, $small / 1048576)
        );
    }
}
