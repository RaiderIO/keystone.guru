<?php

namespace App\Logic\MapContext;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\Mapping\MapFacadeStyle;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Facades\URL;

/**
 * The part of a map context that describes one dungeon route: its properties, its pulls and everything drawn with it.
 * A route's own map context carries it next to the dungeon's mapping, and the compare map context once per route.
 *
 * @implements Arrayable<string, mixed>
 */
readonly class MapContextDungeonRouteProperties implements Arrayable
{
    public function __construct(
        private CoordinatesServiceInterface  $coordinatesService,
        private KillZonePathServiceInterface $killZonePathService,
        private DungeonRoute                 $dungeonRoute,
        private MapFacadeStyle               $mapFacadeStyle,
        private bool                         $followKillZonePathWalkGraph,
        private bool                         $avoidKillZonePathAggro = false,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $useFacade = $this->mapFacadeStyle === MapFacadeStyle::Facade;

        $upgradeOfDungeonRoute = $this->dungeonRoute->upgradeOfDungeonRoute;
        $url                   = route('dungeonroute.view', [
            'dungeon'      => $this->dungeonRoute->dungeon,
            'dungeonroute' => $this->dungeonRoute,
            'title'        => $this->dungeonRoute->getTitleSlug(),
        ]);

        return [
            'publicKey'               => $this->dungeonRoute->public_key,
            'title'                   => $this->dungeonRoute->title,
            'authorName'              => $this->dungeonRoute->author?->name,
            'url'                     => $url,
            'teamId'                  => $this->dungeonRoute->team_id,
            'description'             => $this->dungeonRoute->getSanitizedDescription(),
            'pullGradient'            => $this->dungeonRoute->pull_gradient,
            'pullGradientApplyAlways' => $this->dungeonRoute->pull_gradient_apply_always,
            'faction'                 => $this->dungeonRoute->faction->key,
            'enemyForces'             => $this->dungeonRoute->enemy_forces,
            'levelMin'                => $this->dungeonRoute->level_min ?? config('keystoneguru.keystone.levels.default_min'),
            'levelMax'                => $this->dungeonRoute->level_max ?? config('keystoneguru.keystone.levels.default_max'),
            'dungeonDifficulty'       => $this->dungeonRoute->dungeon_difficulty,
            'teeming'                 => (bool)$this->dungeonRoute->teeming,
            'seasonalIndex'           => $this->dungeonRoute->seasonal_index,

            'mappingVersionUpgradeUrl' => route('dungeonroute.upgrade', [
                'dungeon'      => $this->dungeonRoute->dungeon,
                'dungeonroute' => $this->dungeonRoute,
                'title'        => $this->dungeonRoute->getTitleSlug(),
            ]),

            // Mapping version upgrade draft state. The apply/discard urls are null unless this route is
            // actually a draft, so the client cannot be coaxed into offering the buttons.
            'isUpgradeDraft'               => $this->dungeonRoute->is_upgrade_draft,
            'hasUpgradeDraft'              => $this->dungeonRoute->has_upgrade_draft,
            'upgradeOfDungeonRouteTitle'   => $upgradeOfDungeonRoute?->title,
            'upgradeOfDungeonRouteEditUrl' => $upgradeOfDungeonRoute === null ? null : route('dungeonroute.edit', [
                'dungeon'      => $upgradeOfDungeonRoute->dungeon,
                'dungeonroute' => $upgradeOfDungeonRoute,
                'title'        => $upgradeOfDungeonRoute->getTitleSlug(),
            ]),
            'mappingVersionUpgradeApplyUrl' => $upgradeOfDungeonRoute === null ? null : route('dungeonroute.upgrade.apply', [
                'dungeon'      => $this->dungeonRoute->dungeon,
                'dungeonroute' => $this->dungeonRoute,
                'title'        => $this->dungeonRoute->getTitleSlug(),
            ]),
            'mappingVersionUpgradeDiscardUrl' => $upgradeOfDungeonRoute === null ? null : route('dungeonroute.upgrade.discard', [
                'dungeon'      => $this->dungeonRoute->dungeon,
                'dungeonroute' => $this->dungeonRoute,
                'title'        => $this->dungeonRoute->getTitleSlug(),
            ]),

            // The mdt export endpoint is gated on a signed url rather than on the session, since embeds
            // are rendered in third party iframes and receive no cookies at all. Minting it
            // here is what stops the endpoint from being walkable straight from a list of public keys.
            // Two urls because useCache is part of the signed query string and this context has no
            // notion of edit vs view mode - map.ts picks the right one from its own edit option.
            'mdtExportUrl'         => $this->createMdtExportUrl(true),
            'mdtExportUrlUncached' => $this->createMdtExportUrl(false),

            // Relations
            'killZonePaths' => $this->killZonePathService->calculateForRoute(
                $this->dungeonRoute,
                $this->dungeonRoute->getMappingVersionOrFail()->facade_enabled && $useFacade,
                $this->followKillZonePathWalkGraph,
                $this->avoidKillZonePathAggro,
            ),
            'killZones'        => $this->dungeonRoute->mapContextKillZones($this->coordinatesService, $useFacade),
            'mapIcons'         => $this->dungeonRoute->mapContextMapIcons($this->coordinatesService, $useFacade),
            'paths'            => $this->dungeonRoute->mapContextPaths($this->coordinatesService, $useFacade),
            'brushlines'       => $this->dungeonRoute->mapContextBrushlines($this->coordinatesService, $useFacade),
            'arrows'           => $this->dungeonRoute->mapContextArrows($this->coordinatesService, $useFacade),
            'polygons'         => $this->dungeonRoute->mapContextPolygons($this->coordinatesService, $useFacade),
            'mapTexts'         => $this->dungeonRoute->mapContextMapTexts($this->coordinatesService, $useFacade),
            'enemyRaidMarkers' => $this->dungeonRoute->enemyRaidMarkers->map(static fn(
                DungeonRouteEnemyRaidMarker $drEnemyRaidMarker,
            ) => [
                'enemy_id'        => $drEnemyRaidMarker->enemy_id,
                'raid_marker_key' => $drEnemyRaidMarker->raidMarker->key,
            ]),
            // A list of affixes that this route has (not to be confused with AffixGroups)
            'uniqueAffixes' => $this->dungeonRoute->affixes
                ->map(static fn(AffixGroup $affixGroup) => $affixGroup->affixes)
                ->collapse()
                ->pluck(['name'])
                ->unique()
                ->values()
                ->map(static fn(string $name) => __($name, [], 'en_US')),
            // Used for showing a modal when the route has been deleted while editing
            'dungeonRouteClass' => DungeonRoute::class,
        ];
    }

    /**
     * Mints a temporary signed url for this route's mdt export endpoint.
     */
    private function createMdtExportUrl(bool $useCache): string
    {
        return URL::temporarySignedRoute(
            'api.dungeonroute.mdtexport',
            now()->addHours(config('keystoneguru.mdt.export_url_expiry_hours')),
            [
                'dungeonRoute' => $this->dungeonRoute,
                'useCache'     => $useCache ? 1 : 0,
            ],
            absolute: false,
        );
    }
}
