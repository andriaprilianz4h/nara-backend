<?php

namespace Tests\Feature;

use App\Domains\Tenancy\SchoolContext;
use App\Models\School;
use App\Models\User;
use Tests\TestCase;

final class UserPolicyTest extends TestCase
{
    public function test_only_active_owner_in_current_school_can_view(): void
    {
        app(SchoolContext::class)->within((new School)->newFromBuilder(['school_id' => 1]), function (): void {
            $user = (new User)->newFromBuilder(['user_id' => 101, 'school_id' => 1, 'is_active' => true, 'state' => 'ACTIVE']);
            $this->assertTrue($user->can('view', $user));
            $other = clone $user;
            $other->user_id = 102;
            $this->assertFalse($user->can('view', $other));
            $this->assertFalse($user->can('update', $user));
            $user->state = 'SUSPENDED';
            $this->assertFalse($user->can('view', $user));
        });
    }
}
