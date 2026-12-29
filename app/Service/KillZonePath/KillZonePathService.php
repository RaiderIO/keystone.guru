<?php

namespace App\Service\KillZonePath;

use App\Logic\Structs\IngameXY;
use App\Logic\Structs\LatLng;
use App\Logic\Structs\PathEdge;
use App\Logic\Structs\PathNode;
use App\Logic\Structs\PathStep;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\Faction;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MapObjectFaction;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\PathFinding\PathFindingServiceInterface;
use App\Service\WalkGraph\PackReachabilityServiceInterface;
use App\Service\WalkGraph\WalkGraphServiceInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;

class KillZonePathService implements KillZonePathServiceInterface
{
    public function __construct(
        private readonly CoordinatesServiceInterface      $coordinatesService,
        private readonly PathFindingServiceInterface      $pathFindingService,
        private readonly WalkGraphServiceInterface        $walkGraphService,
        private readonly PackReachabilityServiceInterface $packReachabilityService,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function calculateForRoute(DungeonRoute $dungeonRoute, bool $useFacade, bool $followWalkGraph, bool $avoidAggro = false): array
    {
        [$nodes, $edges, $killZoneNodeIds, $transports] = $this->loadAndBuildGraph($dungeonRoute, $followWalkGraph, $followWalkGraph && $avoidAggro);

        if (empty($killZoneNodeIds)) {
            return [];
        }

        $segments = $this->computePathSegments(
            $nodes,
            $edges,
            $killZoneNodeIds,
            $transports->keyBy('id'),
            $dungeonRoute->dungeon->floors->keyBy('id'),
        );

        return $this->convertSegmentsToOutput($segments, $dungeonRoute, $useFacade);
    }

    /**
     * {@inheritDoc}
     */
    public function findPathsToKillZones(DungeonRoute $dungeonRoute): array
    {
        [$nodes, $edges, $killZoneNodeIds] = $this->loadAndBuildGraph($dungeonRoute, true);

        if (empty($killZoneNodeIds)) {
            return [];
        }

        $killZoneIds = array_keys($killZoneNodeIds);
        $nodeIdList  = array_values($killZoneNodeIds);
        $result      = [];

        // Dungeon start → first kill zone
        $result[$killZoneIds[0]] = isset($nodes['start'])
            ? $this->pathFindingService->findShortestPathSteps($nodes, $edges, 'start', $nodeIdList[0])
            : [];

        // Consecutive kill-zone pairs
        for ($i = 1; $i < count($nodeIdList); $i++) {
            $result[$killZoneIds[$i]] = $this->pathFindingService->findShortestPathSteps(
                $nodes,
                $edges,
                $nodeIdList[$i - 1],
                $nodeIdList[$i],
            );
        }

        return $result;
    }

    /**
     * Loads all required data from the database and constructs the pathfinding graph.
     *
     * @param bool $useWalkGraph Weight same-floor edges by the floor's walk graph where it connects both nodes, and
     *                           route them along the walked path. Otherwise every same-floor edge is a straight line.
     * @param bool $avoidAggro   With $useWalkGraph, walk each same-floor leg of the route around the enemies still
     *                           standing when it is walked, where the walk graph has a way around them.
     *
     * @return array{array<string, PathNode>, PathEdge[], array<int, string>, Collection<int, DungeonTransport>}
     */
    private function loadAndBuildGraph(DungeonRoute $dungeonRoute, bool $useWalkGraph, bool $avoidAggro = false): array
    {
        $dungeonRoute->loadMissing(['dungeon', 'mappingVersion', 'faction']);

        // Every floor below is one of the dungeon's: read them once instead of once per kind of map object
        $floors = $dungeonRoute->dungeon->floors;

        /** @var EloquentCollection<int, DungeonFloorSwitchMarker> $allMarkers */
        $allMarkers = DungeonFloorSwitchMarker::where('mapping_version_id', $dungeonRoute->mapping_version_id)->get();
        Floor::fillRelation($allMarkers, $floors);

        $transports = $this->getTransportsForRoute($dungeonRoute, $floors);

        // Without the npc of every enemy: nothing here reads it
        $killZones = $dungeonRoute->killZones()
            ->with(['enemies' => static fn(BelongsToMany $query) => $query->without('npc')])
            ->get();
        Floor::fillRelation($killZones, $floors);
        Floor::fillRelation(new EloquentCollection($killZones->pluck('enemies')->flatten(1)->all()), $floors);
        $dungeonRoute->setRelation('killZones', $killZones);

        $dungeonStart = $dungeonRoute->getDungeonStart();

        /** @var array<string, PathNode> $nodes */
        $nodes = [];
        /** @var PathEdge[] $edges */
        $edges = [];

        // --- Dungeon start node ---
        if ($dungeonStart !== null) {
            $startLatLng = $dungeonStart->getLatLng();

            // Same facade-floor guard as the kill-zone nodes below (#3917) - a stale
            // dungeon_start_id can point at a start left on an old mapping version's
            // facade floor. A missing start node is already an anticipated state everywhere this is
            // consumed (both findPathsToKillZones() and computePathSegments() check isset()).
            if ($startLatLng->getFloor()?->facade !== true) {
                $nodes['start'] = new PathNode(
                    'start',
                    $startLatLng,
                    $this->coordinatesService->calculateIngameLocationForMapLocation($startLatLng),
                );
            }
        }

        // --- Floor-switch marker nodes ---
        /** @var Collection<int, DungeonFloorSwitchMarker> $markersById */
        $markersById = $allMarkers->keyBy('id');
        foreach ($allMarkers as $marker) {
            if ($marker->floor->facade) {
                continue;
            }

            $id         = sprintf('fsm_%d', $marker->id);
            $latLng     = new LatLng($marker->lat, $marker->lng, $marker->floor);
            $nodes[$id] = new PathNode(
                $id,
                $latLng,
                $this->coordinatesService->calculateIngameLocationForMapLocation($latLng),
            );
        }

        // --- Transport nodes ---
        foreach ($transports as $transport) {
            $id         = sprintf('dt_%d', $transport->id);
            $latLng     = new LatLng($transport->lat, $transport->lng, $transport->floor);
            $nodes[$id] = new PathNode(
                $id,
                $latLng,
                $this->coordinatesService->calculateIngameLocationForMapLocation($latLng),
            );
        }

        // --- Kill-zone nodes ---
        /** @var array<int, string> $killZoneNodeIds Kill-zone ID → node ID, in index order */
        $killZoneNodeIds = [];
        foreach ($killZones as $killZone) {
            $killLocation = $killZone->getKillLocation();
            // A facade floor's coordinates aren't real ingame coordinates, so
            // calculateIngameLocationForMapLocation() below rejects them - mirrors the floor-switch
            // marker skip above (#3917). Excluding the kill zone from the graph entirely (rather than
            // resolving its real floor) matches that same precedent: this is the collaborative-editing
            // combined view, not stored data the path visualization needs to trust.
            if ($killLocation === null || $killLocation->getFloor() === null || $killLocation->getFloor()->facade) {
                continue;
            }

            $id         = sprintf('kz_%d', $killZone->id);
            $nodes[$id] = new PathNode(
                $id,
                $killLocation,
                $this->coordinatesService->calculateIngameLocationForMapLocation($killLocation),
            );
            $killZoneNodeIds[$killZone->id] = $id;
        }

        if (!empty($killZoneNodeIds)) {
            // --- Same-floor edges (bidirectional, weighted by walking distance, else ingame distance) ---
            /** @var array<int, PathNode[]> $nodesByFloor */
            $nodesByFloor = [];
            foreach ($nodes as $node) {
                $floorId = $node->latLng->getFloor()?->id;
                if ($floorId !== null) {
                    $nodesByFloor[$floorId][] = $node;
                }
            }

            $routeNodeIds = array_values($killZoneNodeIds);
            if (isset($nodes['start'])) {
                array_unshift($routeNodeIds, 'start');
            }

            /** @var array<string, array<string, true>> $routeLegs node id => node ids it is a leg with, either way round */
            $routeLegs = [];
            for ($i = 1; $i < count($routeNodeIds); $i++) {
                $routeLegs[$routeNodeIds[$i - 1]][$routeNodeIds[$i]] = true;
                $routeLegs[$routeNodeIds[$i]][$routeNodeIds[$i - 1]] = true;
            }

            $standingEnemiesByKillZoneNodeId = $useWalkGraph && $avoidAggro ?
                $this->getStandingEnemiesByKillZoneNodeId($dungeonRoute, $killZones) :
                [];

            $maxDetourRatio      = (float)config('keystoneguru.walk_graph.max_detour_ratio');
            $straightLinePenalty = (float)config('keystoneguru.walk_graph.straight_line_penalty');
            foreach ($nodesByFloor as $floorNodes) {
                $count = count($floorNodes);
                /** @var list<array{string, string}> $legs */
                $legs = [];
                for ($i = 0; $i < $count; $i++) {
                    for ($j = $i + 1; $j < $count; $j++) {
                        if ($this->isLeg($routeLegs, $floorNodes[$i]->id, $floorNodes[$j]->id)) {
                            $legs[] = [$floorNodes[$i]->id, $floorNodes[$j]->id];
                        }
                    }
                }

                // Searching the walk graph for every pair instead cost ~220 ms on a 78 pull route
                $walkPaths = $useWalkGraph ? $this->getWalkPaths($floorNodes, $legs) : [];
                $detours   = $walkPaths !== [] && $standingEnemiesByKillZoneNodeId !== [] ?
                    $this->getAggroFreeDetours($floorNodes, $routeNodeIds, $standingEnemiesByKillZoneNodeId) :
                    [];

                // A path only takes its own legs: each pull to the next, and to and from floor switches. The straight line
                // to a third pull and on is never shorter, and on a walked floor it would cut through walls
                foreach ($legs as [$aId, $bId]) {
                    $a        = $nodes[$aId];
                    $b        = $nodes[$bId];
                    $walkPath = $walkPaths[$aId][$bId] ?? null;

                    $straightDistance = $this->coordinatesService->distanceIngameXY($a->ingameXY, $b->ingameXY);
                    // A walk far longer than the straight line means the graph misses a way through, not a detour
                    if ($walkPath !== null && $walkPath['distance'] > $straightDistance * $maxDetourRatio) {
                        $walkPath = null;
                    }

                    if ($walkPath !== null) {
                        $walkPath = $detours[$a->id][$b->id] ?? $walkPath;
                    }

                    if ($walkPath === null) {
                        // On a walked floor a straight leg crosses ground the walk graph could not confirm
                        $weight  = $walkPaths === [] ? $straightDistance : $straightDistance * $straightLinePenalty;
                        $edges[] = new PathEdge($a->id, $b->id, $weight);
                        $edges[] = new PathEdge($b->id, $a->id, $weight);
                    } else {
                        $waypoints = $this->convertWalkPathToWaypoints($walkPath['path']);
                        $edges[]   = new PathEdge($a->id, $b->id, $walkPath['distance'], $waypoints);
                        $edges[]   = new PathEdge($b->id, $a->id, $walkPath['distance'], array_reverse($waypoints));
                    }
                }
            }

            // --- Cross-floor edges via linked floor-switch marker pairs ---
            // A null linked_dungeon_floor_switch_marker_id indicates a one-way marker: no cross-floor
            // edge is added, so pathfinding cannot traverse through it in that direction. To make a
            // switch one-way in the admin map, set linked_dungeon_floor_switch_marker_id to null on
            // the marker whose direction of travel should be blocked.
            foreach ($allMarkers as $marker) {
                if ($marker->linked_dungeon_floor_switch_marker_id === null) {
                    continue;
                }

                $linkedMarker = $markersById->get($marker->linked_dungeon_floor_switch_marker_id);
                if ($linkedMarker === null) {
                    continue;
                }

                $fromId  = sprintf('fsm_%d', $marker->id);
                $toId    = sprintf('fsm_%d', $linkedMarker->id);
                $edges[] = new PathEdge($fromId, $toId, (float)config('keystoneguru.walk_graph.floor_switch_cost'));
            }

            // --- Transport edges, one per linked pair direction ---
            // A transport is mounted travel over the distance between its ends, weighed as the yards walked in that time
            $walkedYardsPerMountedYard = (float)config('keystoneguru.character.default_movement_speed_yards_second') /
                (float)config('keystoneguru.character.mounted_movement_speed_yards_second');
            foreach ($transports as $transport) {
                $fromId = sprintf('dt_%d', $transport->id);
                $toId   = sprintf('dt_%d', $transport->linked_dungeon_transport_id);
                if (!isset($nodes[$toId])) {
                    continue;
                }

                $distance = $this->coordinatesService->distanceIngameXY($nodes[$fromId]->ingameXY, $nodes[$toId]->ingameXY);
                $edges[]  = new PathEdge($fromId, $toId, $distance * $walkedYardsPerMountedYard, [], true);
            }
        }

        return [$nodes, $edges, $killZoneNodeIds, $transports];
    }

    /**
     * @param  Collection<int, KillZone>             $killZones the route's kill zones in index order, with their enemies loaded
     * @return array<string, Collection<int, Enemy>> kill-zone node id => the enemies of the route that still stand once that pull is
     *                                               made: on the route's faction, affixes, teeming and difficulty, and not killed in it
     *                                               or an earlier pull
     */
    private function getStandingEnemiesByKillZoneNodeId(DungeonRoute $dungeonRoute, Collection $killZones): array
    {
        $dungeonRoute->loadMissing(['affixes.affixes']);

        $enemies = Enemy::query()
            ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
            ->with('npc')
            ->get();

        /** @var array<int, true> $killedEnemyIds */
        $killedEnemyIds = [];
        foreach ($killZones as $killZone) {
            foreach ($killZone->enemies as $enemy) {
                $killedEnemyIds[$enemy->id] = true;
            }
        }

        /** @var array<int, true> $finalBossPackIds */
        $finalBossPackIds = $enemies
            ->filter(static fn(Enemy $enemy) => $enemy->enemy_pack_id !== null && $enemy->npc?->isFinalBoss())
            ->mapWithKeys(static fn(Enemy $enemy) => [$enemy->enemy_pack_id => true])
            ->all();
        $factions = [null, MapObjectFaction::Any, MapObjectFaction::tryFrom($dungeonRoute->faction->key)];

        $routeEnemies = $enemies->filter(static fn(Enemy $enemy) => in_array($enemy->faction, $factions, true) &&
            $dungeonRoute->isEnemyVisibleForTeeming($enemy) &&
            !$enemy->isIgnoredOnDungeonRoute(
                $dungeonRoute,
                $enemy->enemy_pack_id !== null && isset($finalBossPackIds[$enemy->enemy_pack_id]),
                isset($killedEnemyIds[$enemy->id]),
            ));

        $result              = [];
        $killedSoFarEnemyIds = [];
        foreach ($killZones as $killZone) {
            foreach ($killZone->enemies as $enemy) {
                $killedSoFarEnemyIds[$enemy->id] = true;
            }

            $result[sprintf('kz_%d', $killZone->id)] = $routeEnemies->reject(
                static fn(Enemy $enemy) => isset($killedSoFarEnemyIds[$enemy->id]),
            );
        }

        return $result;
    }

    /**
     * @param  PathNode[]                                                                 $floorNodes                      nodes that are all on the same floor
     * @param  list<string>                                                               $routeNodeIds                    the route's nodes in walking order
     * @param  array<string, Collection<int, Enemy>>                                      $standingEnemiesByKillZoneNodeId
     * @return array<string, array<string, array{distance: float, path: list<IngameXY>}>> node id => node id => the walk around the enemies standing on that leg
     */
    private function getAggroFreeDetours(array $floorNodes, array $routeNodeIds, array $standingEnemiesByKillZoneNodeId): array
    {
        $floor = $floorNodes[0]->latLng->getFloor();
        if ($floor === null) {
            return [];
        }

        $points = [];
        foreach ($floorNodes as $node) {
            $points[$node->id] = $node->ingameXY;
        }

        $legs = [];
        for ($i = 1; $i < count($routeNodeIds); $i++) {
            $fromId = $routeNodeIds[$i - 1];
            $toId   = $routeNodeIds[$i];
            if (isset($points[$fromId], $points[$toId], $standingEnemiesByKillZoneNodeId[$toId])) {
                $legs[] = [$fromId, $toId, $standingEnemiesByKillZoneNodeId[$toId]];
            }
        }

        return $this->packReachabilityService->getAggroFreeDetours($floor, $points, $legs);
    }

    /**
     * @param array<string, array<string, true>> $routeLegs node id => node ids it is a leg of the route with
     */
    private function isLeg(array $routeLegs, string $nodeId, string $otherNodeId): bool
    {
        return isset($routeLegs[$nodeId][$otherNodeId]) ||
            str_starts_with($nodeId, 'fsm_') ||
            str_starts_with($otherNodeId, 'fsm_') ||
            str_starts_with($nodeId, 'dt_') ||
            str_starts_with($otherNodeId, 'dt_');
    }

    /**
     * @param  Collection<int, Floor>            $floors the floors of the route's dungeon
     * @return Collection<int, DungeonTransport> The transports of the route's mapping version that the route's faction
     *                                           can take within the dungeon, off the facade floor.
     */
    private function getTransportsForRoute(DungeonRoute $dungeonRoute, Collection $floors): Collection
    {
        $factionKey = $dungeonRoute->faction->key;

        $transports = DungeonTransport::query()
            ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
            ->whereNull('target_dungeon_id')
            ->when(
                $factionKey !== Faction::FACTION_UNSPECIFIED,
                static fn($query) => $query->whereIn('faction', [MapObjectFaction::Any, $factionKey]),
            )
            ->get();
        Floor::fillRelation($transports, $floors);

        return $transports
            ->reject(static fn(DungeonTransport $transport): bool => $transport->floor->facade)
            ->values();
    }

    /**
     * @param PathNode[]                  $floorNodes nodes that are all on the same floor
     * @param list<array{string, string}> $legs       the pairs of nodes to walk
     *
     * @return array<string, array<string, array{distance: float, path: list<IngameXY>}>> node id => node id => the walk
     */
    private function getWalkPaths(array $floorNodes, array $legs): array
    {
        $floor = $floorNodes[0]->latLng->getFloor();
        if ($floor === null) {
            return [];
        }

        $points = [];
        foreach ($floorNodes as $node) {
            $points[$node->id] = $node->ingameXY;
        }

        return $this->walkGraphService->getWalkPaths($floor, $points, $legs);
    }

    /**
     * @param list<IngameXY> $walkPath the walk from one node to the other, both ends included
     *
     * @return list<LatLng> the points between the two nodes
     */
    private function convertWalkPathToWaypoints(array $walkPath): array
    {
        return array_map(
            fn(IngameXY $ingameXY): LatLng => $this->coordinatesService->calculateMapLocationForIngameLocation($ingameXY),
            array_slice($walkPath, 1, -1),
        );
    }

    /**
     * Computes ordered path segments between consecutive kill zones for frontend rendering.
     * Empty paths are excluded. A path that takes a transport is split at it, with the ride as a segment of its own.
     *
     * @param array<string, PathNode>           $nodes
     * @param PathEdge[]                        $edges
     * @param array<int, string>                $killZoneNodeIds
     * @param Collection<int, DungeonTransport> $transportsById
     * @param Collection<int, Floor>            $floorsById      the floors of the route's dungeon
     *
     * @return list<array{points: list<LatLng>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}>
     */
    private function computePathSegments(
        array      $nodes,
        array      $edges,
        array      $killZoneNodeIds,
        Collection $transportsById,
        Collection $floorsById,
    ): array {
        $segments       = [];
        $fromKillZoneId = null;
        $fromNodeId     = isset($nodes['start']) ? 'start' : null;

        foreach ($killZoneNodeIds as $killZoneId => $nodeId) {
            if ($fromNodeId !== null) {
                $path = $this->pathFindingService->findShortestPathSteps($nodes, $edges, $fromNodeId, $nodeId);
                foreach ($this->splitPathAtTransports($path, $transportsById, $floorsById) as $segment) {
                    $segments[] = [...$segment, 'from_kill_zone_id' => $fromKillZoneId, 'to_kill_zone_id' => $killZoneId];
                }
            }

            $fromKillZoneId = $killZoneId;
            $fromNodeId     = $nodeId;
        }

        return $segments;
    }

    /**
     * @param list<PathStep>                    $path
     * @param Collection<int, DungeonTransport> $transportsById
     * @param Collection<int, Floor>            $floorsById
     *
     * @return list<array{points: list<LatLng>, transport: bool}> The walked runs of the path and the transport rides
     *                                                            between them, in path order.
     */
    private function splitPathAtTransports(array $path, Collection $transportsById, Collection $floorsById): array
    {
        $segments = [];
        $current  = [];
        foreach ($path as $index => $pathStep) {
            if ($pathStep->arrivedByTransport && $index > 0) {
                if (!empty($current)) {
                    $segments[] = ['points' => $current, 'transport' => false];
                }
                $segments[] = [
                    'points'    => $this->getTransportHopPoints($path[$index - 1], $pathStep, $transportsById, $floorsById),
                    'transport' => true,
                ];
                $current = [];
            }
            $current[] = $pathStep->latLng;
        }

        if (!empty($current)) {
            $segments[] = ['points' => $current, 'transport' => false];
        }

        return $segments;
    }

    /**
     * @param Collection<int, DungeonTransport> $transportsById
     * @param Collection<int, Floor>            $floorsById
     *
     * @return list<LatLng> The ride from the departing transport to the arriving one, along the pair's mapped path
     *                      when it has one, else straight.
     */
    private function getTransportHopPoints(
        PathStep   $departure,
        PathStep   $arrival,
        Collection $transportsById,
        Collection $floorsById,
    ): array {
        $points = [$departure->latLng];

        foreach ($this->getTransportPairPathVertices($departure, $arrival, $transportsById) as $pathVertex) {
            /** @var Floor|null $floor */
            $floor = $floorsById->get($pathVertex['floor_id']);
            if ($floor === null || $floor->facade) {
                continue;
            }

            $points[] = new LatLng($pathVertex['lat'], $pathVertex['lng'], $floor);
        }

        $points[] = $arrival->latLng;

        return $points;
    }

    /**
     * Either end of a two-way pair may hold the pair's path, running away from itself.
     *
     * @param Collection<int, DungeonTransport> $transportsById
     *
     * @return array<int, array{lat: float, lng: float, floor_id: int}> The pair's path from the departing transport to
     *                                                                  the arriving one.
     */
    private function getTransportPairPathVertices(PathStep $departure, PathStep $arrival, Collection $transportsById): array
    {
        /** @var DungeonTransport|null $from */
        $from = $transportsById->get($this->getTransportIdOfNode($departure->nodeId));
        /** @var DungeonTransport|null $to */
        $to = $transportsById->get($this->getTransportIdOfNode($arrival->nodeId));
        if ($from === null) {
            return [];
        }

        $pathVertices = $from->getPathVertices();
        if (empty($pathVertices) && $to !== null && $to->linked_dungeon_transport_id === $from->id) {
            $pathVertices = array_reverse($to->getPathVertices());
        }

        return $pathVertices;
    }

    private function getTransportIdOfNode(?string $nodeId): ?int
    {
        if ($nodeId === null || !str_starts_with($nodeId, 'dt_')) {
            return null;
        }

        return (int)substr($nodeId, 3);
    }

    /**
     * @param list<array{points: list<LatLng>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}> $segments
     *
     * @return list<array{points: list<array{lat: float, lng: float, floor_id: int|null}>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}>
     */
    private function convertSegmentsToOutput(array $segments, DungeonRoute $dungeonRoute, bool $useFacade): array
    {
        $result = [];
        /** @var array<int, array{lat: float, lng: float, floor_id: int|null}> $convertedPoints object id => the point */
        $convertedPoints = [];
        foreach ($segments as $segment) {
            $points = [];
            foreach ($segment['points'] as $latLng) {
                // A segment starts at the very point the previous one ended at
                $points[] = $convertedPoints[spl_object_id($latLng)] ??= ($useFacade ?
                    $this->coordinatesService->convertMapLocationToFacadeMapLocation($dungeonRoute->getMappingVersionOrFail(), $latLng) :
                    $latLng)->toArrayWithFloor();
            }
            $result[] = [...$segment, 'points' => $points];
        }

        return $result;
    }
}
