<?php

namespace App\Logic\MapContext\Map;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\DungeonStart\Dtos\DungeonStartNavigation;
use App\Service\DungeonStart\DungeonStartNavigationServiceInterface;
use App\Service\DungeonTransport\Dtos\DungeonTransportNavigation;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use App\Service\Season\Dtos\SeasonWeek;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Override;

/**
 * Class MapContextDungeonExplore
 *
 * @author  Wouter
 *
 * @since   28/08/2023
 */
class MapContextDungeonExplore extends MapContextMappingVersion
{
    public function __construct(
        CacheServiceInterface                                       $cacheService,
        CoordinatesServiceInterface                                 $coordinatesService,
        private readonly SeasonServiceInterface                     $seasonService,
        private readonly SeasonAffixGroupServiceInterface           $seasonAffixGroupService,
        private readonly DungeonStartNavigationServiceInterface     $dungeonStartNavigationService,
        private readonly DungeonTransportNavigationServiceInterface $dungeonTransportNavigationService,
        Dungeon                                                     $dungeon,
        MappingVersion                                              $mappingVersion,
        string                                                      $mapFacadeStyle,
        private readonly GameServerRegion                           $region,
        private readonly ?GameVersion                               $navigationGameVersion = null,
        private readonly ?int                                       $focusedDungeonTransportId = null,
    ) {
        parent::__construct($cacheService, $coordinatesService, $dungeon, $mappingVersion, $mapFacadeStyle);
    }

    /**
     * @return array<int, mixed>
     */
    public function getVisibleFloors(): array
    {
        return $this->dungeon->floorsForMapFacade(
            $this->mappingVersion,
            $this->mapFacadeStyle === User::MAP_FACADE_STYLE_FACADE,
            true,
        )->active()->displayOrdered()->get()->toArray();
    }

    public function getType(): string
    {
        return 'dungeonExplore';
    }

    public function getEchoChannelName(): string
    {
        return sprintf('%s-dungeon-explore.%s', config('app.type'), $this->dungeon->getRouteKey());
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getEnemies(): ?array
    {
        // Do not override the enemies
        return null;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function toArray(): array
    {
        $activeSeason = $this->seasonService->getActiveSeasonForDungeon($this->dungeon, $this->region);

        return array_merge(parent::toArray(), [
            'featuredAffixes'            => $activeSeason == null ? [] : $this->seasonAffixGroupService->getFeaturedAffixes($activeSeason),
            'seasonWeeks'                => $this->getSeasonWeeks(),
            'dungeonStartNavigation'     => $this->getDungeonStartNavigation(),
            'dungeonTransportNavigation' => $this->getDungeonTransportNavigation(),
            'focusedDungeonTransportId'  => $this->focusedDungeonTransportId,
        ]);
    }

    /**
     * Where each navigable dungeon start leads, keyed by dungeon start id. The url resolves the destination again on
     * click, so it is never stale.
     *
     * @return array<int, array{backLink: bool, dungeonName: string, url: string}>
     */
    private function getDungeonStartNavigation(): array
    {
        $gameVersion = $this->navigationGameVersion;
        if ($gameVersion === null) {
            return [];
        }

        return $this->dungeonStartNavigationService
            ->getNavigationsForMappingVersion($this->mappingVersion, $gameVersion)
            ->map(static fn(DungeonStartNavigation $navigation, int $dungeonStartId): array => [
                'backLink'    => $navigation->isBackLink,
                'dungeonName' => $navigation->dungeon->name,
                'url'         => route('dungeon.explore.gameversion.start.navigate', [
                    'gameVersion'  => $gameVersion,
                    'dungeonStart' => $dungeonStartId,
                ]),
            ])
            ->all();
    }

    /**
     * Where each transport leading to another dungeon goes, keyed by transport id. The url resolves the destination
     * again on click, so it is never stale.
     *
     * @return array<int, array{dungeonName: string, url: string}>
     */
    private function getDungeonTransportNavigation(): array
    {
        $gameVersion = $this->navigationGameVersion;
        if ($gameVersion === null) {
            return [];
        }

        return $this->dungeonTransportNavigationService
            ->getNavigationsForMappingVersion($this->mappingVersion, $gameVersion)
            ->map(static fn(DungeonTransportNavigation $navigation, int $dungeonTransportId): array => [
                'dungeonName' => $navigation->dungeon->name,
                'url'         => route('dungeon.explore.gameversion.transport.navigate', [
                    'gameVersion'      => $gameVersion,
                    'dungeonTransport' => $dungeonTransportId,
                ]),
            ])
            ->all();
    }

    /**
     * The week index to keystone leaderboard period mapping the heatmap's week filter translates its selection
     * with. Resolved against the most recent season rather than getActiveSeasonForDungeon(), because that is the season the
     * week dropdown's options are built from - getActiveSeasonForDungeon() prefers an upcoming season, whose weeks are not
     * in the dropdown at all. A continent has no season: its week filter offers the most recent weeks instead.
     *
     * @return array<int, array{week: int, period: int, start: string}>
     */
    private function getSeasonWeeks(): array
    {
        $region = $this->region;

        if ($this->dungeon->isContinent()) {
            $weeks = $this->seasonService->getRecentWeeks($region, config('keystoneguru.heatmap.continent.week_count'));
        } else {
            $season = $this->seasonService->getMostRecentSeasonForDungeon($this->dungeon);

            if ($season === null) {
                return [];
            }

            $weeks = $this->seasonService->getSeasonWeeks($season, $region);
        }

        return $weeks
            ->map(static fn(SeasonWeek $seasonWeek): array => [
                'week'   => $seasonWeek->week,
                'period' => $seasonWeek->period,
                'start'  => $seasonWeek->start->toDateString(),
            ])
            ->values()
            ->all();
    }
}
