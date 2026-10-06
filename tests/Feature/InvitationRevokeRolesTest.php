<?php

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Who may revoke an invitation: its creator, or an owner of its team. One
 * whose creator has left can be revoked only by an owner. Listing and creating
 * stay open to every member and are covered in InvitationManagementTest.
 */
class InvitationRevokeRolesTest extends TestCase
{
    use RefreshDatabase;

    protected Team $teamA;

    protected User $owner;

    protected User $me;

    protected User $teammate;

    protected User $ownerB;

    protected User $memberB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->teamA = Team::factory()->create();
        $this->owner = User::factory()->owner()->for($this->teamA)->create(['created_at' => '2019-01-01 00:00:00']);
        $this->me = User::factory()->for($this->teamA)->create(['created_at' => '2020-01-01 00:00:00']);
        $this->teammate = User::factory()->for($this->teamA)->create(['created_at' => '2021-01-01 00:00:00']);

        $teamB = Team::factory()->create();
        $this->ownerB = User::factory()->owner()->for($teamB)->create();
        $this->memberB = User::factory()->for($teamB)->create();
    }

    /**
     * One pending invitation per kind of creator on team A.
     *
     * @return array<string, Invitation>
     */
    protected function invitations(): array
    {
        return [
            'by me' => Invitation::issue($this->me, 'by me')[0],
            'by teammate' => Invitation::issue($this->teammate, 'by teammate')[0],
            'by owner' => Invitation::issue($this->owner, 'by owner')[0],
            'creator left' => Invitation::factory()->for($this->teamA)->create(['label' => 'creator left', 'created_by' => null]),
        ];
    }

    protected function allows(User $user, Invitation $invitation): bool
    {
        return Gate::forUser($user)->allows('revoke', $invitation);
    }

    protected function revokeButton(Invitation $invitation): string
    {
        return 'action="'.route('team.invitations.destroy', $invitation).'"';
    }

    // ------------------------------------------------------------- the matrix

    public function test_a_member_may_revoke_only_their_own_and_an_owner_any(): void
    {
        $invitations = $this->invitations();

        $expected = [
            'owner' => ['by me' => true, 'by teammate' => true, 'by owner' => true, 'creator left' => true],
            'me' => ['by me' => true, 'by teammate' => false, 'by owner' => false, 'creator left' => false],
            'teammate' => ['by me' => false, 'by teammate' => true, 'by owner' => false, 'creator left' => false],
        ];

        foreach ($expected as $actor => $row) {
            foreach ($row as $kind => $allowed) {
                $this->assertSame($allowed, $this->allows($this->{$actor}, $invitations[$kind]), "{$actor} revoking the invitation {$kind}");
            }
        }
    }

    public function test_a_member_revoking_a_teammates_invitation_is_forbidden(): void
    {
        $invitation = $this->invitations()['by teammate'];

        $this->actingAs($this->me)
            ->delete(route('team.invitations.destroy', $invitation))
            ->assertForbidden();

        $this->assertNull($invitation->fresh()->revoked_at);
    }

    public function test_an_owner_revokes_a_members_invitation(): void
    {
        $invitation = $this->invitations()['by me'];

        $this->actingAs($this->owner)
            ->delete(route('team.invitations.destroy', $invitation))
            ->assertRedirect(route('team.invitations.index'));

        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    public function test_an_owner_revokes_an_invitation_whose_creator_left(): void
    {
        $invitation = $this->invitations()['creator left'];

        $this->actingAs($this->owner)
            ->delete(route('team.invitations.destroy', $invitation))
            ->assertRedirect(route('team.invitations.index'));

        $this->assertNotNull($invitation->fresh()->revoked_at);
    }

    // ------------------------------------------------------------ other team

    public function test_another_teams_owner_and_member_are_denied_every_invitation(): void
    {
        foreach ($this->invitations() as $kind => $invitation) {
            $this->assertFalse($this->allows($this->ownerB, $invitation), "team B owner revoking the invitation {$kind}");
            $this->assertFalse($this->allows($this->memberB, $invitation), "team B member revoking the invitation {$kind}");
        }

        $invitation = Invitation::issue($this->me, 'by me')[0];

        $this->actingAs($this->ownerB)
            ->delete(route('team.invitations.destroy', $invitation))
            ->assertForbidden();

        $this->assertNull($invitation->fresh()->revoked_at);
    }

    // --------------------------------------------------------- not usable

    public function test_an_unusable_invitation_is_denied_to_the_owner_and_to_its_creator(): void
    {
        foreach (['used', 'expired', 'revoked'] as $state) {
            foreach (['owner', 'me'] as $creator) {
                $invitation = Invitation::factory()->for($this->teamA)->{$state}()->create(['created_by' => $this->{$creator}->id]);

                $this->assertFalse($this->allows($this->owner, $invitation), "{$state}, made by {$creator}: the owner");
                $this->assertFalse($this->allows($this->{$creator}, $invitation), "{$state}, made by {$creator}: its creator");
            }
        }
    }

    // ------------------------------------------------------------ the button

    public function test_the_revoke_button_follows_the_policy(): void
    {
        $invitations = $this->invitations();
        $used = Invitation::factory()->for($this->teamA)->used()->create(['label' => 'used', 'created_by' => $this->owner->id]);

        $shown = [
            'owner' => ['by me', 'by teammate', 'by owner', 'creator left'],
            'me' => ['by me'],
            'teammate' => ['by teammate'],
        ];

        foreach ($shown as $actor => $kinds) {
            $html = $this->actingAs($this->{$actor})->get(route('team.invitations.index'))->assertOk()->getContent();

            foreach ($invitations as $kind => $invitation) {
                if (in_array($kind, $kinds, true)) {
                    $this->assertStringContainsString($this->revokeButton($invitation), $html, "{$actor} should see Revoke on the invitation {$kind}");
                } else {
                    $this->assertStringNotContainsString($this->revokeButton($invitation), $html, "{$actor} should not see Revoke on the invitation {$kind}");
                }
            }

            $this->assertStringNotContainsString($this->revokeButton($used), $html, "{$actor} should not see Revoke on a used invitation");
        }
    }

    // ------------------------------------------------------------- succession

    public function test_a_successor_has_owner_rights_on_their_next_request(): void
    {
        $other = User::factory()->for($this->teamA)->create(['created_at' => '2022-01-01 00:00:00']);
        $invitation = Invitation::issue($other, 'by another member')[0];

        $this->actingAs($this->owner)
            ->delete('/profile', ['password' => 'password'])
            ->assertRedirect('/');
        $this->assertGuest();

        // A real login, so the session loads the successor's row as it is now,
        // not a model held from before the promotion.
        $this->post('/login', ['email' => $this->me->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->delete(route('team.invitations.destroy', $invitation))
            ->assertRedirect(route('team.invitations.index'));

        $this->assertNotNull($invitation->fresh()->revoked_at);
    }
}
