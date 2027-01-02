<?php

namespace App\Service\RaiderIO;

use App\Logging\SensitiveDataRedactor;
use App\Models\Dungeon;
use App\Service\Cache\CacheServiceInterface;
use App\Service\RaiderIO\Dtos\RaiderIOResponse;
use App\Service\RaiderIO\Enums\RaiderIOResponseSchema;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\Logging\RaiderIOApiServiceLoggingInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class RaiderIOHeatmapGridService implements RaiderIOHeatmapGridServiceInterface
{
    private const string USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/145.0.0.0 Safari/537.36';

    public function __construct(
        private readonly CacheServiceInterface              $cacheService,
        private readonly RaiderIOApiServiceLoggingInterface $log,
    ) {
    }

    public function getGrid(string $url, Dungeon $dungeon): array
    {
        // The answer depends on nothing but the URL. Whatever differs per user is added to it afterwards.
        $response = $this->cacheService->remember(
            sprintf('raiderio_heatmap_grid:%s', hash('sha256', $url)),
            fn(): string => $this->requestGrid($url, $dungeon),
            config('keystoneguru.cache.raiderio_heatmap_grid.ttl'),
        );

        return json_decode($response, true);
    }

    /**
     * @throws InvalidApiResponseException When there is no usable grid, so that a failure never reaches the cache
     */
    private function requestGrid(string $url, Dungeon $dungeon): string
    {
        try {
            $response = Http::connectTimeout(config('keystoneguru.heatmap.api.connect_timeout_seconds'))
                ->timeout(config('keystoneguru.heatmap.api.timeout_seconds'))
                ->withUserAgent(self::USER_AGENT)
                ->accept('*/*')
                // Guzzle does not ask for a compressed response by itself; an empty string asks for all that curl supports
                ->withOptions(['curl' => [CURLOPT_ENCODING => '']])
                ->get($url);
        } catch (ConnectionException|RequestException $exception) {
            // Without throw(), a RequestException means that the body of a 4xx or 5xx answer broke off
            $this->log->getHeatmapDataRequestFailed(
                url: SensitiveDataRedactor::scrubString($url),
                message: SensitiveDataRedactor::scrubString($exception->getMessage()),
            );

            throw new InvalidApiResponseException('Unable to get a response from the Raider.IO API', $url);
        }

        $grid = RaiderIOResponse::fromBody($response->body(), RaiderIOResponseSchema::HeatmapGrid);

        if (!$response->successful() || $grid->mismatch !== null) {
            $this->log->getHeatmapDataInvalidResponse(
                dungeonName: __($dungeon->name, [], 'en_US'),
                url: $url,
                response: $grid->getErrorBody(),
                mismatch: $grid->mismatch,
            );

            throw new InvalidApiResponseException('Invalid response from Raider.IO API', $url, $grid->getErrorBody(), $grid->mismatch);
        }

        return $response->body();
    }
}
