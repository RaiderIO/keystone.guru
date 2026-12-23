<?php

namespace App\Service\UserCharacter;

use App\Features\BattleNetCharacters;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\Enums\BestRunsOutcome;
use App\Service\UserCharacter\Logging\UserCharacterBestRunsServiceLoggingInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature as PennantFeature;

class UserCharacterBestRunsService implements UserCharacterBestRunsServiceInterface
{
    private const int BATCH_SIZE = 25;

    /** A batch starts no new character after this long, so that other jobs on the queue get their turn. */
    private const int BATCH_SECONDS = 10;

    /** At most two requests a second; Raider.IO allows 300 a minute without an API key. */
    private const int REQUEST_INTERVAL_MILLISECONDS = 500;

    /** Raider.IO is down, or refuses us, when this many characters in a row fail. */
    private const int MAX_FAILURES_IN_A_ROW = 5;

    /** From this many characters whose answers are all unusable, it is our reading and not a single odd character. */
    private const int MIN_UNUSABLE_FOR_ERROR = 3;

    /** Raider.IO gives the same answer for this long. */
    private const int MIN_AGE_MINUTES = 5;

    /** For this long after a season starts, the last runs of the season before it are still read. */
    private const int PREVIOUS_SEASON_DAYS = 7;

    private const int TRANSACTION_ATTEMPTS = 3;

    public function __construct(
        private readonly RaiderIOApiServiceInterface                  $raiderIOApiService,
        private readonly SeasonServiceInterface                       $seasonService,
        private readonly UserCharacterBestRunsServiceLoggingInterface $log,
    ) {
    }

    public function refreshBestRuns(BestRunsPass $pass): ?BestRunsPass
    {
        $pass           = clone $pass;
        $deadline       = now()->addSeconds(self::BATCH_SECONDS);
        $userCharacters = $this->getCharactersQuery($pass->userId)
            ->where('id', '>', $pass->lastCharacterId)
            ->with(['user', 'gameServerRegion', 'characterClass'])
            ->orderBy('id')
            ->limit(self::BATCH_SIZE)
            ->get();

        if ($userCharacters->isEmpty()) {
            return $this->endPass($pass);
        }

        foreach ($userCharacters as $userCharacter) {
            if (now()->greaterThanOrEqualTo($deadline)) {
                break;
            }

            $pass->add($this->refreshCharacter($userCharacter, $pass));
            $pass->lastCharacterId = $userCharacter->id;

            if ($pass->failuresInARow >= self::MAX_FAILURES_IN_A_ROW) {
                return $this->endPass($pass, isStopped: true);
            }
        }

        return $pass;
    }

    private function refreshCharacter(UserCharacter $userCharacter, BestRunsPass $pass): BestRunsOutcome
    {
        if (!PennantFeature::for($userCharacter->user)->active(BattleNetCharacters::class)) {
            return BestRunsOutcome::Skipped;
        }

        $outcome          = BestRunsOutcome::WithoutRuns;
        $isWholeExpansion = $pass->userId !== null || $userCharacter->best_runs_checked_at === null;

        foreach ($this->getSeasonsToRead($userCharacter->gameServerRegion, $isWholeExpansion) as $season) {
            Sleep::for(self::REQUEST_INTERVAL_MILLISECONDS)->milliseconds();
            $result = $this->raiderIOApiService->getCharacterTimedRuns($userCharacter, $season);

            if ($result->failure !== null) {
                return match ($result->failure) {
                    CharacterTimedRunsFailure::NotFound      => BestRunsOutcome::NotFound,
                    CharacterTimedRunsFailure::RequestFailed => BestRunsOutcome::Failed,
                    CharacterTimedRunsFailure::Unusable      => BestRunsOutcome::Unusable,
                };
            }

            // The only sign that a name went to another character, as the answer has no character id
            if ($result->classSlug !== $userCharacter->characterClass->slug) {
                return BestRunsOutcome::OtherClass;
            }

            if ($this->storeRuns($userCharacter, $season, $result->runs, $pass)) {
                $outcome = BestRunsOutcome::WithRuns;
            } elseif ($outcome === BestRunsOutcome::WithoutRuns && $result->runs->isNotEmpty()) {
                $outcome = BestRunsOutcome::Unusable;
            }
        }

        if ($outcome !== BestRunsOutcome::Unusable) {
            UserCharacter::query()
                ->whereKey($userCharacter->id)
                ->where('user_id', $userCharacter->user_id)
                ->where('name', $userCharacter->name)
                ->update(['best_runs_checked_at' => now()]);
        }

        return $outcome;
    }

    /**
     * Logs what came of the whole pass, at the level it deserves.
     *
     * @return null As there is no next batch
     */
    private function endPass(BestRunsPass $pass, bool $isStopped = false): null
    {
        $isUnusable = $pass->getCount(BestRunsOutcome::WithRuns) === 0
            && $pass->getCount(BestRunsOutcome::Unusable) >= self::MIN_UNUSABLE_FOR_ERROR;

        if ($isUnusable) {
            $this->log->refreshBestRunsUnusable(
                userId: $pass->userId,
                counts: $pass->counts,
                stopped: $isStopped,
                unknownChallengeModeIds: $pass->unknownChallengeModeIds,
            );
        } elseif ($isStopped || $pass->unknownChallengeModeIds !== []) {
            $this->log->refreshBestRunsIncomplete(
                userId: $pass->userId,
                counts: $pass->counts,
                stopped: $isStopped,
                unknownChallengeModeIds: $pass->unknownChallengeModeIds,
            );
        } else {
            $this->log->refreshBestRunsFinished(userId: $pass->userId, counts: $pass->counts);
        }

        return null;
    }

    /**
     * The linked characters whose runs can matter and that were not read just now.
     *
     * @return Builder<UserCharacter>
     */
    private function getCharactersQuery(?int $userId): Builder
    {
        $minimumLevel = config('keystoneguru.characters.level_cap') - config('keystoneguru.characters.listed_levels_below_cap');

        return UserCharacter::query()
            ->when($userId !== null, static fn(Builder $query) => $query->where('user_id', $userId))
            ->where('level', '>=', $minimumLevel)
            ->whereIn('game_server_region_id', array_map(
                static fn(string $region): int => GameServerRegion::ALL[$region],
                BattleNetProfileServiceInterface::ACCOUNT_PROFILE_REGIONS,
            ))
            ->where(static fn(Builder $query) => $query
                ->whereNull('best_runs_checked_at')
                ->orWhere('best_runs_checked_at', '<', now()->subMinutes(self::MIN_AGE_MINUTES)));
    }

    /**
     * @return Collection<int, Season> The newest first
     */
    private function getSeasonsToRead(GameServerRegion $region, bool $isWholeExpansion): Collection
    {
        $startedSeasons = $this->seasonService->getAllSeasons()
            ->filter(static fn(Season $season): bool => $season->start($region)->isPast())
            ->sortByDesc(static fn(Season $season): int => $season->start($region)->getTimestamp())
            ->values();

        $currentSeason = $startedSeasons->first();
        $isNewSeason   = $currentSeason?->start($region)->greaterThan(now()->subDays(self::PREVIOUS_SEASON_DAYS));

        return $startedSeasons
            ->filter(static fn(Season $season, int $index): bool => $index === 0
                || ($index === 1 && $isNewSeason)
                || ($isWholeExpansion && $season->expansion_id === $currentSeason?->expansion_id))
            ->values();
    }

    /**
     * @param Collection<int, CharacterTimedRun> $runs
     *
     * @return bool Whether any of the runs could be stored, also when none was higher than the stored one
     */
    private function storeRuns(UserCharacter $userCharacter, Season $season, Collection $runs, BestRunsPass $pass): bool
    {
        // Raider.IO can also answer with runs of the season it calls the current one
        $seasonStart = $season->start($userCharacter->gameServerRegion);
        $seasonEnd   = $this->seasonService->getSeasonEnd($season, $userCharacter->gameServerRegion);
        $runs        = $runs->filter(static fn(CharacterTimedRun $run): bool => $run->completedAt->greaterThanOrEqualTo($seasonStart)
            && ($seasonEnd === null || $run->completedAt->lessThan($seasonEnd)));

        // Within the season: a dungeon that returned in a later expansion has a second row with the same challenge mode id
        /** @var array<int, int> $dungeonIds */
        $dungeonIds = $season->dungeons()->whereNotNull('challenge_mode_id')->pluck('dungeons.id', 'challenge_mode_id')->all();

        [$mappedRuns, $unmappedRuns]   = $runs->partition(static fn(CharacterTimedRun $run): bool => isset($dungeonIds[$run->challengeModeId]));
        $pass->unknownChallengeModeIds = array_values(array_unique([...$pass->unknownChallengeModeIds, ...$unmappedRuns->pluck('challengeModeId')]));

        if ($mappedRuns->isEmpty()) {
            return false;
        }

        $rows = $mappedRuns
            // The highest of a dungeon is last, and the last one is kept
            ->sortBy('keyLevel')
            ->keyBy('challengeModeId')
            ->map(static fn(CharacterTimedRun $run): array => [
                'user_character_id' => $userCharacter->id,
                'season_id'         => $season->id,
                'dungeon_id'        => $dungeonIds[$run->challengeModeId],
                'key_level'         => $run->keyLevel,
                'completed_at'      => $run->completedAt,
            ]);

        DB::transaction(static function () use ($userCharacter, $season, $rows): void {
            // Locked, and gone when the user unlinked, or the character moved to another user or name, while Raider.IO answered
            $lockedCharacter = UserCharacter::query()
                ->whereKey($userCharacter->id)
                ->where('user_id', $userCharacter->user_id)
                ->where('name', $userCharacter->name)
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
                $rows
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
