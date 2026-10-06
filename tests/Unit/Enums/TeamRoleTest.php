<?php

namespace Tests\Unit\Enums;

use App\Enums\TeamRole;
use PHPUnit\Framework\TestCase;

class TeamRoleTest extends TestCase
{
    public function test_there_are_exactly_two_roles_owner_and_member(): void
    {
        $this->assertSame(
            ['owner', 'member'],
            array_map(fn (TeamRole $role) => $role->value, TeamRole::cases()),
        );
    }

    public function test_each_role_has_a_plain_english_label(): void
    {
        $this->assertSame('Owner', TeamRole::Owner->label());
        $this->assertSame('Member', TeamRole::Member->label());
    }

    public function test_only_the_owner_role_is_the_owner(): void
    {
        $this->assertTrue(TeamRole::Owner->isOwner());
        $this->assertFalse(TeamRole::Member->isOwner());
    }
}
