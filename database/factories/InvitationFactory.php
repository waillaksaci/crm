<?php

namespace Database\Factories;

use App\Models\Invitation;
use App\Models\Team;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factories build models unguarded, so team_id can be named here although it
 * is not mass-assignable. Tests choose the team and the creator through the
 * relations: ->for($team) and ->for($user, 'creator'). The raw token is not
 * recoverable from a factory row; tests that need one use Invitation::issue().
 *
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'team_id' => Team::factory(),
            'created_by' => null,
            'label' => null,
            'token_hash' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addDays(max(1, (int) config('invitations.ttl_days'))),
        ];
    }

    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => now()->subHour(),
        ]);
    }

    public function revoked(): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_at' => now()->subHour(),
        ]);
    }

    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subHour(),
        ]);
    }
}
