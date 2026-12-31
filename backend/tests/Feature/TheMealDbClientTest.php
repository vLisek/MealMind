<?php

namespace Tests\Feature;

use App\Exceptions\TheMealDbException;
use App\Services\ThemealDb\MealData;
use App\Services\ThemealDb\TheMealDbClient;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesTheMealDb;
use Tests\TestCase;

class TheMealDbClientTest extends TestCase
{
    use FakesTheMealDb;

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    public function test_lookup_maps_a_full_record(): void
    {
        Http::fake(['*' => Http::response(['meals' => [$this->meal()]])]);

        $meal = app(TheMealDbClient::class)->lookup('52772');

        $this->assertSame('52772', $meal->externalId);
        $this->assertSame(['Mix everything.', 'Bake.'], $meal->steps);
        $this->assertSame(['name' => 'Salt', 'measure' => '1 tsp'], $meal->ingredients[0]);
        $this->assertCount(3, $meal->ingredients);
        $this->assertSame(['Meat', 'Casserole'], $meal->tags);
        $this->assertFalse($meal->creativeCommons);
        $this->assertNull($meal->youtubeUrl);

        Http::assertSent(fn (Request $request): bool => $request->url() === 'https://www.themealdb.com/api/json/v1/1/lookup.php?i=52772');
    }

    public function test_missing_recipe_is_null_and_empty_search_is_empty(): void
    {
        Http::fake(['*' => Http::response(['meals' => null])]);

        $this->assertNull(app(TheMealDbClient::class)->lookup('1'));
        $this->assertSame([], app(TheMealDbClient::class)->searchByName('zzz')->meals);
    }

    public function test_invalid_records_are_rejected_without_losing_valid_ones(): void
    {
        Http::fake(['*' => Http::response(['meals' => [
            $this->meal(),
            $this->meal(['idMeal' => '../1']),
            $this->meal(['idMeal' => '2', 'strMeal' => '   ']),
            $this->meal(['idMeal' => '3', 'strInstructions' => "step 1\r\n"]),
            $this->meal(['idMeal' => '4'], [['', '1 tsp']]),
            'not-an-object',
        ]])]);

        $batch = app(TheMealDbClient::class)->listByFirstCharacter('t');

        $this->assertCount(1, $batch->meals);
        $this->assertCount(5, $batch->rejected);
    }

    public function test_untrusted_text_is_sanitized_and_long_steps_are_split(): void
    {
        $meal = MealData::fromArray($this->meal([
            'strMeal' => "  Pie\x00\t with\u{00A0}apples ",
            'strMealThumb' => 'file:///etc/passwd',
            'strSource' => 'javascript:alert(1)',
            'strInstructions' => str_repeat('Stir the pot well. ', 300),
            'strTags' => 'Pie, pie ,,'.str_repeat('x', 60),
        ]));

        $this->assertSame('Pie with apples', $meal->title);
        $this->assertNull($meal->imageUrl);
        $this->assertNull($meal->sourceUrl);
        $this->assertSame(['Pie'], $meal->tags);
        $this->assertGreaterThan(1, count($meal->steps));

        foreach ($meal->steps as $step) {
            $this->assertLessThanOrEqual(2000, mb_strlen($step));
            $this->assertStringEndsWith('.', $step);
        }
    }

    /**
     * @return array<string, array{int, string, bool}>
     */
    public static function failingResponses(): array
    {
        return [
            'server error' => [500, 'upstream_error', true],
            'rate limited' => [429, 'upstream_error', true],
            'client error' => [404, 'upstream_error', false],
            'redirect' => [302, 'upstream_error', false],
        ];
    }

    #[DataProvider('failingResponses')]
    public function test_http_failures_are_classified(int $status, string $code, bool $retryable): void
    {
        Http::fake(['*' => Http::response('oops', $status)]);

        $this->assertFailure($code, $retryable);
    }

    public function test_malformed_body_is_an_error(): void
    {
        Http::fake(['*' => Http::response('<html>', 200)]);

        $this->assertFailure('upstream_error', false);
    }

    public function test_connection_problems_are_retryable_and_hide_the_url(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error for https://secret', 0, new ConnectTimeoutException('t', new PsrRequest('GET', 'x'))));

        $error = $this->assertFailure('upstream_timeout', true);

        $this->assertStringNotContainsString('http', $error->getMessage());
    }

    private function assertFailure(string $code, bool $retryable): TheMealDbException
    {
        try {
            app(TheMealDbClient::class)->lookup('1');
        } catch (TheMealDbException $e) {
            $this->assertSame($code, $e->errorCode);
            $this->assertSame($retryable, $e->retryable);

            return $e;
        }

        $this->fail('Expected a TheMealDbException.');
    }
}
