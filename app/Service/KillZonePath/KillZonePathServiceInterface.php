<?php

namespace App\Service\KillZonePath;

use App\Features\WalkGraphKillZonePaths;
use App\Logic\Structs\PathStep;
use App\Models\DungeonRoute\DungeonRoute;
use App\Service\View\RequestViewContextInterface;

interface KillZonePathServiceInterface
{
    /**
     * Calculate the full kill-zone path for a route.
     *
     * Returns one segment per consecutive kill-zone pair (plus an optional
     * dungeon-start-to-first-pull segment). Each segment is an ordered array
     * of lat/lng/floor_id objects representing the shortest path between those
     * two kill-zones, passing through floor-switch markers and transports as needed; a segment is split where it
     * takes a transport, and the ride itself is a segment of its own (transport: true), running along the transport
     * pair's mapped path when it has one. Every segment names the two kill zones it lies between; from_kill_zone_id is
     * null for the way from the dungeon start. With $followWalkGraph a segment follows the walk graph like
     * {@see self::findPathsToKillZones()} does; otherwise every same-floor leg is a straight line.
     *
     * @param bool $followWalkGraph whether {@see WalkGraphKillZonePaths} is active for the viewer and they want the
     *                              walked line ({@see RequestViewContextInterface::shouldFollowKillZonePathWalkGraph()})
     * @param bool $avoidAggro      with $followWalkGraph: a same-floor segment then walks around the enemies still
     *                              standing when it is walked, where the walk graph has a way around them; otherwise it
     *                              keeps the walked line.
     *
     * @return list<array{points: list<array{lat: float, lng: float, floor_id: int|null}>, transport: bool, from_kill_zone_id: int|null, to_kill_zone_id: int}>
     */
    public function calculateForRoute(DungeonRoute $dungeonRoute, bool $useFacade, bool $followWalkGraph, bool $avoidAggro = false): array;

    /**
     * Returns the shortest path to each kill zone, keyed by kill zone ID.
     * The first entry is the path from the dungeon start to the first kill zone.
     * Subsequent entries are paths between consecutive kill zones.
     * Cross-floor transitions are represented as adjacent waypoints on different floors, a transport as a step that
     * arrived by transport.
     * Where a floor's walk graph connects two points on it, the path follows the walked route between them, with a
     * waypoint at each turn; elsewhere it runs straight.
     *
     * @return array<int, list<PathStep>>
     */
    public function findPathsToKillZones(DungeonRoute $dungeonRoute): array;
}
