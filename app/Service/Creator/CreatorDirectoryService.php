<?php

namespace App\Service\Creator;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\User;
use App\Repositories\Interfaces\UserRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Creator\Dtos\CreatorStats;
use App\Service\Creator\Enums\CreatorDirectorySort;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class CreatorDirectoryService implements CreatorDirectoryServiceInterface
{
    public function __construct(
        private readonly UserRepositoryInterface $userRepository,
        private readonly CacheServiceInterface   $cacheService,
        private readonly SeasonServiceInterface  $seasonService,
    ) {
    }

    /** @return LengthAwarePaginator<int, User> */
    public function paginateCreators(
        GameVersion          $gameVersion,
        ?string              $search = null,
        ?int                 $categoryId = null,
        ?Dungeon             $dungeon = null,
        CreatorDirectorySort $sort = CreatorDirectorySort::ActiveThisSeason,
        ?int                 $perPage = null,
        ?GameServerRegion    $region = null,
    ): LengthAwarePaginator {
        $perPage ??= (int)config('keystoneguru.creators.per_page');
        $statsSeasonId = $this->getStatsSeason($gameVersion, $region)?->id;

        $builder = $dungeon === null
            ? $this->userRepository->buildListedCreatorsQuery($categoryId, $statsSeasonId, $sort)
            : $this->userRepository->buildListedCreatorsForDungeonQuery(
                $dungeon->id,
                $this->seasonService->getCurrentSeasonForDungeon($dungeon, $region)?->id,
                $categoryId,
                $statsSeasonId,
            );

        return $builder
            ->when(
                $search !== null && $search !== '',
                static fn(Builder $builder): Builder => $builder->where(
                    'users.name',
                    'like',
                    sprintf('%%%s%%', addcslashes((string)$search, '%_\\')),
                ),
            )
            ->with('socialLinks')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Cached, unlike paginateCreators(): the listed-creators aggregate is a GROUP BY over every
     * world-published route, which materialises in full before the LIMIT can take a few rows off
     * it, and the rail renders on the per-dungeon route page - one of the busiest on the site - on
     * every page of results. It does not vary by viewer, so the dungeon and season are the whole key.
     *
     * @return Collection<int, User>
     */
    public function getFeaturedCreators(Dungeon $dungeon, ?int $limit = null, ?GameServerRegion $region = null): Collection
    {
        $limit ??= (int)config('keystoneguru.creators.featured_count');
        $season = $this->seasonService->getCurrentSeasonForDungeon($dungeon, $region);

        return $this->cacheService->remember(
            sprintf('creators:featured:%d:%d:%d', $dungeon->id, $season->id ?? 0, $limit),
            function () use ($dungeon, $season, $limit): Collection {
                $featuredCreators = $this->userRepository->buildFeaturedCreatorsForDungeonQuery($dungeon->id, $season?->id)
                    ->limit($limit)
                    ->get();

                // One creator is not a selection; the rail would read as an advert for them
                return $featuredCreators->count() < (int)config('keystoneguru.creators.featured_min_count')
                    ? new Collection()
                    : $featuredCreators;
            },
            config('keystoneguru.creators.featured_ttl'),
        );
    }

    public function getCreatorStats(User $user, GameVersion $gameVersion, ?GameServerRegion $region = null): CreatorStats
    {
        $season = $this->getStatsSeason($gameVersion, $region);

        return CreatorStats::fromAttributes(
            $this->userRepository->getCreatorStatsAttributes($user->id, $season?->id),
            $season,
        );
    }

    public function getStatsSeason(GameVersion $gameVersion, ?GameServerRegion $region = null): ?Season
    {
        return $gameVersion->has_seasons
            ? $this->seasonService->getCurrentSeason(null, $region)
            : null;
    }
}
