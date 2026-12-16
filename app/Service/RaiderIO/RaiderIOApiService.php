<?php

namespace App\Service\RaiderIO;

use App\Logging\SensitiveDataRedactor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Models\User;
use App\Service\CombatLogEvent\Dtos\CombatLogEventFilter;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Dtos\HeatmapDataResponse\HeatmapDataResponse;
use App\Service\RaiderIO\Dtos\RaiderIOHeatmapGridResponse;
use App\Service\RaiderIO\Dtos\SearchAdvancedRun;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\Enums\RaiderIOFaction;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\Logging\RaiderIOApiServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\Traits\Curl;
use RuntimeException;
use Str;
use Teapot\StatusCode\Http;

class RaiderIOApiService implements RaiderIOApiServiceInterface
{
    private const string SEARCH_ADVANCED_URL = 'https://raider.io/api/search-advanced';

    private const string SEGMENTS_URL = 'https://raider.io/api/v1/live-tracking/mythic-plus/combatlog-segments';

    /** The 404 messages Raider.IO answers with while a run's combat log has not (fully) reached it yet. */
    private const array SEGMENTS_NOT_UPLOADED_YET_MESSAGES = [
        'No logged run found for this keystone run',
        'No combat log sources found for this run',
        'No combat log segments found for this run',
    ];

    use Curl;

    public function __construct(
        private readonly CoordinatesServiceInterface        $coordinatesService,
        private readonly SeasonServiceInterface             $seasonService,
        private readonly RaiderIOApiServiceLoggingInterface $log,
    ) {
    }

    public function getHeatmapData(HeatmapDataFilter $heatmapDataFilter, MapFacadeStyle $mapFacadeStyle, ?User $user = null): HeatmapDataResponse
    {
        // Ensure a season is set, even if it wasn't passed
        if ($heatmapDataFilter->getSeason() === null) {
            $mostRecentSeason = $this->seasonService->getMostRecentSeasonForDungeon($heatmapDataFilter->getDungeon());
            if ($mostRecentSeason !== null) {
                $heatmapDataFilter->setSeason(RaiderIOSeasonSlug::forSeason($mostRecentSeason));
            }
        }

        $parameters = [];
        foreach ($heatmapDataFilter->toArray() as $key => $value) {
            $parameters[Str::camel($key)] = $value;
        }

        $url = sprintf(
            '%s?%s',
            config('keystoneguru.heatmap.api.grid_url'),
            http_build_query($parameters),
        );

        try {
            $this->log->getHeatmapDataStart(url: $url);

            $response = $this->curlGet($url);

            $json = json_decode($response, true);

            if (!is_array($json) || !isset($json['gridsByFloor'], $json['numRuns'])) {
                $this->log->getHeatmapDataInvalidResponse(
                    dungeonName: __($heatmapDataFilter->getDungeon()->name, [], 'en_US'),
                    url: $url,
                    response: $response,
                );

                throw new InvalidApiResponseException('Invalid response from Raider.IO API', $url, $response);
            }

            return HeatmapDataResponse::fromArray(
                new RaiderIOHeatmapGridResponse(
                    $this->coordinatesService,
                    CombatLogEventFilter::fromHeatmapDataFilter($this->seasonService, $heatmapDataFilter),
                    $mapFacadeStyle,
                    $json['gridsByFloor'],
                    $json['numRuns'],
                    $json['maxSamplesInGrid'],
                    $url,
                    $heatmapDataFilter->getFloorsAsArray() ?? false,
                    $user,
                )->toArray(),
            );
        } finally {
            $this->log->getHeatmapDataEnd();
        }
    }

    public function searchAdvancedRuns(SearchAdvancedRunsFilter $filter): SearchAdvancedRunsResponse
    {
        $completedAt = ['gte' => $filter->completedAtFrom->toDateString()];

        if ($filter->completedAtTo !== null) {
            $completedAt['lte'] = $filter->completedAtTo->toDateString();
        }

        $dungeonZoneId = $filter->dungeon?->zone_id;
        $faction       = RaiderIOFaction::fromFaction($filter->faction);
        $memberSpecIds = $filter->specs
            ->pluck('specialization_id')
            ->map(fn($specId) => ['eq' => (int)$specId])
            ->values()
            ->toArray();

        $mythicLevel = ['gte' => $filter->mythicLevelMin];

        if ($filter->mythicLevelMax !== null) {
            $mythicLevel['lte'] = $filter->mythicLevelMax;
        }

        $params = array_filter([
            'type'         => 'mythic_plus_runs',
            'hasAutoRoute' => [0 => ['eq' => 1]],
            'season'       => [0 => ['eq' => $filter->seasonSlug ?? RaiderIOSeasonSlug::forSeason($filter->season)]],
            'mythicLevel'  => [0 => $mythicLevel],
            'numChests'    => [
                0 => ['eq' => 1],
                1 => ['eq' => 2],
                2 => ['eq' => 3],
            ],
            'completedAt' => [0 => $completedAt],
            'timezone'    => 'UTC',
            // Sorting on hasAutoRoute is a no-op - it is already filtered to 1 - which leaves the
            // ordering stable across identical calls. Repeated polls of the same narrow filter then
            // return the exact same page, and every run on it has already been parsed. Ordering by
            // recency instead means each poll leads with the runs that appeared since the last one.
            'sort'          => ['completedAt' => 'desc'],
            'limit'         => $filter->limit,
            'offset'        => $filter->offset,
            'dungeonZoneId' => $dungeonZoneId !== null ? [0 => ['eq' => $dungeonZoneId]] : null,
            'memberSpecIds' => !empty($memberSpecIds) ? $memberSpecIds : null,
            // A run only carries a faction when every member shares one - a cross faction group has
            // none at all, so this filter always excludes those along with the other faction.
            'faction' => $faction !== null ? [0 => ['eq' => $faction->value]] : null,
        ]);

        $url = sprintf('%s?%s', self::SEARCH_ADVANCED_URL, http_build_query($params));

        try {
            $this->log->searchAdvancedRunsStart(url: $url);

            $response = '';

            try {
                // Cloudflare occasionally answers with a 504 gateway-timeout HTML page instead of
                // JSON - transient and gone on the next attempt, so retry a few times with backoff
                // before treating it as a real failure.
                $json = retry(3, function () use ($url, &$response) {
                    $response = $this->curlGet($url);
                    $json     = json_decode($response, true);

                    if (!is_array($json) || !isset($json['matches']) || !is_array($json['matches'])) {
                        throw new InvalidApiResponseException('Invalid response from Raider.IO API', $url, $response);
                    }

                    return $json;
                }, static fn(int $attempt) => $attempt * 500);
            } catch (InvalidApiResponseException) {
                $this->log->searchAdvancedRunsInvalidResponse(url: $url, response: $response);

                // A null total is what tells a caller this was an error rather than a genuinely empty
                // result set - a valid response always carries one. combatlog:pollruns counts it from
                // there, rather than this service counting for every caller it has (#4173).
                return new SearchAdvancedRunsResponse([], null);
            }

            $runs = [];
            foreach ($json['matches'] as $match) {
                if (!isset($match['data'])) {
                    continue;
                }
                $runs[] = SearchAdvancedRun::fromArray($match['data']);
            }

            // An empty result set returns a scalar `"total": 0` instead of `{"value": n}`
            $total = match (true) {
                isset($json['total']['value'])     => (int)$json['total']['value'],
                is_numeric($json['total'] ?? null) => (int)$json['total'],
                default                            => null,
            };

            return new SearchAdvancedRunsResponse($runs, $total);
        } finally {
            $this->log->searchAdvancedRunsEnd(count: count($runs ?? []));
        }
    }

    public function getCombatLogSegmentsForRun(Season $season, int $runId, ?string $seasonSlug = null): CombatLogSegmentsResult
    {
        $this->log->getCombatLogSegmentsForRunStart(runId: $runId);

        $url = sprintf('%s?%s', self::SEGMENTS_URL, http_build_query([
            'season'          => $seasonSlug ?? RaiderIOSeasonSlug::forSeason($season),
            'keystone_run_id' => $runId,
            'access_key'      => config('keystoneguru.raiderio.api_key'),
        ]));

        try {
            $curlResponse = $this->curlGetResponse($url);

            // No HTTP response at all (timeout, reset, DNS): thrown so a queued caller is retried by the queue.
            if ($curlResponse['errorNumber'] !== CURLE_OK || $curlResponse['body'] === false) {
                throw new RuntimeException(sprintf(
                    'Unable to fetch %s: curl error %d (%s)',
                    SensitiveDataRedactor::scrubString($url),
                    $curlResponse['errorNumber'],
                    $curlResponse['errorMessage'],
                ));
            }

            $response = $curlResponse['body'];
            $httpCode = $curlResponse['httpCode'];
            $json     = json_decode($response, true);

            if (!is_array($json) || !isset($json['sourceUserId'], $json['segments']) || !is_array($json['segments'])) {
                $reason      = $this->classifyCombatLogSegmentsFailure($json, $httpCode);
                $scrubbedUrl = SensitiveDataRedactor::scrubString($url);

                match ($reason) {
                    CombatLogSegmentsUnavailableReason::NotUploadedYet => $this->log->getCombatLogSegmentsForRunNotYetAvailable(runId: $runId, url: $scrubbedUrl, httpCode: $httpCode, response: $response),
                    CombatLogSegmentsUnavailableReason::AccessDenied   => $this->log->getCombatLogSegmentsForRunAccessDenied(runId: $runId, url: $scrubbedUrl, httpCode: $httpCode, response: $response),
                    default                                            => $this->log->getCombatLogSegmentsForRunInvalidResponse(runId: $runId, url: $scrubbedUrl, httpCode: $httpCode, curlErrorNumber: $curlResponse['errorNumber'], response: $response),
                };

                return CombatLogSegmentsResult::unavailable($reason);
            }

            if ($json['segments'] === []) {
                $this->log->getCombatLogSegmentsForRunEmptySegments(runId: $runId, sourceUserId: (int)$json['sourceUserId']);

                return CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::EmptySegments);
            }

            $segments = array_map(
                fn(array $s): CombatLogSegment => new CombatLogSegment(
                    id:          (int)$s['id'],
                    type:        (string)$s['type'],
                    downloadUrl: (string)$s['downloadUrl'],
                ),
                $json['segments'],
            );

            return CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: (int)$json['sourceUserId'],
                segments:     $segments,
            ));
        } finally {
            $this->log->getCombatLogSegmentsForRunEnd(runId: $runId);
        }
    }

    /**
     * The upstream API is hapi-style: an error answers with {"statusCode", "error", "message"}. Its 404s are
     * told apart by message, since hapi's own route-not-found (wrong path, unrecognized season) carries the
     * same status code but is a broken integration rather than a run that has not been uploaded yet.
     */
    private function classifyCombatLogSegmentsFailure(mixed $json, int $httpCode): CombatLogSegmentsUnavailableReason
    {
        $statusCode = is_array($json) && is_int($json['statusCode'] ?? null) ? $json['statusCode'] : $httpCode;
        $message    = is_array($json) ? (string)($json['message'] ?? '') : '';

        if ($statusCode === Http::UNAUTHORIZED || $statusCode === Http::FORBIDDEN) {
            return CombatLogSegmentsUnavailableReason::AccessDenied;
        }

        if ($statusCode === Http::NOT_FOUND) {
            foreach (self::SEGMENTS_NOT_UPLOADED_YET_MESSAGES as $notUploadedYetMessage) {
                if (str_contains($message, $notUploadedYetMessage)) {
                    return CombatLogSegmentsUnavailableReason::NotUploadedYet;
                }
            }
        }

        return CombatLogSegmentsUnavailableReason::UpstreamError;
    }
}
