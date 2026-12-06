<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Middleware\AuthenticateJwt;
use App\Models\User;
use App\Services\Auth\AuthSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class MeApiTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = '/api/auth/me';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'security.jwt.secret' => str_repeat('ab', 32),
            'security.jwt.access_ttl_seconds' => 900,
            'security.session.ttl_seconds' => 604800,
        ]);

        $this->travelTo(now()->startOfSecond());
    }

    private function issueForMe(?User $user = null): array
    {
        $user ??= User::factory()->create();

        return app(AuthSessionService::class)->create($user);
    }

    public function test_authenticated_user_receives_safe_profile(): void
    {
        $user = User::factory()->create();

        $issued = $this->issueForMe($user);

        $response = $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ]);

        $response->assertOk()
            ->assertExactJson([
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'role' => 'user',
                        'two_factor_enabled' => false,
                    ],
                ],
            ])
            ->assertCookieMissing('mealmind_refresh');

        $this->assertStringContainsString(
            'no-store',
            $response->headers->get('Cache-Control')
        );
    }

    public function test_guest_receives_json_401(): void
    {
        $this->get(self::ENDPOINT, [
            'Accept' => 'text/html',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated')
            ->assertHeader('WWW-Authenticate', 'Bearer');
    }

    public function test_previous_request_does_not_authenticate_next_request(): void
    {
        $issued = $this->issueForMe();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertOk();

        $this->getJson(self::ENDPOINT)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_web_guard_does_not_grant_api_access(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'web');

        $this->getJson(self::ENDPOINT)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_token_from_query_string_is_not_accepted(): void
    {
        $issued = $this->issueForMe();

        $query = http_build_query([
            'access_token' => $issued['access_token'],
        ]);

        $this->getJson(self::ENDPOINT.'?'.$query)
            ->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_invalid_access_token_is_rejected(): void
    {
        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer invalid-token',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_token')
            ->assertHeader(
                'WWW-Authenticate',
                'Bearer error="invalid_token"'
            );
    }

    public function test_wrong_authorization_scheme_is_rejected(): void
    {
        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Basic invalid-credentials',
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'invalid_token');
    }

    public function test_expired_access_token_is_rejected(): void
    {
        $issued = $this->issueForMe();

        $this->travel(15)->minutes();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'token_expired');
    }

    public function test_revoked_session_is_rejected(): void
    {
        $issued = $this->issueForMe();

        $issued['session']->forceFill([
            'revoked_at' => now(),
            'revocation_reason' => 'logout',
        ])->save();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');
    }

    public function test_changed_auth_version_is_rejected(): void
    {
        $user = User::factory()->create();

        $issued = $this->issueForMe($user);

        $user->forceFill([
            'auth_version' => $user->auth_version + 1,
        ])->save();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');
    }

    public function test_expired_database_session_is_rejected(): void
    {
        $issued = $this->issueForMe();

        $issued['session']->forceFill([
            'expires_at' => now()->addSecond(),
        ])->save();

        $this->travel(1)->seconds();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_expired');
    }

    public function test_current_database_role_is_returned(): void
    {
        $user = User::factory()->admin()->create();

        $issued = $this->issueForMe($user);

        $user->forceFill([
            'role' => UserRole::User,
        ])->save();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertOk()
            ->assertJsonPath('data.user.role', 'user');
    }

    public function test_deleted_user_cannot_access_api(): void
    {
        $user = User::factory()->create();

        $issued = $this->issueForMe($user);

        $user->delete();

        $this->getJson(self::ENDPOINT, [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertUnauthorized()
            ->assertJsonPath('error.code', 'session_revoked');
    }

    public function test_jwt_authentication_integrates_with_laravel_gates(): void
    {
        $user = User::factory()->admin()->create();

        $issued = $this->issueForMe($user);

        Gate::define(
            'test-admin-access',
            fn (User $authenticatedUser): bool => $authenticatedUser->isAdmin()
        );

        Route::get('/api/_test/jwt-context', function () {
            return response()->json([
                'auth_id' => Auth::id(),
                'request_user_id' => request()->user()->id,
                'session_id' => request()->attributes
                    ->get('mealmind.auth_session')->id,
                'gate_allowed' => Gate::allows('test-admin-access'),
            ]);
        })->middleware(AuthenticateJwt::class);

        $this->getJson('/api/_test/jwt-context', [
            'Authorization' => 'Bearer '.$issued['access_token'],
        ])->assertOk()
            ->assertExactJson([
                'auth_id' => $user->id,
                'request_user_id' => $user->id,
                'session_id' => $issued['session']->id,
                'gate_allowed' => true,
            ]);
    }
}
