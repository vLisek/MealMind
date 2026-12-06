<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\PasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): PasswordService
    {
        return app(PasswordService::class);
    }

    private function createLegacyUser(
        string $password = 'legacy-test-password'
    ): User {
        $user = User::factory()->create();

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'password' => Hash::driver('bcrypt')->make(
                    $password
                ),
            ]);

        return $user->refresh();
    }

    public function test_new_passwords_are_hashed_with_argon2id(): void
    {
        $password = 'a-secure-test-password';

        $hash = $this->service()->hash($password);

        $this->assertNotSame($password, $hash);

        $this->assertSame(
            'argon2id',
            password_get_info($hash)['algoName']
        );

        $this->assertTrue(
            $this->service()->verify($password, $hash)
        );

        $this->assertFalse(
            $this->service()->needsRehash($hash)
        );
    }

    public function test_argon2id_supports_long_unicode_passwords(): void
    {
        $password = ' '.str_repeat('ą', 100).' ';

        $hash = $this->service()->hash($password);

        $this->assertTrue(
            $this->service()->verify($password, $hash)
        );

        $this->assertFalse(
            $this->service()->verify(trim($password), $hash)
        );

        $this->assertFalse(
            $this->service()->verify(
                substr($password, 0, 72),
                $hash
            )
        );
    }

    public function test_incorrect_password_is_rejected(): void
    {
        $hash = $this->service()->hash(
            'correct-test-password'
        );

        $this->assertFalse(
            $this->service()->verify('incorrect-password', $hash)
        );
    }

    public function test_unsupported_password_hashes_are_rejected(): void
    {
        $password = 'test-password';

        $hashes = [
            '',
            'not-a-valid-hash',
            md5($password),
            hash('sha256', $password),
            Hash::driver('argon')->make($password),
        ];

        foreach ($hashes as $hash) {
            $this->assertFalse(
                $this->service()->verify($password, $hash)
            );
        }
    }

    public function test_legacy_bcrypt_password_can_be_verified(): void
    {
        $user = $this->createLegacyUser();

        $this->assertTrue(
            $this->service()->verify(
                'legacy-test-password',
                $user->password
            )
        );

        $this->assertTrue(
            $this->service()->needsRehash($user->password)
        );

        $this->assertSame(
            'bcrypt',
            password_get_info(
                $user->refresh()->password
            )['algoName']
        );
    }

    public function test_bcrypt_password_is_not_silently_truncated(): void
    {
        $password = str_repeat('a', 72);

        $hash = Hash::driver('bcrypt')->make($password);

        $this->assertTrue(
            $this->service()->verify($password, $hash)
        );

        $this->assertFalse(
            $this->service()->verify($password.'extra', $hash)
        );

        $this->assertFalse(
            $this->service()->verify($password."\0", $hash)
        );
    }

    public function test_bcrypt_password_is_upgraded_after_verification(): void
    {
        $user = $this->createLegacyUser();

        $oldHash = $user->password;
        $authVersion = $user->auth_version;

        $verified = $this->service()->verifyForLogin(
            $user,
            'legacy-test-password'
        );

        $this->assertNotNull($verified);

        $user->refresh();

        $this->assertNotSame($oldHash, $user->password);

        $this->assertSame(
            'argon2id',
            password_get_info($user->password)['algoName']
        );

        $this->assertTrue(
            $this->service()->verify(
                'legacy-test-password',
                $user->password
            )
        );

        $this->assertSame(
            $authVersion,
            $user->auth_version
        );

        $this->assertSame(
            $user->password,
            $verified->password
        );
    }

    public function test_incorrect_bcrypt_password_does_not_change_hash(): void
    {
        $user = $this->createLegacyUser();

        $oldHash = $user->password;

        $verified = $this->service()->verifyForLogin(
            $user,
            'incorrect-password'
        );

        $this->assertNull($verified);

        $this->assertSame(
            $oldHash,
            $user->refresh()->password
        );
    }

    public function test_current_argon2id_hash_is_not_replaced(): void
    {
        $password = 'current-test-password';

        $user = User::factory()->create([
            'password' => $password,
        ]);

        $oldHash = $user->password;

        $verified = $this->service()->verifyForLogin(
            $user,
            $password
        );

        $this->assertNotNull($verified);

        $this->assertSame(
            $oldHash,
            $user->refresh()->password
        );
    }

    public function test_outdated_argon2id_hash_is_upgraded(): void
    {
        $password = 'outdated-hash-password';

        $user = User::factory()->create();

        $oldHash = Hash::driver('argon2id')->make(
            $password,
            [
                'memory' => 8192,
                'time' => 1,
                'threads' => 1,
            ]
        );

        DB::table('users')
            ->where('id', $user->id)
            ->update(['password' => $oldHash]);

        $user->refresh();

        $this->assertTrue(
            $this->service()->needsRehash($oldHash)
        );

        $verified = $this->service()->verifyForLogin(
            $user,
            $password
        );

        $this->assertNotNull($verified);
        $this->assertNotSame($oldHash, $verified->password);

        $this->assertFalse(
            $this->service()->needsRehash($verified->password)
        );

        $this->assertTrue(
            $this->service()->verify(
                $password,
                $verified->password
            )
        );
    }

    public function test_stale_password_cannot_overwrite_new_password(): void
    {
        $user = $this->createLegacyUser();

        $newHash = $this->service()->hash(
            'new-test-password'
        );

        DB::table('users')
            ->where('id', $user->id)
            ->update(['password' => $newHash]);

        $verified = $this->service()->verifyForLogin(
            $user,
            'legacy-test-password'
        );

        $this->assertNull($verified);

        $this->assertSame(
            $newHash,
            $user->refresh()->password
        );
    }

    public function test_changed_auth_version_rejects_stale_credentials(): void
    {
        $user = $this->createLegacyUser();

        $oldHash = $user->password;

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'auth_version' => $user->auth_version + 1,
            ]);

        $verified = $this->service()->verifyForLogin(
            $user,
            'legacy-test-password'
        );

        $this->assertNull($verified);

        $user->refresh();

        $this->assertSame(1, $user->auth_version);
        $this->assertSame($oldHash, $user->password);
    }

    public function test_deleted_user_cannot_be_authenticated(): void
    {
        $user = $this->createLegacyUser();

        $user->delete();

        $this->assertNull(
            $this->service()->verifyForLogin(
                $user,
                'legacy-test-password'
            )
        );
    }
}
