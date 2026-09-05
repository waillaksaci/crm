<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OverdueNotificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The header bell reads through a container-scoped aggregate, so this
     * guards that the count and list belong to the viewer and not to whoever
     * resolved it first.
     */
    public function test_the_bell_only_counts_the_authenticated_users_overdue_follow_ups(): void
    {
        $owner = User::factory()->create();
        $ownerCustomer = Customer::factory()->for($owner)->create();
        Activity::factory()
            ->for($owner)
            ->for($ownerCustomer, 'subject')
            ->overdue()
            ->create(['body' => 'Owner chases the signed order form']);

        $other = User::factory()->create();
        $otherCustomer = Customer::factory()->for($other)->create();
        Activity::factory()
            ->count(3)
            ->for($other)
            ->for($otherCustomer, 'subject')
            ->overdue()
            ->create(['body' => 'Someone elses overdue follow-up']);

        // Control: the owner does see their own, so a blank bell below means
        // scoping rather than a bell that never renders anything.
        $ownerView = $this->actingAs($owner)->get(route('customers.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('data-overdue-badge', $ownerView);
        $this->assertStringContainsString('Owner chases the signed order form', $ownerView);
        $this->assertStringNotContainsString('Someone elses overdue follow-up', $ownerView);

        // A different user sees no badge and an empty list, despite three
        // overdue follow-ups existing in the table.
        $this->app->forgetScopedInstances();

        $otherUser = User::factory()->create();
        $strangerView = $this->actingAs($otherUser)->get(route('customers.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('data-overdue-badge', $strangerView);
        $this->assertStringNotContainsString('Owner chases the signed order form', $strangerView);
        $this->assertStringNotContainsString('Someone elses overdue follow-up', $strangerView);
        $this->assertStringContainsString('Nothing overdue.', $strangerView);
    }
}
