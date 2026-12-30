<?php

namespace App\Service\DungeonRoute\RoutePlanning;

use App\Logic\DungeonRoute\WalkedRoute\PullGroup;
use App\Logic\DungeonRoute\WalkedRoute\PullGroupEnemy;
use App\Logic\DungeonRoute\WalkedRoute\ReachableTarget;
use App\Logic\DungeonRoute\WalkedRoute\RouteFloorSwitch;
use App\Logic\DungeonRoute\WalkedRoute\RoutePlanningWorldInterface;
use App\Logic\DungeonRoute\WalkedRoute\RoutePosition;
use App\Logic\DungeonRoute\WalkedRoute\RouteReachability;
use App\Logic\DungeonRoute\WalkedRoute\RouteWalk;
use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Logic\WalkGraph\WalkGridGraph;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonStart;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcType;
use App\Repositories\Interfaces\DungeonFloorSwitchMarkerRepositoryInterface;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use App\Repositories\Interfaces\EnemyPackRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcEnemyForcesRepositoryInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\WalkGraph\PackDistanceServiceInterface;
use App\Service\WalkGraph\PackReachabilityServiceInterface;
use App\Service\WalkGraph\WalkGraphServiceInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;

/**
 * A mapping version's enemies, starts and floor switches as a {@see RoutePlanningWorldInterface}. Packs are groups
 * under their own id; an enemy outside a pack is a group of its own under its negated enemy id, which
 * {@see PackReachabilityServiceInterface} sees as an unsaved pack, so it can be walked to and blocks the way.
 * Walking distances come from the floor's walk graph where it has one, and from straight lines otherwise.
 */
class DatabaseRoutePlanningWorld implements RoutePlanningWorldInterface
{
    /** The planner only compares health between groups, which the key level scales alike. */
    private const int HEALTH_KEY_LEVEL = 2;

    /** How far off the walk graph a pack, start or floor switch is moved onto it, in yards: twice the aggro radius. */
    private const float WALKABLE_POSITION_RADIUS = 40.0;

    /** Keeps the ids of the unsaved packs that stand in for a floor switch clear of the negated enemy ids. */
    private const int FLOOR_SWITCH_PACK_ID_OFFSET = 1_000_000_000;

    /** @var array<int, Floor> */
    private array $floorsById = [];

    /** @var list<RoutePosition> */
    private array $dungeonStarts = [];

    /** @var array<string, int> position key => dungeon start id */
    private array $dungeonStartIdsByKey = [];

    /** @var array<int, PullGroup> */
    private array $groups = [];

    /** @var array<int, EnemyPack> group id => the pack the reachability service walks to, with all of the group's enemies */
    private array $enemyPacksByGroupId = [];

    /** @var array<int, list<Enemy>> group id => the group's enemies that block the way while they stand */
    private array $blockingEnemiesByGroupId = [];

    /** @var array<string, DungeonFloorSwitchMarker> position key => marker */
    private array $markersByKey = [];

    /** @var array<string, RoutePosition> */
    private array $markerPositionsByKey = [];

    /** @var array<string, string> marker key => the key of the marker its floor switch arrives at */
    private array $linkedMarkerKeysByKey = [];

    /** @var array<int, array<string, RoutePosition>> floor id => position key => every position handed out on that floor */
    private array $positionsByFloorId = [];

    /** @var array<int, WalkGridGraph|null> */
    private array $walkGridGraphsByFloorId = [];

    /** @var array<string, array<string, float>> position key => position key => walking distance on their floor */
    private array $distanceRows = [];

    /** @var array<string, array<string, float>>|null marker key => marker key => shortest walk, floor switches included */
    private ?array $markerDistances = null;

    /** @var array<string, array<string, string|null>> marker key => marker key => the next marker on the shortest walk */
    private array $markerNextKeys = [];

    /** @var array<string, RouteWalk> */
    private array $crossFloorWalks = [];

    public function __construct(
        private readonly CoordinatesServiceInterface                 $coordinatesService,
        private readonly PackDistanceServiceInterface                $packDistanceService,
        private readonly PackReachabilityServiceInterface            $packReachabilityService,
        private readonly WalkGraphServiceInterface                   $walkGraphService,
        private readonly EnemyRepositoryInterface                    $enemyRepository,
        private readonly EnemyPackRepositoryInterface                $enemyPackRepository,
        private readonly NpcEnemyForcesRepositoryInterface           $npcEnemyForcesRepository,
        private readonly DungeonStartRepositoryInterface             $dungeonStartRepository,
        private readonly DungeonFloorSwitchMarkerRepositoryInterface $dungeonFloorSwitchMarkerRepository,
        private readonly MappingVersion                              $mappingVersion,
    ) {
        $this->loadGroups();
        $this->loadDungeonStarts();
        $this->loadFloorSwitchMarkers();
    }

    public function getDungeonStarts(): array
    {
        return $this->dungeonStarts;
    }

    public function getGroups(): array
    {
        return $this->groups;
    }

    /**
     * @return int|null the id of the dungeon start the position stands for, if any
     */
    public function findDungeonStartId(RoutePosition $position): ?int
    {
        return $this->dungeonStartIdsByKey[$position->key] ?? null;
    }

    public function getReachableGroups(RoutePosition $from, array $standingEnemyIds, ?RoutePosition $goal = null): RouteReachability
    {
        $floor      = $this->floorsById[$from->floorId];
        $enemyPacks = collect();
        $blockers   = collect();
        foreach ($this->groups as $groupId => $group) {
            if ($group->position->floorId !== $from->floorId || !isset($standingEnemyIds[$group->enemies[0]->id])) {
                continue;
            }

            $enemyPacks->push($this->enemyPacksByGroupId[$groupId]);
            foreach ($this->blockingEnemiesByGroupId[$groupId] as $enemy) {
                $blockers->push($enemy);
            }
        }

        $goalPackId = null;
        if ($goal !== null && $goal->floorId === $from->floorId) {
            $goalPackId = -(self::FLOOR_SWITCH_PACK_ID_OFFSET + crc32($goal->key));
            $enemyPacks->push($this->makeStandInPack($goalPackId, $goal));
        }

        $reachablePacks = $this->packReachabilityService->getReachablePacksFrom(
            new IngameXY($from->x, $from->y, $floor),
            $enemyPacks,
            $blockers,
            PHP_INT_MAX,
        );

        $groups     = [];
        $goalTarget = null;
        foreach ($reachablePacks as $reachablePack) {
            $reachableTarget = new ReachableTarget($reachablePack['distance'], !$reachablePack['unverified']);
            if ($reachablePack['enemy_pack_id'] === $goalPackId) {
                $goalTarget = $reachableTarget;
            } else {
                $groups[$reachablePack['enemy_pack_id']] = $reachableTarget;
            }
        }

        return new RouteReachability($groups, $goalTarget);
    }

    public function getWalk(RoutePosition $from, RoutePosition $to): RouteWalk
    {
        if ($from->floorId === $to->floorId) {
            return new RouteWalk($this->getFloorDistance($from, $to));
        }

        $cacheKey = sprintf('%s|%s', $from->key, $to->key);

        return $this->crossFloorWalks[$cacheKey] ??= $this->calculateCrossFloorWalk($from, $to);
    }

    private function loadGroups(): void
    {
        $gameVersion      = $this->mappingVersion->gameVersion;
        $enemyForcesByKey = self::getEnemyForcesByKey(
            $this->enemyRepository->getByMappingVersion($this->mappingVersion),
            $this->npcEnemyForcesRepository->getEnemyForcesOfMappingVersionByNpcId($this->mappingVersion),
        );

        $enemies = $this->enemyRepository->getForRoutePlanning($this->mappingVersion)
            ->filter(static fn(Enemy $enemy) => $enemy->npc !== null && !$enemy->floor->facade);

        $enemyPacks = $this->enemyPackRepository
            ->getByIdsWithFloor($enemies->pluck('enemy_pack_id')->filter()->unique()->values())
            ->keyBy('id');

        $enemies = $enemies->filter(static function (Enemy $enemy) use ($enemyForcesByKey) {
            $key = self::getEnemyKey($enemy);

            return $enemy->npc?->npc_type_id !== NpcType::CRITTER || ($key !== null && $enemyForcesByKey->get($key, 0) > 0);
        });

        $isPacked               = static fn(Enemy $enemy) => $enemyPacks->get($enemy->enemy_pack_id ?? 0)?->floor_id === $enemy->floor_id;
        $looseGroupIdsByEnemyId = $this->getLooseGroupIds($enemies->reject($isPacked));

        /** @var array<int, list<Enemy>> $enemiesByGroupId */
        $enemiesByGroupId = [];
        /** @var array<int, list<PullGroupEnemy>> $groupEnemiesByGroupId */
        $groupEnemiesByGroupId = [];
        foreach ($enemies as $enemy) {
            $npc = $enemy->npc;
            if ($npc === null) {
                continue;
            }

            $key    = self::getEnemyKey($enemy);
            $forces = $key === null ? 0 : (int)$enemyForcesByKey->get($key, 0);

            $this->floorsById[$enemy->floor_id] = $enemy->floor;

            if ($isPacked($enemy)) {
                $groupId = (int)$enemy->enemy_pack_id;
            } else {
                $groupId = $looseGroupIdsByEnemyId[$enemy->id];
                // Stands in for a pack, so the reachability service can tell this group's aggro radius apart
                $enemy                = clone $enemy;
                $enemy->enemy_pack_id = $groupId;
            }

            $enemiesByGroupId[$groupId][]      = $enemy;
            $groupEnemiesByGroupId[$groupId][] = new PullGroupEnemy(
                $enemy->id,
                $forces > 0 ? $key : null,
                $forces,
                $npc->calculateHealthForKey($gameVersion, self::HEALTH_KEY_LEVEL),
                $npc->isBoss(),
                $npc->isFinalBoss(),
            );
        }

        foreach ($enemiesByGroupId as $groupId => $groupEnemies) {
            $floor     = $groupEnemies[0]->floor;
            $enemyPack = new EnemyPack();
            $enemyPack->forceFill([
                'id'                 => $groupId,
                'mapping_version_id' => $this->mappingVersion->id,
                'floor_id'           => $floor->id,
            ]);
            $enemyPack->setRelation('floor', $floor);
            $enemyPack->setRelation('enemies', new EloquentCollection($groupEnemies));

            $this->enemyPacksByGroupId[$groupId]      = $enemyPack;
            $this->blockingEnemiesByGroupId[$groupId] = array_values(array_filter($groupEnemies, self::blocks(...)));
        }

        $centroids = $this->packDistanceService->getPackCentroids(collect($this->enemyPacksByGroupId));
        foreach ($centroids as $groupId => $centroid) {
            $floorId  = $this->enemyPacksByGroupId[$groupId]->floor_id;
            $position = $this->makeWalkablePosition(sprintf('group:%d', $groupId), $floorId, $centroid->getX(), $centroid->getY());
            if ($position->x !== $centroid->getX() || $position->y !== $centroid->getY()) {
                // The reachability service walks to a pack's centroid, and knows nothing of one off its walk graph
                $this->enemyPacksByGroupId[$groupId] = $this->makeStandInPack($groupId, $position);
            }

            $this->groups[$groupId] = new PullGroup($groupId, $position, $groupEnemiesByGroupId[$groupId]);
        }

        ksort($this->groups);
    }

    /**
     * Enemies outside a pack that stand within each other's aggro radius cannot be walked to one at a time, so they
     * form one group, under the negated id of its lowest enemy id.
     *
     * @param  Collection<int, Enemy> $looseEnemies
     * @return array<int, int>        enemy id => group id
     */
    private function getLooseGroupIds(Collection $looseEnemies): array
    {
        $aggroRadius = (float)config('keystoneguru.walk_graph.aggro.radius');

        /** @var array<int, IngameXY> $positions */
        $positions = [];
        /** @var array<int, int> $rootByEnemyId */
        $rootByEnemyId = [];
        foreach ($looseEnemies->sortBy('id') as $enemy) {
            $positions[$enemy->id]     = $this->coordinatesService->calculateIngameLocationForMapLocation(new LatLng($enemy->lat, $enemy->lng, $enemy->floor));
            $rootByEnemyId[$enemy->id] = $enemy->id;
        }

        $findRoot = static function (int $enemyId) use (&$rootByEnemyId): int {
            while ($rootByEnemyId[$enemyId] !== $enemyId) {
                $enemyId = $rootByEnemyId[$enemyId];
            }

            return $enemyId;
        };

        foreach ($looseEnemies->groupBy('floor_id') as $floorEnemies) {
            $floorEnemies = $floorEnemies->values();
            foreach ($floorEnemies as $index => $enemy) {
                foreach ($floorEnemies->slice($index + 1) as $otherEnemy) {
                    if ($this->coordinatesService->distanceIngameXY($positions[$enemy->id], $positions[$otherEnemy->id]) > $aggroRadius) {
                        continue;
                    }

                    $root                                  = $findRoot($enemy->id);
                    $otherRoot                             = $findRoot($otherEnemy->id);
                    $rootByEnemyId[max($root, $otherRoot)] = min($root, $otherRoot);
                }
            }
        }

        $groupIds = [];
        foreach (array_keys($rootByEnemyId) as $enemyId) {
            $groupIds[$enemyId] = -$findRoot($enemyId);
        }

        return $groupIds;
    }

    private function loadDungeonStarts(): void
    {
        $dungeonStarts = $this->dungeonStartRepository->getByMappingVersionWithFloor($this->mappingVersion)
            ->filter(fn(DungeonStart $dungeonStart) => !$dungeonStart->floor->facade &&
                ($dungeonStart->target_dungeon_id === null || $dungeonStart->target_dungeon_id === $this->mappingVersion->dungeon_id));

        foreach ($dungeonStarts as $dungeonStart) {
            $position = $this->makePosition(sprintf('start:%d', $dungeonStart->id), $dungeonStart->floor, $dungeonStart->lat, $dungeonStart->lng);

            $this->dungeonStarts[]                      = $position;
            $this->dungeonStartIdsByKey[$position->key] = $dungeonStart->id;
        }

        // A mapping without a start begins at its first group rather than nowhere
        if ($this->dungeonStarts === [] && $this->groups !== []) {
            $this->dungeonStarts[] = $this->groups[array_key_first($this->groups)]->position;
        }
    }

    private function loadFloorSwitchMarkers(): void
    {
        $markers = $this->dungeonFloorSwitchMarkerRepository->getByMappingVersionWithFloor($this->mappingVersion)
            ->filter(static fn(DungeonFloorSwitchMarker $marker) => !$marker->floor->facade);

        foreach ($markers as $marker) {
            $position = $this->makePosition(sprintf('marker:%d', $marker->id), $marker->floor, $marker->lat, $marker->lng);

            $this->markersByKey[$position->key]         = $marker;
            $this->markerPositionsByKey[$position->key] = $position;
        }

        // Mappings from before markers were linked leave every link empty, which would otherwise make every switch one-way
        $hasLinks = $markers->contains(static fn(DungeonFloorSwitchMarker $marker) => $marker->linked_dungeon_floor_switch_marker_id !== null);
        foreach ($this->markersByKey as $key => $marker) {
            $linkedKey = $hasLinks ?
                sprintf('marker:%d', $marker->linked_dungeon_floor_switch_marker_id ?? 0) :
                $this->findReturningMarkerKey($key);
            if ($linkedKey !== null && isset($this->markerPositionsByKey[$linkedKey])) {
                $this->linkedMarkerKeysByKey[$key] = $linkedKey;
            }
        }
    }

    /**
     * The nearest marker on the marker's target floor that leads back to the marker's own floor.
     */
    private function findReturningMarkerKey(string $key): ?string
    {
        $marker   = $this->markersByKey[$key];
        $position = $this->markerPositionsByKey[$key];

        $nearestKey      = null;
        $nearestDistance = INF;
        foreach ($this->markersByKey as $otherKey => $otherMarker) {
            if ($otherMarker->floor_id !== $marker->target_floor_id || $otherMarker->target_floor_id !== $marker->floor_id) {
                continue;
            }

            $otherPosition = $this->markerPositionsByKey[$otherKey];
            $distance      = hypot($otherPosition->x - $position->x, $otherPosition->y - $position->y);
            if ($distance < $nearestDistance) {
                $nearestDistance = $distance;
                $nearestKey      = $otherKey;
            }
        }

        return $nearestKey;
    }

    private function makePosition(string $key, Floor $floor, float $lat, float $lng): RoutePosition
    {
        $this->floorsById[$floor->id] = $floor;
        $ingameXY                     = $this->coordinatesService->calculateIngameLocationForMapLocation(new LatLng($lat, $lng, $floor));

        return $this->makeWalkablePosition($key, $floor->id, $ingameXY->getX(), $ingameXY->getY());
    }

    /**
     * The point itself, or the nearest point of the floor's walk graph when the point lies beyond its snap radius but
     * within {@see self::WALKABLE_POSITION_RADIUS}: players walk past many packs at more than the snap radius.
     */
    private function makeWalkablePosition(string $key, int $floorId, float $x, float $y): RoutePosition
    {
        $walkGridGraph = $this->getWalkGridGraph($floorId);
        if ($walkGridGraph !== null && $walkGridGraph->snap($x, $y, (float)config('keystoneguru.walk_graph.snap_radius')) === null) {
            $node = $walkGridGraph->snap($x, $y, self::WALKABLE_POSITION_RADIUS);
            if ($node !== null) {
                [$x, $y] = $walkGridGraph->getNodePosition($node);
            }
        }

        $position = new RoutePosition($key, $floorId, $x, $y);

        $this->positionsByFloorId[$floorId][$key] = $position;

        return $position;
    }

    /**
     * An unsaved pack of one unsaved enemy at the position, which blocks nothing since it is never passed as standing.
     */
    private function makeStandInPack(int $enemyPackId, RoutePosition $position): EnemyPack
    {
        $floor  = $this->floorsById[$position->floorId];
        $latLng = $this->coordinatesService->calculateMapLocationForIngameLocation(new IngameXY($position->x, $position->y, $floor));

        $enemy = new Enemy();
        $enemy->forceFill([
            'id'            => $enemyPackId,
            'floor_id'      => $floor->id,
            'enemy_pack_id' => $enemyPackId,
            'lat'           => $latLng->getLat(),
            'lng'           => $latLng->getLng(),
        ]);

        $enemyPack = new EnemyPack();
        $enemyPack->forceFill(['id' => $enemyPackId, 'mapping_version_id' => $this->mappingVersion->id, 'floor_id' => $floor->id]);
        $enemyPack->setRelation('floor', $floor);
        $enemyPack->setRelation('enemies', new EloquentCollection([$enemy]));

        return $enemyPack;
    }

    private function getFloorDistance(RoutePosition $from, RoutePosition $to): float
    {
        if ($from->key === $to->key) {
            return 0.0;
        }

        if (isset($this->distanceRows[$from->key][$to->key])) {
            return $this->distanceRows[$from->key][$to->key];
        }

        if (!isset($this->distanceRows[$to->key])) {
            $this->distanceRows[$to->key] = $this->calculateDistanceRow($to);
        }

        return $this->distanceRows[$to->key][$from->key] ?? hypot($to->x - $from->x, $to->y - $from->y);
    }

    /**
     * The walk from the position to every other position on its floor, through the walk graph where it has one, however
     * long: a route winds through the whole floor. A walk the graph does not connect is the straight line made longer
     * by a penalty, the way {@see \App\Service\KillZonePath\KillZonePathService} weighs it.
     *
     * @return array<string, float> position key => walking distance
     */
    private function calculateDistanceRow(RoutePosition $from): array
    {
        $straightLinePenalty = (float)config('keystoneguru.walk_graph.straight_line_penalty');
        $snapRadius          = (float)config('keystoneguru.walk_graph.snap_radius');

        $walkGridGraph  = $this->getWalkGridGraph($from->floorId);
        $snappedFrom    = $walkGridGraph?->snapWithDistance($from->x, $from->y, $snapRadius);
        $graphDistances = $snappedFrom === null ? [] :
            $walkGridGraph->getDistancesFrom($snappedFrom['node'], INF);

        $row = [];
        foreach ($this->positionsByFloorId[$from->floorId] ?? [] as $key => $position) {
            $straightDistance = hypot($position->x - $from->x, $position->y - $from->y);
            if ($walkGridGraph === null) {
                $row[$key] = $straightDistance;

                continue;
            }

            $snappedTo = $snappedFrom === null ? null : $walkGridGraph->snapWithDistance($position->x, $position->y, $snapRadius);
            $walk      = $snappedTo === null || !isset($graphDistances[$snappedTo['node']]) ? null : WalkGridGraph::getWalkDistance(
                $straightDistance,
                $snappedFrom['snapDistance'],
                $graphDistances[$snappedTo['node']],
                $snappedTo['snapDistance'],
            );

            $row[$key] = $walk ?? $straightDistance * $straightLinePenalty;
        }

        return $row;
    }

    private function getWalkGridGraph(int $floorId): ?WalkGridGraph
    {
        if (!array_key_exists($floorId, $this->walkGridGraphsByFloorId)) {
            $floor                                   = $this->floorsById[$floorId];
            $this->walkGridGraphsByFloorId[$floorId] = $floor->facade || $floor->ui_map_id === null ? null :
                $this->walkGraphService->getGridGraphForUiMapId($floor->ui_map_id);
        }

        return $this->walkGridGraphsByFloorId[$floorId];
    }

    /**
     * Through the floor switch markers. Floors no marker connects are walked between as if a switch stood at the
     * start of the walk that leads straight to its end.
     */
    private function calculateCrossFloorWalk(RoutePosition $from, RoutePosition $to): RouteWalk
    {
        $markerDistances = $this->getMarkerDistances();

        $best = null;
        foreach ($this->markerPositionsByKey as $departureKey => $departure) {
            if ($departure->floorId !== $from->floorId) {
                continue;
            }

            foreach ($this->markerPositionsByKey as $arrivalKey => $arrival) {
                if ($arrival->floorId !== $to->floorId || !isset($markerDistances[$departureKey][$arrivalKey])) {
                    continue;
                }

                $distance = $this->getFloorDistance($from, $departure) + $markerDistances[$departureKey][$arrivalKey] +
                    $this->getFloorDistance($to, $arrival);
                if ($best === null || $distance < $best[0]) {
                    $best = [$distance, $departureKey, $arrivalKey];
                }
            }
        }

        if ($best === null) {
            return new RouteWalk(hypot($to->x - $from->x, $to->y - $from->y), [new RouteFloorSwitch($from, $to)]);
        }

        [$distance, $markerKey, $arrivalKey] = $best;

        $floorSwitches = [];
        while ($markerKey !== $arrivalKey) {
            $nextKey = $this->markerNextKeys[$markerKey][$arrivalKey];
            if ($nextKey === null) {
                break;
            }

            if ($this->markerPositionsByKey[$markerKey]->floorId !== $this->markerPositionsByKey[$nextKey]->floorId) {
                $floorSwitches[] = new RouteFloorSwitch($this->markerPositionsByKey[$markerKey], $this->markerPositionsByKey[$nextKey]);
            }

            $markerKey = $nextKey;
        }

        return new RouteWalk($distance, $floorSwitches);
    }

    /**
     * Floyd-Warshall over the floor switch markers: walks between the markers of a floor, and one-way switches from a
     * marker to the marker it links to.
     *
     * @return array<string, array<string, float>>
     */
    private function getMarkerDistances(): array
    {
        if ($this->markerDistances !== null) {
            return $this->markerDistances;
        }

        $floorSwitchCost = (float)config('keystoneguru.walk_graph.floor_switch_cost');

        $distances = [];
        $nextKeys  = [];
        foreach ($this->markerPositionsByKey as $key => $position) {
            $distances[$key][$key] = 0.0;
            $nextKeys[$key][$key]  = null;
            foreach ($this->markerPositionsByKey as $otherKey => $otherPosition) {
                if ($otherKey !== $key && $otherPosition->floorId === $position->floorId) {
                    $distances[$key][$otherKey] = $this->getFloorDistance($position, $otherPosition);
                    $nextKeys[$key][$otherKey]  = $otherKey;
                }
            }

            $linkedKey = $this->linkedMarkerKeysByKey[$key] ?? null;
            if ($linkedKey !== null) {
                $distances[$key][$linkedKey] = $floorSwitchCost;
                $nextKeys[$key][$linkedKey]  = $linkedKey;
            }
        }

        foreach (array_keys($this->markerPositionsByKey) as $via) {
            foreach (array_keys($this->markerPositionsByKey) as $from) {
                if (!isset($distances[$from][$via])) {
                    continue;
                }

                foreach (array_keys($this->markerPositionsByKey) as $to) {
                    if (!isset($distances[$via][$to])) {
                        continue;
                    }

                    $distance = $distances[$from][$via] + $distances[$via][$to];
                    if (!isset($distances[$from][$to]) || $distance < $distances[$from][$to]) {
                        $distances[$from][$to] = $distance;
                        $nextKeys[$from][$to]  = $nextKeys[$from][$via];
                    }
                }
            }
        }

        $this->markerNextKeys = $nextKeys;

        return $this->markerDistances = $distances;
    }

    /**
     * The forces each kill zone enemy key adds to a route, computed the way DungeonRoute::getEnemyForces() does
     * for a route without teeming or shrouded: the rounded average forces of the enemies sharing the key.
     *
     * @param  Collection<int, Enemy>  $enemies               the enemies of one mapping version
     * @param  Collection<int, int>    $npcEnemyForcesByNpcId the mapping version's enemy forces, by npc id
     * @return Collection<string, int>
     */
    public static function getEnemyForcesByKey(Collection $enemies, Collection $npcEnemyForcesByNpcId): Collection
    {
        return $enemies
            ->filter(static fn(Enemy $enemy) => self::getEnemyKey($enemy) !== null)
            ->groupBy(static fn(Enemy $enemy) => (string)self::getEnemyKey($enemy))
            ->map(static fn(Collection $sharingKey) => (int)round($sharingKey->avg(
                static fn(Enemy $enemy) => (int)($enemy->enemy_forces_override ?? $npcEnemyForcesByNpcId->get($enemy->mdt_npc_id ?? $enemy->npc_id, 0)),
            ) ?? 0));
    }

    /**
     * The key DungeonRoute::getEnemyForces() groups forces by; a route counts each key once.
     */
    public static function getEnemyKey(Enemy $enemy): ?string
    {
        $npcId = $enemy->mdt_npc_id ?? $enemy->npc_id;

        return $npcId === null || $enemy->mdt_id === null ? null : sprintf('%d-%d', $npcId, $enemy->mdt_id);
    }

    /**
     * Whether a standing enemy keeps a party from walking through its aggro radius. Seasonal, teeming-only,
     * difficulty-only and faction-only enemies are not there on every run, and critters never pull anything.
     */
    private static function blocks(Enemy $enemy): bool
    {
        return $enemy->seasonal_type === null &&
            $enemy->teeming === null &&
            $enemy->dungeon_difficulty === null &&
            $enemy->faction === MapObjectFaction::Any &&
            $enemy->npc?->npc_type_id !== NpcType::CRITTER;
    }
}
