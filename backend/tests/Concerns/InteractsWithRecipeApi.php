<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Services\Auth\JwtService;
use Illuminate\Http\UploadedFile;

/**
 * Shared helpers for #47/#50 API feature tests: real Bearer JWT issuance
 * through `/api/auth/login` and binary image fixtures that work without PHP GD.
 */
trait InteractsWithRecipeApi
{
    private const TEST_PASSWORD = 'CookbookTestPassword123!';

    private const TEST_JWT_SECRET = '0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';

    protected function setUpInteractsWithRecipeApi(): void
    {
        $this->ensureJwtSecretConfigured();
    }

    protected function ensureJwtSecretConfigured(): void
    {
        $secret = config('security.jwt.secret');

        if (! is_string($secret) || preg_match('/^[a-f0-9]{64}$/D', $secret) !== 1) {
            config()->set('security.jwt.secret', self::TEST_JWT_SECRET);
            app()->forgetInstance(JwtService::class);
        }
    }

    protected function createApiUser(bool $admin = false): User
    {
        $factory = User::factory();

        if ($admin) {
            $factory = $factory->admin();
        }

        return $factory->create([
            'password' => self::TEST_PASSWORD,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function bearerHeaders(User $user): array
    {
        $this->ensureJwtSecretConfigured();

        $origin = (string) (config('cors.allowed_origins')[0] ?? 'http://localhost:5173');

        $response = $this->withHeaders([
            'Origin' => $origin,
            'X-MealMind-CSRF' => '1',
            'Accept' => 'application/json',
        ])->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => self::TEST_PASSWORD,
        ]);

        $response->assertOk();

        $token = (string) $response->json('data.access_token');

        return [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ];
    }

    protected function makePngFile(int $width = 400, int $height = 300, string $name = 'photo.png', int $extraBytes = 0): UploadedFile
    {
        $ihdrData = pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0);
        $ihdr = pack('N', 13).'IHDR'.$ihdrData.pack('N', crc32('IHDR'.$ihdrData));

        $idatData = "\x78\x9c\x63\x00\x00\x00\x01\x00\x01";
        $idat = pack('N', strlen($idatData)).'IDAT'.$idatData.pack('N', crc32('IDAT'.$idatData));
        $iend = pack('N', 0).'IEND'.pack('N', crc32('IEND'));

        $bytes = "\x89PNG\r\n\x1a\n".$ihdr.$idat.$iend;

        if ($extraBytes > 0) {
            $bytes .= str_repeat("\x00", $extraBytes);
        }

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function makeJpegFile(int $width = 640, int $height = 480, string $name = 'photo.jpg'): UploadedFile
    {
        $app0 = "\xFF\xE0".pack('n', 16)."JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00";
        $sof0 = "\xFF\xC0".pack('nCnnC', 11, 8, $height, $width, 1)."\x01\x11\x00";
        $bytes = "\xFF\xD8".$app0.$sof0."\xFF\xD9";

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    protected function makeWebpFile(int $width = 800, int $height = 600, string $name = 'photo.webp'): UploadedFile
    {
        $w = substr(pack('V', $width - 1), 0, 3);
        $h = substr(pack('V', $height - 1), 0, 3);
        $payload = "\x00\x00\x00\x00".$w.$h;
        $bytes = 'RIFF'.pack('V', 4 + 8 + strlen($payload)).'WEBP'.'VP8X'.pack('V', strlen($payload)).$payload;

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}
