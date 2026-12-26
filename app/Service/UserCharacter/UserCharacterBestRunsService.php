<?php

namespace App\Service\UserCharacter;

use App\Features\BattleNetCharacters;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Models\UserCharacterSeasonScore;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use App\Service\RaiderIO\Dtos\CharacterScore;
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

    /** After this many pauses the rest is left to the next day. */
    private const int MAX_PAUSES = 3;

    /** From this many characters whose answers are all unusable, it is our reading and not a single odd character. */
    private const int MIN_UNUSABLE_FOR_ERROR = 3;

    /** Raider.IO gives the same answer for this long. */
    private const int MIN_AGE_MINUTES = 5;

    /** Raider.IO can start a season this much later than we do, and counts the runs until then as the season before. */
    private const int SEASON_START_DIFFERENCE_DAYS = 9;

    /** For this long after a season starts, the season before it is still read: two daily passes after its last runs. */
    private const int PREVIOUS_SEASON_DAYS = self::SEASON_START_DIFFERENCE_DAYS + 2;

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
        $userCharacters = $this->getCharactersQuery($pass)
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

            $pass->add($userCharacter->id, $this->refreshCharacter($userCharacter, $pass));

            if ($pass->failuresInARow >= self::MAX_FAILURES_IN_A_ROW) {
                if ($pass->pauses >= self::MAX_PAUSES) {
                    return $this->endPass($pass, isStopped: true);
                }

                $pass->pause();

                return $pass;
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

        $startedSeasons = $this->seasonService->getStartedSeasons($userCharacter->gameServerRegion);

        foreach ($this->getSeasonsToRead($startedSeasons, $userCharacter->gameServerRegion, $isWholeExpansion) as $index => $season) {
            // One request answers with the scores of every season
            $scoreSeasons = $index === 0 ? $startedSeasons : collect();

            Sleep::for(self::REQUEST_INTERVAL_MILLISECONDS)->milliseconds();
            $result = $this->raiderIOApiService->getCharacterTimedRuns($userCharacter, $season, $scoreSeasons);

            // Its owner can have made the profile private on Raider.IO, or the name can be another character's now
            $isOtherClass = $result->failure === null && $result->classSlug !== $userCharacter->characterClass->slug;
            if ($result->failure === CharacterTimedRunsFailure::NotFound || $isOtherClass) {
                $this->storeScores($userCharacter, collect());
            }

            if ($result->failure !== null) {
                return match ($result->failure) {
                    CharacterTimedRunsFailure::NotFound      => BestRunsOutcome::NotFound,
                    CharacterTimedRunsFailure::RequestFailed => BestRunsOutcome::Failed,
                    CharacterTimedRunsFailure::Unusable      => BestRunsOutcome::Unusable,
                };
            }

            // The only sign that a name went to another character, as the answer has no character id
            if ($isOtherClass) {
                return BestRunsOutcome::OtherClass;
            }

            if ($scoreSeasons->isNotEmpty()) {
                $this->storeScores($userCharacter, $result->scores);
            }

            $runs = $this->withoutRunsOfUndecidedSeason($season, $userCharacter->gameServerRegion, $result->runs);

            if ($this->storeRuns($userCharacter, $season, $runs, $pass)) {
                $outcome = BestRunsOutcome::WithRuns;
            } elseif ($outcome === BestRunsOutcome::WithoutRuns && $runs->isNotEmpty()) {
                $outcome = BestRunsOutcome::Unusable;
            }
        }

        if ($outcome !== BestRunsOutcome::Unusable) {
            $this->getUnchangedCharacterQuery($userCharacter)->update(['best_runs_checked_at' => now()]);
        }

        return $outcome;
    }

    /**
     * Replaces every stored score of the character.
     *
     * @param Collection<int, CharacterScore> $scores By season id
     */
    private function storeScores(UserCharacter $userCharacter, Collection $scores): void
    {
        $rows = $scores->map(static fn(CharacterScore $score, int $seasonId): array => [
            'user_character_id' => $userCharacter->id,
            'season_id'         => $seasonId,
            'score'             => $score->score,
            'color'             => $score->color,
        ]);

        DB::transaction(function () use ($userCharacter, $rows): void {
            if ($this->getUnchangedCharacterQuery($userCharacter)->lockForUpdate()->first(['id']) === null) {
                return;
            }

            UserCharacterSeasonScore::query()
                ->where('user_character_id', $userCharacter->id)
                ->whereNotIn('season_id', $rows->keys())
                ->delete();
            UserCharacterSeasonScore::query()->upsert($rows->values()->all(), ['user_character_id', 'season_id'], ['score', 'color']);
        }, self::TRANSACTION_ATTEMPTS);
    }

    /**
     * Finds nothing when the user unlinked, or the character moved to another user or name, while Raider.IO answered.
     *
     * @return Builder<UserCharacter>
     */
    private function getUnchangedCharacterQuery(UserCharacter $userCharacter): Builder
    {
        return UserCharacter::query()
            ->whereKey($userCharacter->id)
            ->where('user_id', $userCharacter->user_id)
            ->where('name', $userCharacter->name);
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
                onlyPatrons: $pass->onlyPatrons,
                counts: $pass->counts,
                stopped: $isStopped,
                unknownChallengeModeIds: $pass->unknownChallengeModeIds,
            );
        } elseif ($isStopped || $pass->unknownChallengeModeIds !== []) {
            $this->log->refreshBestRunsIncomplete(
                userId: $pass->userId,
                onlyPatrons: $pass->onlyPatrons,
                counts: $pass->counts,
                stopped: $isStopped,
                unknownChallengeModeIds: $pass->unknownChallengeModeIds,
            );
        } else {
            $this->log->refreshBestRunsFinished(userId: $pass->userId, onlyPatrons: $pass->onlyPatrons, counts: $pass->counts);
        }

        return null;
    }

    /**
     * The linked characters whose runs can matter and that were not read just now.
     *
     * @return Builder<UserCharacter>
     */
    private function getCharactersQuery(BestRunsPass $pass): Builder
    {
        $minimumLevel = config('keystoneguru.characters.level_cap') - config('keystoneguru.characters.listed_levels_below_cap');

        return UserCharacter::query()
            ->when($pass->userId !== null, static fn(Builder $query) => $query->where('user_id', $pass->userId))
            ->when($pass->onlyPatrons, static fn(Builder $query) => $query->whereHas('user.patreonUserLink.patreonUserBenefits'))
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
     * The seasons to read the runs of.
     *
     * @param  Collection<int, Season> $startedSeasons The newest first
     * @return Collection<int, Season> The newest first
     */
    private function getSeasonsToRead(Collection $startedSeasons, GameServerRegion $region, bool $isWholeExpansion): Collection
    {
        $currentSeason = $startedSeasons->first();
        $isNewSeason   = $currentSeason?->start($region)->greaterThan(now()->subDays(self::PREVIOUS_SEASON_DAYS));

        return $startedSeasons
            ->filter(static fn(Season $season, int $index): bool => $index === 0
                || ($index === 1 && $isNewSeason)
                || ($isWholeExpansion && $season->expansion_id === $currentSeason?->expansion_id))
            ->values();
    }

    /**
     * As long as Raider.IO may not have started the season yet, its answer can hold runs it counts as the season before.
     * Those are in the answer for that season. A run in a dungeon of both seasons can be either, so it waits until
     * Raider.IO has started this one too: it is still in the answer then.
     *
     * @param Collection<int, CharacterTimedRun> $runs
     *
     * @return Collection<int, CharacterTimedRun>
     */
    private function withoutRunsOfUndecidedSeason(Season $season, GameServerRegion $region, Collection $runs): Collection
    {
        $seasonStart = $season->start($region);
        if ($seasonStart->lessThanOrEqualTo(now()->subDays(self::SEASON_START_DIFFERENCE_DAYS))) {
            return $runs;
        }

        $challengeModeIds = $this->seasonService->getAllSeasons()
            ->filter(static fn(Season $candidate): bool => $candidate->start($region)->lessThan($seasonStart))
            ->sortByDesc(static fn(Season $candidate): int => $candidate->start($region)->getTimestamp())
            ->first()
            ?->dungeons()->whereNotNull('challenge_mode_id')->pluck('challenge_mode_id') ?? collect();

        return $runs->reject(static fn(CharacterTimedRun $run): bool => $challengeModeIds->contains($run->challengeModeId));
    }

    /**
     * @param Collection<int, CharacterTimedRun> $runs
     *
     * @return bool Whether any of the runs could be stored, also when none was higher than the stored one
     */
    private function storeRuns(UserCharacter $userCharacter, Season $season, Collection $runs, BestRunsPass $pass): bool
    {
        // Raider.IO can also answer with runs of the season it calls the current one
        $seasonStart       = $season->start($userCharacter->gameServerRegion);
        $seasonEnd         = $this->seasonService->getSeasonEnd($season, $userCharacter->gameServerRegion);
        $raiderIOSeasonEnd = $seasonEnd?->copy()->addDays(self::SEASON_START_DIFFERENCE_DAYS);
        $runs              = $runs->filter(static function (CharacterTimedRun $run) use ($seasonStart, $seasonEnd, $raiderIOSeasonEnd): bool {
            $end = $run->isOfRequestedSeason ? $raiderIOSeasonEnd : $seasonEnd;

            return $run->completedAt->greaterThanOrEqualTo($seasonStart) && ($end === null || $run->completedAt->lessThan($end));
        });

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

        DB::transaction(function () use ($userCharacter, $season, $rows): void {
            $lockedCharacter = $this->getUnchangedCharacterQuery($userCharacter)->lockForUpdate()->first(['id']);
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
