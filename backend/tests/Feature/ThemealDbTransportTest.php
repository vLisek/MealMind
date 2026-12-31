<?php

namespace Tests\Feature;

use App\Exceptions\TheMealDbException;
use App\Models\Recipe;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\RecipeImageImporter;
use App\Services\ThemealDb\RecipeImporter;
use App\Services\ThemealDb\TheMealDbClient;
use Database\Seeders\UnitSeeder;
use GuzzleHttp\Psr7\Uri;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\Process\Process;
use Tests\Concerns\FakesTheMealDb;
use Tests\TestCase;

/**
 * Response validation and transfer limits of the TheMealDB requests. The limits
 * run against a local server: a faked response cannot show that a transfer is
 * interrupted.
 */
class ThemealDbTransportTest extends TestCase
{
    use FakesTheMealDb;
    use RefreshDatabase;

    private const PORT = 8399;

    private ?Process $server = null;

    private ?string $router = null;

    protected function tearDown(): void
    {
        $this->server?->stop(0);

        if ($this->router !== null) {
            @unlink($this->router);
        }

        parent::tearDown();
    }

    public function test_null_means_no_recipe(): void
    {
        Http::fake(['*' => Http::response(['meals' => null])]);

        $this->assertNull(app(TheMealDbClient::class)->lookup('52772'));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function malformedAnswers(): array
    {
        return [
            'false' => [false],
            'other text' => ['oops'],
            'object' => [['a' => 1]],
            'another recipe' => [[['idMeal' => '999', 'strMeal' => 'Other']]],
        ];
    }

    #[DataProvider('malformedAnswers')]
    public function test_malformed_lookup_is_an_upstream_error(mixed $meals): void
    {
        Http::fake(['*' => Http::response(['meals' => $meals])]);

        try {
            app(TheMealDbClient::class)->lookup('52772');
            $this->fail('Expected an upstream error.');
        } catch (TheMealDbException $e) {
            $this->assertSame('upstream_error', $e->errorCode);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function objectAnswers(): array
    {
        return [
            'empty object' => ['{"meals":{}}'],
            'object with a zero key' => ['{"meals":{"0":{"idMeal":"52772"}}}'],
        ];
    }

    #[DataProvider('objectAnswers')]
    public function test_an_object_instead_of_a_list_is_an_upstream_error(string $json): void
    {
        Http::fake(['*' => Http::response($json, 200, ['Content-Type' => 'application/json'])]);

        foreach (['lookup' => '52772', 'searchByName' => 'pie'] as $method => $argument) {
            try {
                app(TheMealDbClient::class)->{$method}($argument);
                $this->fail("Expected an upstream error from {$method}.");
            } catch (TheMealDbException $e) {
                $this->assertSame('upstream_error', $e->errorCode);
            }
        }
    }

    public function test_oversized_response_without_length_is_interrupted(): void
    {
        // 11 MB, over the limit, and then the response never ends: only an
        // interrupted transfer can report the size before the time limit.
        $this->serve('header("Content-Type: application/json"); for ($i = 0; $i < 176; $i++) { echo str_repeat("a", 65536); flush(); } sleep(30);');
        config(['services.themealdb.url' => 'http://127.0.0.1:'.self::PORT, 'services.themealdb.timeout' => 8]);
        $started = microtime(true);

        try {
            app(TheMealDbClient::class)->searchByName('pie');
            $this->fail('Expected the size limit to stop the transfer.');
        } catch (TheMealDbException $e) {
            // A timeout would be `upstream_timeout`.
            $this->assertSame('upstream_error', $e->errorCode);
            $this->assertLessThan(6, microtime(true) - $started);
        }
    }

    public function test_stalled_image_keeps_the_recipe_and_leaves_no_file(): void
    {
        $this->serve('header("Content-Type: image/jpeg"); echo "\xFF\xD8"; flush(); sleep(20);');
        $this->seed(UnitSeeder::class);
        Storage::fake('recipe_images');
        config(['services.themealdb.timeout' => 1, 'services.themealdb.import_images' => true]);
        Http::globalRequestMiddleware(fn ($request) => $request->withUri(new Uri('http://127.0.0.1:'.self::PORT.'/a.jpg')));
        $recipe = app(RecipeImporter::class)->import(MealData::fromArray($this->meal()))['recipe'];
        $before = glob(sys_get_temp_dir().'/mealdb*');
        $started = microtime(true);

        $this->assertFalse(app(RecipeImageImporter::class)->attach($recipe));

        $this->assertLessThan(10, microtime(true) - $started);
        $this->assertSame(1, Recipe::query()->count());
        $this->assertSame([], Storage::disk('recipe_images')->allFiles());
        $this->assertSame($before, glob(sys_get_temp_dir().'/mealdb*'));
    }

    private function serve(string $code): void
    {
        $this->router = tempnam(sys_get_temp_dir(), 'router');
        file_put_contents($this->router, '<?php while (ob_get_level()) { ob_end_flush(); } '.$code);
        $this->server = new Process([PHP_BINARY, '-S', '127.0.0.1:'.self::PORT, $this->router]);
        $this->server->start();

        for ($i = 0; $i < 100; $i++) {
            if ($socket = @fsockopen('127.0.0.1', self::PORT)) {
                fclose($socket);

                return;
            }

            usleep(50_000);
        }

        $this->fail('The local test server did not start.');
    }
}
