<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Grammars\SQLiteGrammar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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

    public function test_deleting_the_primary_contact_promotes_the_oldest_remaining_contact(): void
    {
        $user = User::factory()->create();
        $customer = Customer::factory()->for($user)->create();
        $primary = Contact::factory()->for($customer)->create(['is_primary' => true]);
        $oldest = Contact::factory()->for($customer)->create();
        Contact::factory()->for($customer)->create();

        $this->actingAs($user)->delete(route('contacts.destroy', $primary))
            ->assertRedirect(route('customers.show', $customer));

        $this->assertSame([$oldest->id], $this->primaryIds($customer));
    }

    public function test_deleting_a_non_primary_contact_leaves_the_primary_alone(): void
    {
        $customer = Customer::factory()->for(User::factory())->create();
        $primary = Contact::factory()->for($customer)->create(['is_primary' => true]);
        $other = Contact::factory()->for($customer)->create();

        $other->delete();

        $this->assertSame([$primary->id], $this->primaryIds($customer));
    }

    public function test_demoting_the_primary_contact_promotes_another(): void
    {
        $customer = Customer::factory()->for(User::factory())->create();
        $primary = Contact::factory()->for($customer)->create(['is_primary' => true]);
        $other = Contact::factory()->for($customer)->create();

        $primary->update(['is_primary' => false]);

        $this->assertSame([$other->id], $this->primaryIds($customer));
    }

    public function test_demoting_a_customers_only_contact_keeps_it_primary(): void
    {
        $customer = Customer::factory()->for(User::factory())->create();
        $only = Contact::factory()->for($customer)->create(['is_primary' => true]);

        $only->update(['is_primary' => false]);

        $this->assertSame([$only->id], $this->primaryIds($customer));
        $this->assertTrue($only->is_primary, 'the in-memory model disagrees with the database');
    }

    public function test_making_a_contact_primary_locks_the_customers_contacts_inside_the_transaction(): void
    {
        $customer = Customer::factory()->for(User::factory())->create();
        Contact::factory()->for($customer)->create(['is_primary' => true]);
        $contact = Contact::factory()->for($customer)->create();

        // SQLite has no row locks and compiles lockForUpdate() to nothing, so
        // the race itself cannot be reproduced here. What can be checked is
        // that the lock is requested, and from inside a transaction, which is
        // what makes MySQL serialise two concurrent promotions.
        $connection = DB::connection();
        $baseLevel = $connection->transactionLevel();

        // The spy extends SQLiteGrammar because SQLite compiles the lock to
        // nothing, so compileLock() is the only place the request shows up. On
        // any other driver the grammar emits FOR UPDATE itself, and swapping in
        // an SQLite grammar would make the connection emit SQLite-quoted SQL,
        // so there the queries are read from a listener instead.
        if ($connection->getDriverName() === 'sqlite') {
            $original = $connection->getQueryGrammar();
            $spy = new class($connection) extends SQLiteGrammar
            {
                /** @var array<int, array{table: string, level: int}> */
                public array $locks = [];

                protected function compileLock(Builder $query, $value)
                {
                    $this->locks[] = ['table' => $query->from, 'level' => $this->connection->transactionLevel()];

                    return parent::compileLock($query, $value);
                }
            };

            $connection->setQueryGrammar($spy);

            try {
                $contact->makePrimary();
            } finally {
                $connection->setQueryGrammar($original);
            }

            $contactLocks = array_filter($spy->locks, fn (array $lock) => $lock['table'] === 'contacts');
            $lockLevels = array_column($contactLocks, 'level');
        } else {
            // A listener cannot be removed from the connection, so the flag
            // stops it recording once the action is done.
            $recording = true;
            $lockLevels = [];
            $contactsTable = $connection->getQueryGrammar()->wrapTable('contacts');

            DB::listen(function ($query) use (&$recording, &$lockLevels, $contactsTable) {
                if ($recording
                    && str_starts_with(strtolower($query->sql), 'select')
                    && str_contains($query->sql, $contactsTable)
                    && str_contains(strtolower($query->sql), 'for update')) {
                    $lockLevels[] = $query->connection->transactionLevel();
                }
            });

            try {
                $contact->makePrimary();
            } finally {
                $recording = false;
            }
        }

        $this->assertNotEmpty($lockLevels, 'the contacts were not locked');
        $this->assertGreaterThan($baseLevel, min($lockLevels), 'the lock was taken outside the transaction');
        $this->assertSame([$contact->id], $this->primaryIds($customer));
    }

    /**
     * @return array<int, int>
     */
    private function primaryIds(Customer $customer): array
    {
        return $customer->contacts()->where('is_primary', true)->orderBy('id')->pluck('id')->all();
    }
}
