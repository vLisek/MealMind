<?php

namespace App\Services\ThemealDb;

use App\Exceptions\TheMealDbException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The only HTTP client of the TheMealDB API (#52). Uses the free V1 endpoints.
 *
 * The base URL and key come from configuration, never from a request, and
 * redirects are not followed. Errors never expose the URL, which holds the key.
 */
class TheMealDbClient
{
    private const MAX_RESPONSE_BYTES = 10 * 1024 * 1024;

    /**
     * Full records whose name contains the query.
     *
     * @throws TheMealDbException
     */
    public function searchByName(string $query): MealBatch
    {
        return $this->batch('search.php', ['s' => $query]);
    }

    /**
     * Full records whose name starts with the given letter or digit.
     *
     * @throws TheMealDbException
     */
    public function listByFirstCharacter(string $character): MealBatch
    {
        return $this->batch('search.php', ['f' => $character]);
    }

    /**
     * Null when the source has no recipe with this id.
     *
     * @throws TheMealDbException
     */
    public function lookup(string $externalId): ?MealData
    {
        $meals = $this->request('lookup.php', ['i' => $externalId]);

        return $meals === [] ? null : MealData::fromArray($meals[0]);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function batch(string $endpoint, array $query): MealBatch
    {
        $meals = [];
        $rejected = [];

        foreach ($this->request($endpoint, $query) as $record) {
            try {
                $meals[] = MealData::fromArray($record);
            } catch (TheMealDbException $e) {
                $rejected[] = $e->getMessage();
            }
        }

        return new MealBatch($meals, $rejected);
    }

    /**
     * @param  array<string, string>  $query
     * @return list<mixed>
     */
    private function request(string $endpoint, array $query): array
    {
        $config = config('services.themealdb');

        try {
            $response = Http::baseUrl($config['url'].'/'.rawurlencode($config['key']))
                ->acceptJson()
                ->connectTimeout($config['connect_timeout'])
                ->timeout($config['timeout'])
                ->withOptions(['allow_redirects' => false])
                ->get($endpoint, $query);
        } catch (ConnectionException $e) {
            $previous = $e->getPrevious();
            $timeout = $previous instanceof ConnectTimeoutException
                || $previous instanceof NetworkTimeoutException
                || $previous instanceof ResponseTimeoutException;

            throw new TheMealDbException(
                $timeout ? 'TheMealDB did not respond in time.' : 'TheMealDB is unavailable.',
                $timeout ? 'upstream_timeout' : 'upstream_unavailable',
                retryable: true,
            );
        }

        $status = $response->status();

        if ($status !== 200) {
            throw new TheMealDbException(
                "TheMealDB returned HTTP {$status}.",
                'upstream_error',
                retryable: $status === 429 || $status >= 500,
            );
        }

        $body = $response->body();
        $data = strlen($body) > self::MAX_RESPONSE_BYTES ? null : json_decode($body, true);

        if (! is_array($data) || ! array_key_exists('meals', $data)) {
            throw new TheMealDbException('TheMealDB returned an unexpected response.', 'upstream_error');
        }

        // "No results" is `meals: null` (or a text such as "no data found").
        return is_array($data['meals']) ? array_values($data['meals']) : [];
    }
}
