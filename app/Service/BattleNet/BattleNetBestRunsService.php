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
use App\Service\BattleNet\Dtos\BestRunsPass;
use App\Service\BattleNet\Dtos\CharacterRefreshResult;
use App\Service\BattleNet\Dtos\CharacterRunsFailure;
use App\Service\BattleNet\Dtos\CharacterTimedRun;
use App\Service\BattleNet\Dtos\CharacterTimedRunsResult;
use App\Service\BattleNet\Logging\BattleNetBestRunsServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature as PennantFeature;

class BattleNetBestRunsService implements BattleNetBestRunsServiceInterface
{
    /** The unix time until which no refresh may call Blizzard. */
    public const string PAUSED_UNTIL_CACHE_KEY = 'battlenet:best_runs:paused_until';

    /** The unix time until which a region that keeps failing is left alone. */
    private const string REGION_BLOCKED_UNTIL_CACHE_KEY = 'battlenet:best_runs:region_blocked_until:%s';

    /** How many characters in a row failed in a region. In the cache, as slow failures are spread over several batches. */
    private const string REGION_FAILURES_CACHE_KEY = 'battlenet:best_runs:region_failures:%s';

    /** Set for a day after an id without a counterpart was logged, as every character has the same ones. */
    private const string UNMAPPED_SEASON_CACHE_KEY = 'battlenet:best_runs:unmapped_season:%d';

    private const string UNMAPPED_DUNGEON_CACHE_KEY = 'battlenet:best_runs:unmapped_dungeon:%d:%d';

    private const int BATCH_SIZE = 100;

    /** A batch starts no new character after this long, so that other jobs on the queue get their turn. */
    private const int BATCH_SECONDS = 8;

    /** At most five requests a second, half of the 36,000 an hour Blizzard allows the whole application. */
    private const int REQUEST_INTERVAL_MILLISECONDS = 200;

    /** SQS cannot delay a job any longer. */
    private const int MAX_DELAY_SECONDS = 900;

    private const int DEFAULT_PAUSE_SECONDS = 60;

    /** However long Blizzard asks to wait. */
    private const int MAX_PAUSE_SECONDS = 3 * 60 * 60;

    private const int NO_TOKEN_PAUSE_SECONDS = 300;

    private const int MAX_PAUSES = 5;

    private const int MAX_CONSECUTIVE_REGION_FAILURES = 3;

    private const int REGION_BLOCKED_SECONDS = 900;

    /** From this many characters with runs that all turn out unusable, it is our reading and not a renamed character. */
    private const int MIN_UNUSABLE_FOR_ERROR = 3;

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

    public function refreshBestRuns(BestRunsPass $pass): ?BestRunsContinuation
    {
        $pass = clone $pass;
        $this->log->refreshBestRunsStart(userId: $pass->userId, startedAt: $pass->startedAt, pauses: $pass->pauses);

        try {
            $pausedSeconds = (int)Cache::get(self::PAUSED_UNTIL_CACHE_KEY, 0) - now()->getTimestamp();
            if ($pausedSeconds > 0) {
                return new BestRunsContinuation($pass, min($pausedSeconds, self::MAX_DELAY_SECONDS));
            }

            $blockedRegions = $this->getBlockedRegions();
            $charactersLeft = $this->getCharactersQuery($pass->userId)
                ->where(static fn(Builder $query) => $query
                    ->whereNull('best_runs_attempted_at')
                    ->orWhere('best_runs_attempted_at', '<', Carbon::createFromTimestamp($pass->startedAt)));

            // The longest untried first, so that whatever stopped an earlier pass does not keep the same ones waiting
            $userCharacters = $charactersLeft->clone()
                ->whereNotIn('game_server_region_id', array_keys($blockedRegions))
                ->with(['user', 'gameServerRegion'])
                ->orderBy('best_runs_attempted_at')
                ->orderBy('id')
                ->limit(self::BATCH_SIZE)
                ->get();

            return match (true) {
                $userCharacters->isNotEmpty()                       => $this->refreshBatch($pass, $userCharacters),
                $blockedRegions !== [] && $charactersLeft->exists() => $this->waitForBlizzard($pass, min($blockedRegions)),
                default                                             => $this->endPass($pass),
            };
        } finally {
            $this->log->refreshBestRunsEnd();
        }
    }

    /**
     * @param EloquentCollection<int, UserCharacter> $userCharacters
     */
    private function refreshBatch(BestRunsPass $pass, EloquentCollection $userCharacters): ?BestRunsContinuation
    {
        $eligibleCharacters = $this->withFeature($userCharacters);
        $withoutFeature     = $userCharacters->except($eligibleCharacters->modelKeys());
        $pass->skipped += $withoutFeature->count();
        UserCharacter::query()->whereKey($withoutFeature->modelKeys())->update(['best_runs_attempted_at' => now()]);

        $deadline = now()->addSeconds(self::BATCH_SECONDS);

        foreach ($eligibleCharacters as $userCharacter) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                break;
            }
            if (isset($this->getBlockedRegions()[$userCharacter->game_server_region_id])) {
                continue;
            }

            $isWholeExpansion = $pass->userId !== null || $userCharacter->best_runs_history_checked_at === null;
            $seasons          = $this->getSeasonsToRead($userCharacter->gameServerRegion, $isWholeExpansion);
            $characterQuery   = UserCharacter::query()->whereKey($userCharacter->id)->where('user_id', $userCharacter->user_id);

            // Before asking, so that a character on which the job crashes is not the first one again after the retry
            $characterQuery->clone()->update(['best_runs_attempted_at' => now()]);

            if ($seasons->isEmpty()) {
                $pass->skipped++;

                continue;
            }

            $result = $this->refreshCharacter($userCharacter, $seasons);

            if ($result->failure?->isRefusal()) {
                $characterQuery->clone()->update(['best_runs_attempted_at' => $userCharacter->best_runs_attempted_at]);

                return $this->pauseEveryPass($pass, $result->failure === CharacterRunsFailure::RateLimited
                    ? $result->retryAfterSeconds ?? self::DEFAULT_PAUSE_SECONDS
                    : self::NO_TOKEN_PAUSE_SECONDS);
            }

            if ($result->isUsable) {
                $pass->usable++;
            } elseif ($result->isUnusable) {
                $pass->unusable++;
            }

            $this->countForRegion($userCharacter->gameServerRegion->key, $result->failure);

            if ($result->failure !== null) {
                $pass->failed++;
                if ($isWholeExpansion) {
                    $characterQuery->clone()->update(['best_runs_history_checked_at' => null]);
                }

                continue;
            }

            $pass->answered++;
            $pass->pauses = 0;
            $characterQuery->clone()->update([
                'best_runs_checked_at' => now(),
                ...($isWholeExpansion ? ['best_runs_history_checked_at' => now()] : []),
            ]);
        }

        return new BestRunsContinuation($pass);
    }

    /**
     * Reads the seasons one by one and stores each. One that fails does not keep the others from being read, unless
     * Blizzard refuses everything.
     *
     * @param Collection<int, Season> $seasons
     */
    private function refreshCharacter(UserCharacter $userCharacter, Collection $seasons): CharacterRefreshResult
    {
        $isUsable   = false;
        $isUnusable = false;
        $failure    = null;

        foreach ($seasons as $season) {
            $result = $this->requestTimedRuns($userCharacter, $season);

            if ($result->failure?->isRefusal()) {
                return new CharacterRefreshResult($isUsable, $isUnusable, $result->failure, $result->retryAfterSeconds);
            }

            if ($result->failure === null) {
                $hasStorableRun = $this->storeRuns($userCharacter, $season, $result->runs);
                $isUsable       = $isUsable || $hasStorableRun;
                $isUnusable     = $isUnusable || (!$hasStorableRun && $result->runs->isNotEmpty());

                continue;
            }

            $isUnusable = $isUnusable || in_array($result->failure, [CharacterRunsFailure::OtherCharacter, CharacterRunsFailure::UnreadableAnswer], true);
            if (!$result->failure->isAnswer()) {
                $failure = $result->failure;
            }
        }

        return new CharacterRefreshResult($isUsable, $isUnusable, $failure);
    }

    /**
     * @return array<int, int> The seconds that each region is still left alone, by GameServerRegion::$id
     */
    private function getBlockedRegions(): array
    {
        $blockedRegions = [];
        foreach (BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS as $region) {
            $seconds = (int)Cache::get(sprintf(self::REGION_BLOCKED_UNTIL_CACHE_KEY, $region), 0) - now()->getTimestamp();
            if ($seconds > 0) {
                $blockedRegions[GameServerRegion::ALL[$region]] = $seconds;
            }
        }

        return $blockedRegions;
    }

    private function countForRegion(string $region, ?CharacterRunsFailure $failure): void
    {
        $failuresKey = sprintf(self::REGION_FAILURES_CACHE_KEY, $region);
        if ($failure === null) {
            Cache::forget($failuresKey);

            return;
        }

        Cache::add($failuresKey, 0, self::REGION_BLOCKED_SECONDS);
        if (Cache::increment($failuresKey) >= self::MAX_CONSECUTIVE_REGION_FAILURES) {
            Cache::forget($failuresKey);
            Cache::put(
                sprintf(self::REGION_BLOCKED_UNTIL_CACHE_KEY, $region),
                now()->getTimestamp() + self::REGION_BLOCKED_SECONDS,
                self::REGION_BLOCKED_SECONDS,
            );
            $this->log->refreshBestRunsRegionBlocked(region: $region, failure: $failure->value);
        }
    }

    private function pauseEveryPass(BestRunsPass $pass, int $seconds): ?BestRunsContinuation
    {
        $seconds = min(max(1, $seconds), self::MAX_PAUSE_SECONDS);
        Cache::put(self::PAUSED_UNTIL_CACHE_KEY, now()->getTimestamp() + $seconds, $seconds);

        return $this->waitForBlizzard($pass, $seconds);
    }

    private function waitForBlizzard(BestRunsPass $pass, int $seconds): ?BestRunsContinuation
    {
        $pass->pauses++;
        if ($pass->pauses > self::MAX_PAUSES) {
            return $this->endPass($pass, gaveUp: true);
        }

        $this->log->refreshBestRunsPaused(seconds: $seconds);

        return new BestRunsContinuation($pass, min($seconds, self::MAX_DELAY_SECONDS));
    }

    /**
     * Logs what came of the whole pass, at the level it deserves.
     *
     * @return null As there is no next batch
     */
    private function endPass(BestRunsPass $pass, bool $gaveUp = false): null
    {
        $counts = [
            'answered' => $pass->answered,
            'failed'   => $pass->failed,
            'skipped'  => $pass->skipped,
            'usable'   => $pass->usable,
            'unusable' => $pass->unusable,
        ];

        match (true) {
            $pass->usable === 0 && $pass->unusable >= self::MIN_UNUSABLE_FOR_ERROR       => $this->log->refreshBestRunsPassUnusable(counts: $counts, gaveUp: $gaveUp),
            $gaveUp || $pass->failed > 0 || ($pass->answered > 0 && $pass->usable === 0) => $this->log->refreshBestRunsPassIncomplete(counts: $counts, gaveUp: $gaveUp),
            default                                                                      => $this->log->refreshBestRunsPassFinished(counts: $counts, gaveUp: $gaveUp),
        };

        return null;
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
     *
     * @return bool Whether any of the runs is of a dungeon we know, also when none was higher than the stored one
     */
    private function storeRuns(UserCharacter $userCharacter, Season $season, Collection $runs): bool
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
            return false;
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

        return true;
    }
}
