<?php

namespace App\Service\UserCharacter;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserCharacter;
use App\Models\UserCharacterSeasonScore;
use App\Repositories\Interfaces\UserCharacterRepositoryInterface;
use App\Repositories\Interfaces\UserCharacterSeasonScoreRepositoryInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\UserCharacter\Dtos\PublicCharacterScore;
use Illuminate\Support\Collection;

class UserCharacterScoreService implements UserCharacterScoreServiceInterface
{
    /** The part of the previous season's score from which the current one replaces it, the default of Raider.IO's addon. */
    private const float PREVIOUS_SEASON_BREAKPOINT = 0.9;

    public function __construct(
        private readonly UserCharacterRepositoryInterface            $userCharacterRepository,
        private readonly UserCharacterSeasonScoreRepositoryInterface $userCharacterSeasonScoreRepository,
        private readonly SeasonServiceInterface                      $seasonService,
    ) {
    }

    public function getPublicCharacterScores(Collection $userIds): array
    {
        $userCharacters = $userIds->isEmpty() ? collect() : $this->userCharacterRepository->getPublicCharacters($userIds);
        if ($userCharacters->isEmpty()) {
            return [];
        }

        $seasonsByRegion = $userCharacters
            ->map(static fn(UserCharacter $userCharacter): GameServerRegion => $userCharacter->gameServerRegion)
            ->keyBy('id')
            ->map(fn(GameServerRegion $region): Collection => $this->getSeasonsToShow($region));
        $scoresByCharacter = $this->userCharacterSeasonScoreRepository->getScoresBySeason(
            $userCharacters->pluck('id')->values(),
            $seasonsByRegion->flatten()->pluck('id')->unique()->values(),
        );

        $publicScores = [];
        foreach ($userCharacters as $userId => $userCharacter) {
            /** @var Collection<int, Season> $seasons */
            $seasons = $seasonsByRegion->get($userCharacter->game_server_region_id, collect());
            $scores  = $scoresByCharacter->get($userCharacter->id, collect());

            $publicScore = $this->getScoreToShow($userCharacter, $scores->get($seasons->get(0)?->id), $scores->get($seasons->get(1)?->id));
            if ($publicScore !== null) {
                $publicScores[$userId] = $publicScore;
            }
        }

        return $publicScores;
    }

    /**
     * @return Collection<int, Season> The current season, and the one before it while its score can still show
     */
    private function getSeasonsToShow(GameServerRegion $region): Collection
    {
        $startedSeasons = $this->seasonService->getStartedSeasons($region);
        $isNewSeason    = $startedSeasons->first()?->start($region)->greaterThan(now()->subDays(self::PREVIOUS_SEASON_SCORE_DAYS)) ?? false;

        return $startedSeasons->take($isNewSeason ? 2 : 1);
    }

    private function getScoreToShow(
        UserCharacter             $userCharacter,
        ?UserCharacterSeasonScore $current,
        ?UserCharacterSeasonScore $previous,
    ): ?PublicCharacterScore {
        $isOfPreviousSeason = $previous !== null && ($current->score ?? 0.0) < $previous->score * self::PREVIOUS_SEASON_BREAKPOINT;
        $shown              = $isOfPreviousSeason ? $previous : $current;

        return $shown === null ? null : new PublicCharacterScore(
            $shown->score,
            $shown->color,
            $userCharacter->getRaiderIOProfileUrl(),
            $isOfPreviousSeason,
        );
    }
}
