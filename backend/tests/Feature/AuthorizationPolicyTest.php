<?php

namespace Tests\Feature;

use App\Models\TaskRun;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class AuthorizationPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function makeRun(?User $owner): TaskRun
    {
        $attributes = [
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
        ];

        return $owner === null
            ? TaskRun::create($attributes)
            : $owner->taskRuns()->create($attributes);
    }

    public function test_owner_can_view_their_task_run(): void
    {
        $owner = User::factory()->create();

        $this->assertTrue(Gate::forUser($owner)->allows('view', $this->makeRun($owner)));
    }

    public function test_another_user_gets_a_not_found_denial(): void
    {
        $run = $this->makeRun(User::factory()->create());

        $response = Gate::forUser(User::factory()->create())->inspect('view', $run);

        $this->assertTrue($response->denied());
        $this->assertSame(404, $response->status());
    }

    public function test_ownerless_run_is_hidden_from_every_user_including_admin(): void
    {
        $run = $this->makeRun(null);

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $response = Gate::forUser($user)->inspect('view', $run);

            $this->assertTrue($response->denied());
            $this->assertSame(404, $response->status());
        }
    }

    public function test_admin_does_not_bypass_the_ownership_rule(): void
    {
        $run = $this->makeRun(User::factory()->create());
        $admin = User::factory()->admin()->create();

        $response = Gate::forUser($admin)->inspect('view', $run);

        $this->assertTrue($response->denied());
        $this->assertSame(404, $response->status());
    }

    public function test_admin_still_owns_and_can_view_their_own_task_run(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertTrue(Gate::forUser($admin)->allows('view', $this->makeRun($admin)));
    }

    public function test_any_authenticated_user_may_create_a_task(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->create())->allows('create', TaskRun::class));
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('create', TaskRun::class));
    }

    public function test_access_admin_gate_distinguishes_roles(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->admin()->create())->allows('access-admin'));
        $this->assertFalse(Gate::forUser(User::factory()->create())->allows('access-admin'));
    }

    public function test_admin_has_no_global_gate_bypass(): void
    {
        $admin = User::factory()->admin()->create();

        // An ability nobody defined must be denied even for an admin, which
        // would not hold if a Gate::before() granting everything existed.
        $this->assertFalse(Gate::forUser($admin)->allows('some-undefined-ability'));
        $this->assertFalse(Gate::forUser($admin)->allows('view', $this->makeRun(User::factory()->create())));
    }
}
