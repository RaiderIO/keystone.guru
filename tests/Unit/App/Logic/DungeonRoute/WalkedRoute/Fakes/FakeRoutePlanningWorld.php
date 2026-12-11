<?php

namespace Tests\Unit\App\Logic\DungeonRoute\WalkedRoute\Fakes;

use App\Logic\DungeonRoute\WalkedRoute\PullGroup;
use App\Logic\DungeonRoute\WalkedRoute\PullGroupEnemy;
use App\Logic\DungeonRoute\WalkedRoute\ReachableTarget;
use App\Logic\DungeonRoute\WalkedRoute\RouteFloorSwitch;
use App\Logic\DungeonRoute\WalkedRoute\RoutePlanningWorldInterface;
use App\Logic\DungeonRoute\WalkedRoute\RoutePosition;
use App\Logic\DungeonRoute\WalkedRoute\RouteReachability;
use App\Logic\DungeonRoute\WalkedRoute\RouteWalk;

/**
 * Open ground without walls: every walk is a straight line, and a walk to a group is blocked when it passes within the
 * aggro radius of another standing group before it gets within the aggro radius of the group walked to. Floors connect
 * only through the floor switches added.
 */
class FakeRoutePlanningWorld implements RoutePlanningWorldInterface
{
    public const float AGGRO_RADIUS = 20.0;

    /** @var array<int, PullGroup> */
    private array $groups = [];

    /** @var list<RoutePosition> */
    private array $starts = [];

    /** @var list<RouteFloorSwitch> */
    private array $floorSwitches = [];

    private int $nextGroupId = 1;

    private int $nextEnemyId = 1;

    private int $nextSwitchPositionId = 1;

    /** When set, every reachability question is answered with nothing reachable. */
    public bool $nothingReachable = false;

    /** When set, every floor switch arrives back on the floor it left until this many walks were asked for. */
    public ?int $floorSwitchesBrokenForWalks = null;

    private int $walkCount = 0;

    public function addStart(int $floorId, float $x, float $y): RoutePosition
    {
        $position       = new RoutePosition(sprintf('start:%d', count($this->starts) + 1), $floorId, $x, $y);
        $this->starts[] = $position;

        return $position;
    }

    public function addGroup(
        int   $floorId,
        float $x,
        float $y,
        int   $enemyCount = 3,
        int   $forcesPerEnemy = 1,
        bool  $boss = false,
        bool  $finalBoss = false,
        float $healthPerEnemy = 100.0,
    ): PullGroup {
        $groupId = $this->nextGroupId++;

        $enemies = [];
        for ($i = 0; $i < $enemyCount; $i++) {
            $enemyId   = $this->nextEnemyId++;
            $enemies[] = new PullGroupEnemy(
                $enemyId,
                $forcesPerEnemy > 0 ? sprintf('key-%d', $enemyId) : null,
                $forcesPerEnemy,
                $healthPerEnemy,
                $boss,
                $finalBoss,
            );
        }

        return $this->groups[$groupId] = new PullGroup($groupId, new RoutePosition(sprintf('group:%d', $groupId), $floorId, $x, $y), $enemies);
    }

    /**
     * A switch between the two positions, both ways unless $oneWay.
     */
    public function addFloorSwitch(int $floorId, float $x, float $y, int $otherFloorId, float $otherX, float $otherY, bool $oneWay = false): void
    {
        $departure = new RoutePosition(sprintf('switch:%d', $this->nextSwitchPositionId++), $floorId, $x, $y);
        $arrival   = new RoutePosition(sprintf('switch:%d', $this->nextSwitchPositionId++), $otherFloorId, $otherX, $otherY);

        $this->floorSwitches[] = new RouteFloorSwitch($departure, $arrival);
        if (!$oneWay) {
            $this->floorSwitches[] = new RouteFloorSwitch($arrival, $departure);
        }
    }

    public function getDungeonStarts(): array
    {
        return $this->starts;
    }

    public function getGroups(): array
    {
        return $this->groups;
    }

    public function getReachableGroups(RoutePosition $from, array $standingEnemyIds, ?RoutePosition $goal = null): RouteReachability
    {
        if ($this->nothingReachable) {
            return new RouteReachability([]);
        }

        $standing = array_filter(
            $this->groups,
            static fn(PullGroup $group) => $group->position->floorId === $from->floorId && isset($standingEnemyIds[$group->enemies[0]->id]),
        );

        $groups = [];
        foreach ($standing as $groupId => $group) {
            if (!$this->isBlocked($from, self::getApproach($from, $group->position), $standing, $groupId)) {
                $groups[$groupId] = new ReachableTarget(self::distance($from, $group->position), true);
            }
        }

        $goalTarget = $goal === null || $goal->floorId !== $from->floorId || $this->isBlocked($from, $goal, $standing, null) ?
            null :
            new ReachableTarget(self::distance($from, $goal), true);

        return new RouteReachability($groups, $goalTarget);
    }

    public function getWalk(RoutePosition $from, RoutePosition $to): RouteWalk
    {
        $this->walkCount++;

        if ($from->floorId === $to->floorId) {
            return new RouteWalk(self::distance($from, $to));
        }

        foreach ($this->floorSwitches as $floorSwitch) {
            if ($floorSwitch->departure->floorId !== $from->floorId || $floorSwitch->arrival->floorId !== $to->floorId) {
                continue;
            }

            if ($this->floorSwitchesBrokenForWalks !== null && $this->walkCount < $this->floorSwitchesBrokenForWalks) {
                $floorSwitch = new RouteFloorSwitch($floorSwitch->departure, $floorSwitch->departure);
            }

            return new RouteWalk(
                self::distance($from, $floorSwitch->departure) + self::distance($floorSwitch->arrival, $to),
                [$floorSwitch],
            );
        }

        return new RouteWalk(INF);
    }

    /**
     * @param array<int, PullGroup> $standing
     */
    private function isBlocked(RoutePosition $from, RoutePosition $to, array $standing, ?int $targetGroupId): bool
    {
        foreach ($standing as $groupId => $group) {
            if ($groupId !== $targetGroupId && self::distanceToSegment($group->position, $from, $to) < self::AGGRO_RADIUS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where a walk from $from first gets within the aggro radius of $to.
     */
    private static function getApproach(RoutePosition $from, RoutePosition $to): RoutePosition
    {
        $distance = self::distance($from, $to);
        $share    = $distance <= self::AGGRO_RADIUS ? 0.0 : ($distance - self::AGGRO_RADIUS) / $distance;

        return new RoutePosition($to->key, $to->floorId, $from->x + ($to->x - $from->x) * $share, $from->y + ($to->y - $from->y) * $share);
    }

    private static function distance(RoutePosition $a, RoutePosition $b): float
    {
        return hypot($b->x - $a->x, $b->y - $a->y);
    }

    private static function distanceToSegment(RoutePosition $point, RoutePosition $from, RoutePosition $to): float
    {
        $dx     = $to->x - $from->x;
        $dy     = $to->y - $from->y;
        $length = $dx * $dx + $dy * $dy;
        $t      = $length === 0.0 ? 0.0 : max(0.0, min(1.0, (($point->x - $from->x) * $dx + ($point->y - $from->y) * $dy) / $length));

        return hypot($from->x + $t * $dx - $point->x, $from->y + $t * $dy - $point->y);
    }
}
