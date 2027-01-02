<?php

namespace App\Service\RaiderIO;

use App\Logging\SensitiveDataRedactor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Season;
use App\Models\User;
use App\Models\UserCharacter;
use App\Service\CombatLogEvent\Dtos\CombatLogEventFilter;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\RaiderIO\Dtos\CharacterScore;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Dtos\CharacterTimedRunsResult;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Dtos\HeatmapDataResponse\HeatmapDataResponse;
use App\Service\RaiderIO\Dtos\RaiderIOHeatmapGridResponse;
use App\Service\RaiderIO\Dtos\RaiderIOResponse;
use App\Service\RaiderIO\Dtos\SearchAdvancedRun;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsResponse;
use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\Enums\RaiderIOFaction;
use App\Service\RaiderIO\Enums\RaiderIOResponseSchema;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\Logging\RaiderIOApiServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\Traits\Curl;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use RuntimeException;
use stdClass;
use Str;
use Teapot\StatusCode\Http;
use Teapot\StatusCode\RFC\RFC6585;

class RaiderIOApiService implements RaiderIOApiServiceInterface
{
    private const string SEARCH_ADVANCED_URL = 'https://raider.io/api/search-advanced';

    private const string SEGMENTS_URL = 'https://raider.io/api/v1/live-tracking/mythic-plus/combatlog-segments';

    private const string CHARACTER_PROFILE_URL = 'https://raider.io/api/v1/characters/profile';

    /** A queued job makes many of these requests in a row; an answer took 2.2 seconds at most when measured. */
    private const int CHARACTER_PROFILE_TIMEOUT_SECONDS = 5;

    /** The messages Raider.IO answers with, as a 400 or 403, when it has no profile of a character to show. */
    private const array CHARACTER_NOT_FOUND_MESSAGES = [
        'Could not find requested character',
        'Failed to find realm',
        'Profile is private',
    ];

    /** The 404 messages Raider.IO answers with while a run's combat log has not (fully) reached it yet. */
    private const array SEGMENTS_NOT_UPLOADED_YET_MESSAGES = [
        'No logged run found for this keystone run',
        'No combat log sources found for this run',
        'No combat log segments found for this run',
    ];

    use Curl;

    public function __construct(
        private readonly CoordinatesServiceInterface         $coordinatesService,
        private readonly SeasonServiceInterface              $seasonService,
        private readonly RaiderIOApiServiceLoggingInterface  $log,
        private readonly RaiderIOHeatmapGridServiceInterface $heatmapGridService,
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

            $grid = $this->heatmapGridService->getGrid($url, $heatmapDataFilter->getDungeon());

            return HeatmapDataResponse::fromArray(
                new RaiderIOHeatmapGridResponse(
                    $this->coordinatesService,
                    CombatLogEventFilter::fromHeatmapDataFilter($this->seasonService, $heatmapDataFilter),
                    $mapFacadeStyle,
                    $grid['gridsByFloor'],
                    $grid['numRuns'],
                    $grid['maxSamplesInGrid'],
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

            try {
                // Cloudflare occasionally answers with a 504 gateway-timeout HTML page instead of
                // JSON - transient and gone on the next attempt, so retry a few times with backoff
                // before treating it as a real failure.
                $json = retry(3, function () use ($url): array {
                    $response = RaiderIOResponse::fromBody($this->curlGet($url), RaiderIOResponseSchema::SearchAdvanced);

                    if ($response->mismatch !== null) {
                        throw new InvalidApiResponseException('Invalid response from Raider.IO API', $url, $response->getErrorBody(), $response->mismatch);
                    }

                    return $response->toArray();
                }, static fn(int $attempt) => $attempt * 500);
            } catch (InvalidApiResponseException $exception) {
                $this->log->searchAdvancedRunsInvalidResponse(url: $url, response: $exception->getResponse(), mismatch: $exception->getMismatch());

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
            $total = $json['total'] ?? null;
            $total = is_array($total) ? $total['value'] ?? null : $total;

            return new SearchAdvancedRunsResponse($runs, $total === null ? null : (int)$total);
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

            $body     = $curlResponse['body'];
            $httpCode = $curlResponse['httpCode'];
            $response = RaiderIOResponse::fromBody($body, RaiderIOResponseSchema::CombatLogSegments);

            if ($response->mismatch !== null) {
                $reason      = $this->classifyCombatLogSegmentsFailure($this->readErrorDocument($body), $httpCode);
                $scrubbedUrl = SensitiveDataRedactor::scrubString($url);

                match ($reason) {
                    CombatLogSegmentsUnavailableReason::NotUploadedYet => $this->log->getCombatLogSegmentsForRunNotYetAvailable(runId: $runId, url: $scrubbedUrl, httpCode: $httpCode, response: $body),
                    CombatLogSegmentsUnavailableReason::AccessDenied   => $this->log->getCombatLogSegmentsForRunAccessDenied(runId: $runId, url: $scrubbedUrl, httpCode: $httpCode, response: $body),
                    default                                            => $this->log->getCombatLogSegmentsForRunInvalidResponse(runId: $runId, url: $scrubbedUrl, httpCode: $httpCode, curlErrorNumber: $curlResponse['errorNumber'], response: $response->getErrorBody(), mismatch: $response->mismatch),
                };

                return CombatLogSegmentsResult::unavailable($reason);
            }

            $json = $response->toArray();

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

    public function getCharacterTimedRuns(UserCharacter $userCharacter, Season $season, Collection $scoreSeasons): CharacterTimedRunsResult
    {
        // Best is the highest score, which can be a run over time that hides a lower one within it. The ten highest runs
        // show some of those.
        $fields = [sprintf('mythic_plus_best_runs:%s:all', RaiderIOSeasonSlug::forSeason($season)), 'mythic_plus_highest_level_runs'];

        /** @var array<string, int> $scoreSeasonIds By season slug */
        $scoreSeasonIds = $scoreSeasons->mapWithKeys(static fn(Season $scoreSeason): array => [RaiderIOSeasonSlug::forSeason($scoreSeason) => $scoreSeason->id])->all();
        if ($scoreSeasonIds !== []) {
            $fields[] = sprintf('mythic_plus_scores_by_season:%s', implode(':', array_keys($scoreSeasonIds)));
        }

        $curlResponse = $this->curlGetResponse(sprintf('%s?%s', self::CHARACTER_PROFILE_URL, http_build_query([
            'region'     => $userCharacter->gameServerRegion->key,
            'realm'      => $userCharacter->realm_slug,
            'name'       => $userCharacter->name,
            'fields'     => implode(',', $fields),
            'access_key' => config('keystoneguru.raiderio.api_key'),
        ])), [
            CURLOPT_CONNECTTIMEOUT => self::CHARACTER_PROFILE_TIMEOUT_SECONDS,
            CURLOPT_TIMEOUT        => self::CHARACTER_PROFILE_TIMEOUT_SECONDS,
        ]);

        $httpCode = $curlResponse['httpCode'];
        $body     = (string)$curlResponse['body'];
        $message  = $this->readErrorDocument($body)->message ?? '';

        if ($httpCode === Http::OK && $curlResponse['errorNumber'] === CURLE_OK) {
            $result = $this->parseCharacterTimedRuns($body, $scoreSeasonIds);
        } elseif (Str::contains($message, self::CHARACTER_NOT_FOUND_MESSAGES)) {
            return CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::NotFound);
        } else {
            $canWorkNextTime = $curlResponse['errorNumber'] !== CURLE_OK
                || $httpCode === RFC6585::TOO_MANY_REQUESTS
                || $httpCode >= Http::INTERNAL_SERVER_ERROR;
            $result = CharacterTimedRunsResult::failed($canWorkNextTime ? CharacterTimedRunsFailure::RequestFailed : CharacterTimedRunsFailure::Unusable);
        }

        if ($result->failure !== null) {
            $this->log->getCharacterTimedRunsFailed(
                userCharacterId: $userCharacter->id,
                failure: $result->failure->value,
                httpCode: $httpCode,
                curlErrorNumber: $curlResponse['errorNumber'],
                message: $message,
                mismatch: $result->mismatch,
            );
        }

        return $result;
    }

    /**
     * @param array<string, int> $scoreSeasonIds By season slug
     */
    private function parseCharacterTimedRuns(string $body, array $scoreSeasonIds): CharacterTimedRunsResult
    {
        $response = RaiderIOResponse::fromBody($body, RaiderIOResponseSchema::CharacterProfile);
        $profile  = $response->document;
        $mismatch = $response->mismatch ?? ($scoreSeasonIds === [] ? null : RaiderIOResponseSchema::CharacterProfileScores->findMismatch($profile));
        if ($mismatch !== null) {
            return CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::Unusable, $mismatch);
        }

        $timedRuns        = collect();
        $hasReadableRun   = false;
        $firstRunMismatch = null;
        foreach (['mythic_plus_best_runs', 'mythic_plus_highest_level_runs'] as $list) {
            $runs = $profile->{$list} ?? null;
            foreach (is_array($runs) ? $runs : [] as $index => $run) {
                $runMismatch = $this->findCharacterRunMismatch($run, sprintf('/%s/%d', $list, $index));
                if ($runMismatch !== null) {
                    $firstRunMismatch ??= $runMismatch;

                    continue;
                }

                $hasReadableRun = true;
                // 0 upgrades is a run over time
                if ($run->num_keystone_upgrades > 0) {
                    $timedRuns->push(new CharacterTimedRun(
                        challengeModeId:     (int)$run->map_challenge_mode_id,
                        keyLevel:            (int)$run->mythic_level,
                        completedAt:         Carbon::parse($run->completed_at),
                        isOfRequestedSeason: $list === 'mythic_plus_best_runs',
                    ));
                }
            }
        }

        if ($firstRunMismatch !== null && !$hasReadableRun) {
            return CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::Unusable, $firstRunMismatch);
        }

        return CharacterTimedRunsResult::answered(
            Str::slug($profile->class),
            $timedRuns,
            $scoreSeasonIds === [] ? collect() : $this->mapCharacterScores($profile->mythic_plus_scores_by_season, $scoreSeasonIds),
        );
    }

    private function findCharacterRunMismatch(mixed $run, string $path): ?string
    {
        return RaiderIOResponseSchema::CharacterProfileRun->findMismatch($run, $path)
            ?? (strtotime($run->completed_at) === false ? sprintf('at %s/completed_at: not a time', $path) : null);
    }

    /**
     * @param  list<stdClass>                  $seasonScores
     * @param  array<string, int>              $scoreSeasonIds By season slug
     * @return Collection<int, CharacterScore> By season id
     */
    private function mapCharacterScores(array $seasonScores, array $scoreSeasonIds): Collection
    {
        $scores = collect();
        // Leaves out a season that Raider.IO has not started
        foreach ($seasonScores as $seasonScore) {
            $overall = $seasonScore->segments->all;

            // A character without a score has a zero
            if (isset($scoreSeasonIds[$seasonScore->season]) && $overall->score > 0) {
                $scores->put($scoreSeasonIds[$seasonScore->season], new CharacterScore((float)$overall->score, strtolower($overall->color)));
            }
        }

        return $scores;
    }

    /**
     * @return stdClass Empty when the body is not an error document that we know
     */
    private function readErrorDocument(string $body): stdClass
    {
        $error = RaiderIOResponse::fromBody($body, RaiderIOResponseSchema::Error);

        return $error->mismatch === null ? $error->document : new stdClass();
    }

    /**
     * The upstream API is hapi-style: an error answers with {"statusCode", "error", "message"}. Its 404s are
     * told apart by message, since hapi's own route-not-found (wrong path, unrecognized season) carries the
     * same status code but is a broken integration rather than a run that has not been uploaded yet.
     */
    private function classifyCombatLogSegmentsFailure(stdClass $error, int $httpCode): CombatLogSegmentsUnavailableReason
    {
        $statusCode = is_int($error->statusCode ?? null) ? $error->statusCode : $httpCode;
        $message    = $error->message ?? '';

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
