<?php

namespace App\Service\BattleNet;

use App\Features\BattleNetCharacters;
use App\Models\Feature\Feature;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Service\BattleNet\Dtos\BestRunsContinuation;
use App\Service\BattleNet\Dtos\CharacterRunsFailure;
use App\Service\BattleNet\Dtos\CharacterTimedRun;
use App\Service\BattleNet\Dtos\CharacterTimedRunsResult;
use App\Service\BattleNet\Logging\BattleNetBestRunsServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature as PennantFeature;

class BattleNetBestRunsService implements BattleNetBestRunsServiceInterface
{
    /** The unix time until which no refresh may call Blizzard. */
    public const string PAUSED_UNTIL_CACHE_KEY = 'battlenet:best_runs:paused_until';

    /** How many characters in a row failed in a region. In the cache, as slow failures are spread over several batches. */
    private const string REGION_FAILURES_CACHE_KEY = 'battlenet:best_runs:region_failures:%s';

    /** Set for a day after an id without a counterpart was logged, as every character has the same ones. */
    private const string UNMAPPED_SEASON_CACHE_KEY = 'battlenet:best_runs:unmapped_season:%d';

    private const string UNMAPPED_DUNGEON_CACHE_KEY = 'battlenet:best_runs:unmapped_dungeon:%d:%d';

    private const int BATCH_SIZE = 100;

    /** A batch starts no new character after this long: the default queue's worker stops a job after 30 seconds. */
    private const int BATCH_SECONDS = 8;

    /** At most five requests a second, half of the 36,000 an hour Blizzard allows the whole application. */
    private const int REQUEST_INTERVAL_MILLISECONDS = 200;

    /** SQS cannot delay a job any longer. */
    private const int MAX_DELAY_SECONDS = 900;

    private const int DEFAULT_PAUSE_SECONDS = 60;

    private const int NO_TOKEN_PAUSE_SECONDS = 300;

    private const int MAX_PAUSES = 5;

    private const int MAX_CONSECUTIVE_REGION_FAILURES = 3;

    /** Counted from the first failure. */
    private const int REGION_UNAVAILABLE_SECONDS = 900;

    /** Less than a day, so that a daily refresh that starts a little earlier than the last one skips nobody. */
    private const int DAILY_MIN_AGE_MINUTES = 20 * 60;

    private const int USER_MIN_AGE_MINUTES = 5;

    /** For this long after a season starts, the last runs of the season before it are still read. */
    private const int PREVIOUS_SEASON_DAYS = 7;

    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly BattleNetApplicationTokenServiceInterface $battleNetApplicationTokenService,
        private readonly BattleNetProfileServiceInterface          $battleNetProfileService,
        private readonly SeasonServiceInterface                    $seasonService,
        private readonly BattleNetBestRunsServiceLoggingInterface  $log,
    ) {
    }

    public function hasCharactersToRefresh(): bool
    {
        return PennantFeature::for(User::query()->find(Feature::ADMIN_USER_ID))->active(BattleNetCharacters::class)
            && $this->getCharactersQuery(null)->exists();
    }

    public function refreshBestRuns(?int $userId = null, int $afterCharacterId = 0, int $pauses = 0): ?BestRunsContinuation
    {
        $refreshed = 0;
        $failed    = 0;
        $skipped   = 0;

        $this->log->refreshBestRunsStart(userId: $userId, afterCharacterId: $afterCharacterId, pauses: $pauses);

        try {
            $userCharacters = $this->getCharactersQuery($userId)
                ->where('id', '>', $afterCharacterId)
                ->with(['user', 'gameServerRegion'])
                ->orderBy('id')
                ->limit(self::BATCH_SIZE)
                ->get();

            $eligibleCharacters = $this->withFeature($userCharacters);
            $pausedSeconds      = (int)Cache::get(self::PAUSED_UNTIL_CACHE_KEY, 0) - now()->getTimestamp();
            if ($eligibleCharacters->isNotEmpty() && $pausedSeconds > 0) {
                return $this->pause($afterCharacterId, $pausedSeconds, $pauses);
            }

            $deadline = now()->addSeconds(self::BATCH_SECONDS);

            foreach ($eligibleCharacters as $userCharacter) {
                if (now()->greaterThanOrEqualTo($deadline)) {
                    return new BestRunsContinuation($afterCharacterId);
                }

                $region            = $userCharacter->gameServerRegion->key;
                $regionFailuresKey = sprintf(self::REGION_FAILURES_CACHE_KEY, $region);
                $seasons           = $this->getSeasonsToRead($userCharacter->gameServerRegion, $userId !== null);
                if ($seasons->isEmpty() || (int)Cache::get($regionFailuresKey, 0) >= self::MAX_CONSECUTIVE_REGION_FAILURES) {
                    $skipped++;
                    $afterCharacterId = $userCharacter->id;

                    continue;
                }

                $result = $this->refreshCharacter($userCharacter, $seasons);

                if ($result->failure === CharacterRunsFailure::TokenRejected) {
                    return $this->pause($afterCharacterId, self::NO_TOKEN_PAUSE_SECONDS, $pauses);
                }
                if ($result->failure === CharacterRunsFailure::RateLimited) {
                    return $this->pause($afterCharacterId, $result->retryAfterSeconds ?? self::DEFAULT_PAUSE_SECONDS, $pauses);
                }

                $afterCharacterId = $userCharacter->id;

                if ($result->failure !== null && !$result->failure->isAnswer()) {
                    $failed++;
                    Cache::add($regionFailuresKey, 0, self::REGION_UNAVAILABLE_SECONDS);
                    if (Cache::increment($regionFailuresKey) === self::MAX_CONSECUTIVE_REGION_FAILURES) {
                        $this->log->refreshBestRunsRegionUnavailable(region: $region, failure: $result->failure->value);
                    }

                    continue;
                }

                Cache::forget($regionFailuresKey);
                $result->failure === null ? $refreshed++ : $skipped++;
                UserCharacter::query()
                    ->whereKey($userCharacter->id)
                    ->where('user_id', $userCharacter->user_id)
                    ->update(['best_runs_checked_at' => now()]);
            }

            return $userCharacters->count() === self::BATCH_SIZE ? new BestRunsContinuation((int)$userCharacters->max('id')) : null;
        } finally {
            if ($failed > 0) {
                $this->log->refreshBestRunsCharactersFailed(failed: $failed);
            }
            $this->log->refreshBestRunsEnd(refreshed: $refreshed, failed: $failed, skipped: $skipped);
        }
    }

    /**
     * Reads the seasons one by one and stores each, up to the first one that Blizzard gives no answer for.
     *
     * @param Collection<int, Season> $seasons
     *
     * @return CharacterTimedRunsResult The runs of the last season, or why none of the seasons, or the last one, could be read
     */
    private function refreshCharacter(UserCharacter $userCharacter, Collection $seasons): CharacterTimedRunsResult
    {
        $lastRead = null;
        $result   = new CharacterTimedRunsResult(collect());

        foreach ($seasons as $season) {
            $result = $this->requestTimedRuns($userCharacter, $season);

            if ($result->failure === null) {
                $this->storeRuns($userCharacter, $season, $result->runs);
                $lastRead = $result;
            } elseif (!$result->failure->isAnswer()) {
                return $result;
            }
        }

        return $lastRead ?? $result;
    }

    /**
     * The linked characters whose runs can matter and were not read recently.
     *
     * @return Builder<UserCharacter>
     */
    private function getCharactersQuery(?int $userId): Builder
    {
        $minimumLevel = config('keystoneguru.characters.level_cap') - config('keystoneguru.characters.listed_levels_below_cap');
        $readBefore   = now()->subMinutes($userId === null ? self::DAILY_MIN_AGE_MINUTES : self::USER_MIN_AGE_MINUTES);

        return UserCharacter::query()
            ->when($userId !== null, static fn(Builder $query) => $query->where('user_id', $userId))
            ->where('level', '>=', $minimumLevel)
            ->whereIn('game_server_region_id', array_map(
                static fn(string $region): int => GameServerRegion::ALL[$region],
                BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS,
            ))
            ->where(static fn(Builder $query) => $query
                ->whereNull('best_runs_checked_at')
                ->orWhere('best_runs_checked_at', '<', $readBefore));
    }

    /**
     * @param EloquentCollection<int, UserCharacter> $userCharacters
     *
     * @return EloquentCollection<int, UserCharacter>
     */
    private function withFeature(EloquentCollection $userCharacters): EloquentCollection
    {
        $userIds = $userCharacters
            ->pluck('user')
            ->filter()
            ->unique('id')
            ->filter(static fn(User $user): bool => PennantFeature::for($user)->active(BattleNetCharacters::class))
            ->pluck('id');

        return $userCharacters->whereIn('user_id', $userIds);
    }

    private function pause(int $afterCharacterId, int $seconds, int $pauses): ?BestRunsContinuation
    {
        $seconds = max(1, $seconds);
        Cache::put(self::PAUSED_UNTIL_CACHE_KEY, now()->getTimestamp() + $seconds, $seconds);

        if ($pauses >= self::MAX_PAUSES) {
            $this->log->refreshBestRunsGaveUp(pauses: $pauses);

            return null;
        }

        $this->log->refreshBestRunsPaused(seconds: $seconds);

        return new BestRunsContinuation($afterCharacterId, min($seconds, self::MAX_DELAY_SECONDS), $pauses + 1);
    }

    /**
     * @return Collection<int, Season>
     */
    private function getSeasonsToRead(GameServerRegion $region, bool $isWholeExpansion): Collection
    {
        $startedSeasons = $this->seasonService->getAllSeasons()
            ->filter(static fn(Season $season): bool => $season->start($region)->isPast())
            ->sortByDesc(static fn(Season $season): int => $season->start($region)->getTimestamp())
            ->values();

        $currentSeason = $startedSeasons->first();
        if ($currentSeason === null) {
            return collect();
        }

        $isNewSeason = $currentSeason->start($region)->greaterThan(now()->subDays(self::PREVIOUS_SEASON_DAYS));

        return $startedSeasons
            ->filter(static fn(Season $season, int $index): bool => $index === 0
                || ($index === 1 && $isNewSeason)
                || ($isWholeExpansion && $season->expansion_id === $currentSeason->expansion_id))
            ->filter(function (Season $season): bool {
                if (isset(Season::BLIZZARD_SEASON_IDS[$season->id])) {
                    return true;
                }
                if (Cache::add(sprintf(self::UNMAPPED_SEASON_CACHE_KEY, $season->id), true, now()->addDay())) {
                    $this->log->refreshBestRunsUnmappedSeason(seasonId: $season->id);
                }

                return false;
            })
            ->values();
    }

    private function requestTimedRuns(UserCharacter $userCharacter, Season $season): CharacterTimedRunsResult
    {
        $result = CharacterTimedRunsResult::failed(CharacterRunsFailure::TokenRejected);

        // Twice, because Blizzard can revoke a token before it expires
        for ($attempt = 0; $attempt < 2 && $result->failure === CharacterRunsFailure::TokenRejected; $attempt++) {
            $token = $this->battleNetApplicationTokenService->getToken();
            if ($token === null) {
                break;
            }

            Sleep::for(self::REQUEST_INTERVAL_MILLISECONDS)->milliseconds();
            $result = $this->battleNetProfileService->getCharacterTimedRuns(
                $userCharacter,
                Season::BLIZZARD_SEASON_IDS[$season->id],
                $token,
            );

            if ($result->failure === CharacterRunsFailure::TokenRejected) {
                $this->battleNetApplicationTokenService->forgetToken();
            }
        }

        return $result;
    }

    /**
     * @param Collection<int, CharacterTimedRun> $runs
     */
    private function storeRuns(UserCharacter $userCharacter, Season $season, Collection $runs): void
    {
        // Within the season: a dungeon that returned in a later expansion has a second row with the same challenge mode id
        /** @var array<int, int> $dungeonIds */
        $dungeonIds = $season->dungeons()->whereNotNull('challenge_mode_id')->pluck('dungeons.id', 'challenge_mode_id')->all();

        [$mappedRuns, $unmappedRuns] = $runs->partition(static fn(CharacterTimedRun $run): bool => isset($dungeonIds[$run->challengeModeId]));

        foreach ($unmappedRuns as $run) {
            if (Cache::add(sprintf(self::UNMAPPED_DUNGEON_CACHE_KEY, $season->id, $run->challengeModeId), true, now()->addDay())) {
                $this->log->refreshBestRunsUnmappedDungeon(seasonId: $season->id, challengeModeId: $run->challengeModeId);
            }
        }

        if ($mappedRuns->isEmpty()) {
            return;
        }

        DB::transaction(static function () use ($userCharacter, $season, $mappedRuns, $dungeonIds): void {
            // Locked, and gone when the user unlinked or the character moved to another user while Blizzard answered
            $lockedCharacter = UserCharacter::query()
                ->whereKey($userCharacter->id)
                ->where('user_id', $userCharacter->user_id)
                ->lockForUpdate()
                ->first(['id']);
            if ($lockedCharacter === null) {
                return;
            }

            /** @var array<int, int> $storedLevels */
            $storedLevels = UserCharacterBestRun::query()
                ->where('user_character_id', $userCharacter->id)
                ->where('season_id', $season->id)
                ->pluck('key_level', 'dungeon_id')
                ->all();

            UserCharacterBestRun::query()->upsert(
                $mappedRuns
                    ->map(static fn(CharacterTimedRun $run): array => [
                        'user_character_id' => $userCharacter->id,
                        'season_id'         => $season->id,
                        'dungeon_id'        => $dungeonIds[$run->challengeModeId],
                        'key_level'         => $run->keyLevel,
                        'completed_at'      => $run->completedAt,
                    ])
                    ->filter(static fn(array $row): bool => $row['key_level'] > ($storedLevels[$row['dungeon_id']] ?? 0))
                    ->values()
                    ->all(),
                ['user_character_id', 'season_id', 'dungeon_id'],
                ['key_level', 'completed_at'],
            );
        }, self::TRANSACTION_ATTEMPTS);
    }
}
