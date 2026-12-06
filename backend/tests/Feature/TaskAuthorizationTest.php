<?php

namespace Tests\Feature;

use App\Http\Middleware\AuthenticateJwt;
use App\Jobs\RunEchoTask;
use App\Models\TaskRun;
use App\Models\User;
use App\Services\PythonServiceClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Mockery;
use Tests\Concerns\AuthenticatesWithJwt;
use Tests\TestCase;

/**
 * Authentication, ownership, data isolation and rate limiting of the task
 * endpoints (#24).
 */
class TaskAuthorizationTest extends TestCase
{
    use AuthenticatesWithJwt;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->configureJwt();
    }

    private function runOf(?User $owner, array $extra = []): TaskRun
    {
        $attributes = array_merge([
            'status' => TaskRun::STATUS_SUCCEEDED,
            'payload' => ['message' => 'secret payload'],
            'result' => ['message' => 'secret result'],
        ], $extra);

        return $owner === null
            ? TaskRun::create($attributes)
            : $owner->taskRuns()->create($attributes);
    }

    // --- Authentication -------------------------------------------------

    public function test_guest_cannot_create_a_task_or_queue_a_job(): void
    {
        Queue::fake();

        $this->postJson('/api/tasks', ['message' => 'Hello'])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertHeader('WWW-Authenticate', 'Bearer');

        $this->assertDatabaseCount('task_runs', 0);
        Queue::assertNothingPushed();
    }

    public function test_guest_gets_401_before_validation(): void
    {
        $this->postJson('/api/tasks', [])
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_guest_cannot_read_a_task(): void
    {
        $run = $this->runOf(User::factory()->create());

        $this->getJson("/api/tasks/{$run->id}")
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertHeader('WWW-Authenticate', 'Bearer');
    }

    public function test_invalid_token_is_rejected_on_both_endpoints(): void
    {
        $headers = ['Authorization' => 'Bearer not.a.jwt'];
        $run = $this->runOf(User::factory()->create());

        $this->postJson('/api/tasks', ['message' => 'Hello'], $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_token');

        $this->getJson("/api/tasks/{$run->id}", $headers)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_token');

        $this->assertDatabaseCount('task_runs', 1);
    }

    public function test_guest_cannot_tell_existing_ids_from_unknown_ones(): void
    {
        // Authentication must run before route-model binding, otherwise an
        // unknown UUID would answer 404 while an existing one answers 401
        // (an existence oracle).
        $run = $this->runOf(User::factory()->create());

        $responses = collect([$run->id, (string) Str::uuid(), 'not-a-uuid'])
            ->map(fn (string $id) => $this->getJson("/api/tasks/{$id}"));

        $responses->each->assertUnauthorized();
        $this->assertCount(1, $responses->map(fn ($r) => $r->getContent())->unique());
    }

    // --- Ownership ------------------------------------------------------

    public function test_task_owner_is_the_authenticated_user_not_the_request_body(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $victim = User::factory()->create();

        $response = $this->postJson('/api/tasks', [
            'message' => 'Hello',
            'user_id' => $victim->id,
        ], $this->bearer($user))->assertStatus(202);

        $this->assertSame($user->id, TaskRun::findOrFail($response->json('data.id'))->user_id);
        $this->assertSame(0, $victim->taskRuns()->count());
    }

    public function test_admin_creates_tasks_owned_by_themselves(): void
    {
        Queue::fake();

        $admin = User::factory()->admin()->create();

        $response = $this->postJson('/api/tasks', ['message' => 'Hello'], $this->bearer($admin))
            ->assertStatus(202);

        $this->assertSame($admin->id, TaskRun::findOrFail($response->json('data.id'))->user_id);
    }

    public function test_owner_reads_status_and_result_of_their_own_task(): void
    {
        $owner = User::factory()->create();
        $run = $this->runOf($owner);

        $this->getJson("/api/tasks/{$run->id}", $this->bearer($owner))
            ->assertOk()
            ->assertJsonPath('data.id', $run->id)
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.result.message', 'secret result');
    }

    public function test_task_response_does_not_expose_owner_or_payload(): void
    {
        $owner = User::factory()->create();
        $run = $this->runOf($owner);

        $response = $this->getJson("/api/tasks/{$run->id}", $this->bearer($owner))->assertOk();

        $this->assertEqualsCanonicalizing(
            ['id', 'status', 'result', 'error', 'attempts', 'created_at', 'updated_at', 'started_at', 'finished_at'],
            array_keys($response->json('data'))
        );
        $this->assertStringNotContainsString('secret payload', $response->getContent());
    }

    // --- Isolation ------------------------------------------------------

    public function test_another_users_task_is_indistinguishable_from_an_unknown_one(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $run = $this->runOf($owner);

        $foreign = $this->getJson("/api/tasks/{$run->id}", $this->bearer($intruder));
        $unknown = $this->getJson('/api/tasks/'.(string) Str::uuid(), $this->bearer($intruder));

        $foreign->assertNotFound()->assertJsonPath('error.code', 'not_found');
        $this->assertSame($unknown->getContent(), $foreign->getContent());
        $this->assertStringNotContainsString('secret', $foreign->getContent());
    }

    public function test_users_only_see_their_own_tasks(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $aliceRun = $this->runOf($alice);
        $bobRun = $this->runOf($bob);

        $this->getJson("/api/tasks/{$aliceRun->id}", $this->bearer($alice))->assertOk();
        $this->getJson("/api/tasks/{$bobRun->id}", $this->bearer($bob))->assertOk();
        $this->getJson("/api/tasks/{$bobRun->id}", $this->bearer($alice))->assertNotFound();
        $this->getJson("/api/tasks/{$aliceRun->id}", $this->bearer($bob))->assertNotFound();
    }

    public function test_changing_the_uuid_does_not_give_access_to_other_tasks(): void
    {
        $alice = User::factory()->create();
        $bob = User::factory()->create();
        $bobRuns = collect(range(1, 3))->map(fn () => $this->runOf($bob));
        $aliceHeaders = $this->bearer($alice);

        $bobRuns->each(fn (TaskRun $run) => $this->getJson("/api/tasks/{$run->id}", $aliceHeaders)->assertNotFound());

        // Case / format variants of a valid id must not leak either.
        $id = $bobRuns->first()->id;
        $this->getJson('/api/tasks/'.strtoupper($id), $aliceHeaders)->assertNotFound();
        $this->getJson('/api/tasks/'.str_replace('-', '', $id), $aliceHeaders)->assertNotFound();
    }

    public function test_historical_task_without_owner_is_hidden_from_users_and_admins(): void
    {
        $run = $this->runOf(null);

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $this->getJson("/api/tasks/{$run->id}", $this->bearer($user))
                ->assertNotFound()
                ->assertJsonPath('error.code', 'not_found');
        }

        $this->assertDatabaseHas('task_runs', ['id' => $run->id, 'user_id' => null]);
    }

    public function test_admin_cannot_read_another_users_task(): void
    {
        $run = $this->runOf(User::factory()->create());

        $this->getJson("/api/tasks/{$run->id}", $this->bearer(User::factory()->admin()->create()))
            ->assertNotFound();
    }

    // --- Admin gate (403) -----------------------------------------------

    public function test_admin_gate_returns_403_for_a_standard_user_and_200_for_an_admin(): void
    {
        Route::middleware([AuthenticateJwt::class, 'can:access-admin'])
            ->get('/api/_test/admin-only', fn () => response()->json(['data' => ['ok' => true]]));

        $this->getJson('/api/_test/admin-only')
            ->assertUnauthorized();

        $this->getJson('/api/_test/admin-only', $this->bearer(User::factory()->create()))
            ->assertForbidden()
            ->assertExactJson(['error' => [
                'code' => 'forbidden',
                'message' => 'Access is forbidden.',
            ]]);

        $this->getJson('/api/_test/admin-only', $this->bearer(User::factory()->admin()->create()))
            ->assertOk();
    }

    // --- Rate limiting --------------------------------------------------

    public function test_default_task_creation_limit_is_ten_per_minute(): void
    {
        $this->assertSame(10, config('security.rate_limits.tasks_create.attempts'));
        $this->assertSame(60, config('security.rate_limits.tasks_create.decay_seconds'));
    }

    public function test_task_creation_is_rate_limited_per_user(): void
    {
        Queue::fake();
        config(['security.rate_limits.tasks_create.attempts' => 2]);

        $first = User::factory()->create();
        $second = User::factory()->create();
        $firstHeaders = $this->bearer($first);

        $this->postJson('/api/tasks', ['message' => 'a'], $firstHeaders)->assertStatus(202);
        $this->postJson('/api/tasks', ['message' => 'b'], $firstHeaders)->assertStatus(202);

        $limited = $this->postJson('/api/tasks', ['message' => 'c'], $firstHeaders);
        $limited->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After');
        $this->assertGreaterThan(0, (int) $limited->headers->get('Retry-After'));

        // The over-limit request created neither a row nor a job.
        $this->assertSame(2, $first->taskRuns()->count());
        Queue::assertPushed(RunEchoTask::class, 2);

        // A different user has their own budget (the key is the user, not the IP).
        $this->postJson('/api/tasks', ['message' => 'd'], $this->bearer($second))->assertStatus(202);
    }

    public function test_reading_a_task_is_not_counted_against_the_creation_limit(): void
    {
        config(['security.rate_limits.tasks_create.attempts' => 1]);

        $owner = User::factory()->create();
        $run = $this->runOf($owner);
        $headers = $this->bearer($owner);

        foreach (range(1, 3) as $_) {
            $this->getJson("/api/tasks/{$run->id}", $headers)->assertOk();
        }
    }

    public function test_reading_tasks_uses_the_general_authenticated_limit(): void
    {
        config(['security.rate_limits.authenticated.attempts' => 2]);

        $owner = User::factory()->create();
        $run = $this->runOf($owner);
        $headers = $this->bearer($owner);

        $this->getJson("/api/tasks/{$run->id}", $headers)->assertOk();
        $this->getJson("/api/tasks/{$run->id}", $headers)->assertOk();
        $this->getJson("/api/tasks/{$run->id}", $headers)
            ->assertStatus(429)
            ->assertJsonPath('error.code', 'too_many_requests')
            ->assertHeader('Retry-After');
    }

    // --- Queue and Python service keep working --------------------------

    public function test_queued_job_of_an_owned_task_runs_and_the_owner_reads_the_result(): void
    {
        Queue::fake();

        $owner = User::factory()->create();
        $headers = $this->bearer($owner);

        $id = $this->postJson('/api/tasks', ['message' => 'Hello'], $headers)
            ->assertStatus(202)
            ->json('data.id');

        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldReceive('echo')->once()->with('Hello')->andReturn('Hello');

        (new RunEchoTask($id))->handle($client);

        $this->getJson("/api/tasks/{$id}", $headers)
            ->assertOk()
            ->assertJsonPath('data.status', 'succeeded')
            ->assertJsonPath('data.result.message', 'Hello');

        $this->assertSame($owner->id, TaskRun::findOrFail($id)->user_id);
    }

    public function test_job_still_processes_a_historical_task_without_owner(): void
    {
        $run = $this->runOf(null, [
            'status' => TaskRun::STATUS_QUEUED,
            'payload' => ['message' => 'Hello'],
            'result' => null,
        ]);

        $client = Mockery::mock(PythonServiceClient::class);
        $client->shouldReceive('echo')->once()->with('Hello')->andReturn('Hello');

        (new RunEchoTask($run->id))->handle($client);

        $run->refresh();
        $this->assertSame(TaskRun::STATUS_SUCCEEDED, $run->status);
        $this->assertNull($run->user_id);
    }
}
