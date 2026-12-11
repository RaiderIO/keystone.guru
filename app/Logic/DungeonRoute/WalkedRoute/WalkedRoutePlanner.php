<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

use Random\Randomizer;

/**
 * Plans a route the way a party walks it. It spawns at a dungeon start and walks from boss to boss, nearest first and
 * the final boss last. On the way it only pulls what it can walk to without walking into anything else that still
 * stands; when what it wants is out of reach, it pulls whatever is in the way. Each leg towards a boss collects its
 * share of the enemy forces, from the packs that lie along it, and a pull grows with nearby packs up to a size that
 * shrinks as the key level rises. Every random choice comes from the options' randomizer.
 */
class WalkedRoutePlanner
{
    /** Key level => how many packs of average health one pull may hold; linear in between, flat beyond either end. */
    private const array PULL_CAP_BY_KEY_LEVEL = [
        2  => 4.0,
        5  => 3.5,
        10 => 3.0,
        15 => 2.25,
        20 => 1.75,
    ];

    /** Each pull's cap varies by up to this share either way. */
    private const float PULL_CAP_JITTER = 0.15;

    /** Each leg's share of the enemy forces varies by up to this share either way. */
    private const float LEG_SHARE_JITTER = 0.15;

    /** Forces beyond the target cut the chance of picking a pack by a factor e per this share of the target. */
    private const float OVERSHOOT_SCALE = 0.02;

    /** How close to the target forces the walk starts counting the packs in the way of the final boss towards it. */
    private const float LOOKAHEAD_SHARE = 0.35;

    private const int LOOKAHEAD_MAX_PULLS = 10;

    /** A boss at most this much further away than the nearest one may be visited first instead. */
    private const float BOSS_ORDER_TIE_RATIO = 1.15;

    /** What a floor switch adds to the way to a boss when ordering the bosses, so the bosses of one floor are done together. */
    private const float BOSS_ORDER_FLOOR_SWITCH_YARDS = 150.0;

    /** Detours this many yards apart count as equally small. */
    private const float DETOUR_TIE_YARDS = 5.0;

    private const int MAX_STEPS_PER_GROUP = 4;

    private const int MIN_MAX_STEPS = 50;

    private Randomizer $randomizer;

    /** @var array<int, PullGroup> */
    private array $groups = [];

    /** @var array<int, true> */
    private array $standingGroupIds = [];

    /** @var array<int, true> */
    private array $standingEnemyIds = [];

    /** @var array<string, true> */
    private array $killedForcesKeys = [];

    private int $forces = 0;

    private float $averagePackHealth = 1.0;

    /** @var list<list<int>> */
    private array $pulls = [];

    /** @var list<RoutePosition> where the party stands after each pull */
    private array $pullPositions = [];

    /** @var list<RoutePosition> where the party can walk on from after the last pull, other than where it stands: the last pull's other groups, and where it came from */
    private array $untriedPositions = [];

    private int $aggroViolations = 0;

    public function __construct(
        private readonly RoutePlanningWorldInterface $world,
    ) {
    }

    /**
     * @throws WalkedRoutePlannerException when the dungeon has nowhere to start, or the walk does not end
     */
    public function plan(WalkedRoutePlanOptions $options): WalkedRoutePlan
    {
        $this->reset($options);

        $starts = $this->world->getDungeonStarts();
        if ($starts === []) {
            throw new WalkedRoutePlannerException('The dungeon has no start to walk a route from');
        }

        $start     = $starts[$this->randomizer->getInt(0, count($starts) - 1)];
        $style     = $options->style ?? WalkedRouteStyle::cases()[$this->randomizer->getInt(0, count(WalkedRouteStyle::cases()) - 1)];
        $bossOrder = $this->getBossOrder($start);
        $legShares = $this->getLegShares($start, $bossOrder);

        $this->walk($start, $bossOrder, $legShares, $options, $style);

        return new WalkedRoutePlan(
            $start,
            $style,
            $this->pulls,
            $this->forces,
            $this->getStatistics($start, $bossOrder),
        );
    }

    private function reset(WalkedRoutePlanOptions $options): void
    {
        $this->randomizer       = $options->randomizer;
        $this->groups           = array_filter($this->world->getGroups(), static fn(PullGroup $group) => $group->enemies !== []);
        $this->standingGroupIds = [];
        $this->standingEnemyIds = [];
        $this->killedForcesKeys = [];
        $this->forces           = 0;
        $this->pulls            = [];
        $this->pullPositions    = [];
        $this->untriedPositions = [];
        $this->aggroViolations  = 0;

        ksort($this->groups);
        foreach ($this->groups as $groupId => $group) {
            $this->standingGroupIds[$groupId] = true;
            foreach ($group->enemies as $enemy) {
                $this->standingEnemyIds[$enemy->id] = true;
            }
        }

        $this->averagePackHealth = $this->getAveragePackHealth();
    }

    /**
     * Nearest boss first, from wherever the previous one stood, each floor switch on the way counting as a walk of
     * {@see self::BOSS_ORDER_FLOOR_SWITCH_YARDS}; final bosses last.
     *
     * @return list<int> boss group ids in route order
     */
    private function getBossOrder(RoutePosition $start): array
    {
        $bosses      = array_filter($this->groups, static fn(PullGroup $group) => $group->isBoss() && !$group->isFinalBoss());
        $finalBosses = array_filter($this->groups, static fn(PullGroup $group) => $group->isFinalBoss());

        $order    = [];
        $position = $start;
        foreach ([$bosses, $finalBosses] as $unvisited) {
            while ($unvisited !== []) {
                $distances = [];
                foreach ($unvisited as $groupId => $group) {
                    $walk                = $this->world->getWalk($group->position, $position);
                    $distances[$groupId] = $walk->distance + count($walk->floorSwitches) * self::BOSS_ORDER_FLOOR_SWITCH_YARDS;
                }

                $nearest    = min($distances);
                $candidates = array_keys(array_filter(
                    $distances,
                    static fn(float $distance) => $distance <= $nearest * self::BOSS_ORDER_TIE_RATIO,
                ));
                $groupId = $candidates[$this->randomizer->getInt(0, count($candidates) - 1)];

                $order[]  = $groupId;
                $position = $unvisited[$groupId]->position;
                unset($unvisited[$groupId]);
            }
        }

        return $order;
    }

    /**
     * How much of the target each leg (the walk to one boss) collects: in proportion to the forces of the packs that
     * detour least from that leg rather than another, split by the floor the packs stand on.
     *
     * @param  list<int>               $bossOrder
     * @return list<array<int, float>> leg index => floor id => share of the target forces; all shares add up to 1
     */
    private function getLegShares(RoutePosition $start, array $bossOrder): array
    {
        if ($bossOrder === []) {
            return [];
        }

        $legEnds = [];
        $from    = $start;
        foreach ($bossOrder as $bossGroupId) {
            $to        = $this->groups[$bossGroupId]->position;
            $legEnds[] = [$from, $to, $this->world->getWalk($from, $to)->distance];
            $from      = $to;
        }

        $weights = array_fill(0, count($bossOrder), []);
        foreach ($this->groups as $group) {
            $forces = $this->getNewForces([$group]);
            if ($group->isBoss() || $forces === 0) {
                continue;
            }

            $bestLeg    = 0;
            $bestDetour = INF;
            foreach ($legEnds as $leg => [$legFrom, $legTo, $legDistance]) {
                $detour = $this->world->getWalk($group->position, $legFrom)->distance +
                    $this->world->getWalk($group->position, $legTo)->distance - $legDistance;
                if ($detour < $bestDetour) {
                    $bestDetour = $detour;
                    $bestLeg    = $leg;
                }
            }

            $weights[$bestLeg][$group->position->floorId] = ($weights[$bestLeg][$group->position->floorId] ?? 0.0) + $forces;
        }

        $total = 0.0;
        foreach ($weights as $leg => $floorWeights) {
            $jitter = 1 + $this->randomizer->getFloat(-self::LEG_SHARE_JITTER, self::LEG_SHARE_JITTER);
            foreach ($floorWeights as $floorId => $weight) {
                $weights[$leg][$floorId] = $weight * $jitter;
                $total += $weight * $jitter;
            }
        }

        if ($total <= 0) {
            return array_fill(0, count($bossOrder), [$start->floorId => 1 / count($bossOrder)]);
        }

        return array_map(
            static fn(array $floorWeights) => array_map(static fn(float $weight) => $weight / $total, $floorWeights),
            $weights,
        );
    }

    /**
     * @param list<int>               $bossOrder
     * @param list<array<int, float>> $legShares
     *
     * @throws WalkedRoutePlannerException
     */
    private function walk(
        RoutePosition          $start,
        array                  $bossOrder,
        array                  $legShares,
        WalkedRoutePlanOptions $options,
        WalkedRouteStyle       $style,
    ): void {
        $targetForces = $options->targetForces;
        $legCount     = count($bossOrder);
        $maxSteps     = max(self::MIN_MAX_STEPS, count($this->groups) * self::MAX_STEPS_PER_GROUP);

        $position      = $start;
        $leg           = 0;
        $legStartShare = 0.0;
        $legFloorIds   = [$start->floorId => true];
        $detourGoalId  = null;
        /** @var list<RouteFloorSwitch> $floorSwitches */
        $floorSwitches       = [];
        $floorSwitchesGoalId = null;

        for ($step = 0; ; $step++) {
            if ($step >= $maxSteps) {
                throw new WalkedRoutePlannerException(sprintf(
                    'The route walk did not reach the final boss within %d steps (%d pulls, %d forces)',
                    $maxSteps,
                    count($this->pulls),
                    $this->forces,
                ));
            }

            while ($leg < $legCount && !isset($this->standingGroupIds[$bossOrder[$leg]])) {
                $legStartShare += array_sum($legShares[$leg]);
                $leg++;
                $legFloorIds = [$position->floorId => true];
            }

            if ($legCount > 0 ? $leg >= $legCount : $this->forces >= $targetForces) {
                break;
            }

            if ($detourGoalId !== null && !isset($this->standingGroupIds[$detourGoalId])) {
                $detourGoalId = null;
            }

            $bossGroup  = $legCount > 0 ? $this->groups[$bossOrder[$leg]] : null;
            $goalGroup  = $detourGoalId !== null ? $this->groups[$detourGoalId] : $bossGroup;
            $isFinalLeg = $leg === $legCount - 1;

            // The floor switches towards the goal are planned once, so pulls on the way cannot turn the party around
            if ($goalGroup?->id !== $floorSwitchesGoalId) {
                $floorSwitchesGoalId = $goalGroup?->id;
                $floorSwitches       = [];
            }

            $floorSwitch = null;
            if ($goalGroup !== null && $goalGroup->position->floorId !== $position->floorId) {
                $floorSwitch = $this->findFloorSwitchFrom($floorSwitches, $position->floorId);
                if ($floorSwitch === null) {
                    $floorSwitches = $this->world->getWalk($position, $goalGroup->position)->floorSwitches;
                    $floorSwitch   = $this->findFloorSwitchFrom($floorSwitches, $position->floorId);
                }
            }

            $goalPosition = $floorSwitch->departure ?? $goalGroup?->position;
            $reachability = $this->world->getReachableGroups($position, $this->standingEnemyIds, $floorSwitch?->departure);

            $reachable = [];
            foreach ($reachability->groups as $groupId => $reachableTarget) {
                if (isset($this->standingGroupIds[$groupId])) {
                    $reachable[$groupId] = $reachableTarget;
                }
            }

            $goalTarget = $floorSwitch !== null ? $reachability->goal : ($goalGroup === null ? null : ($reachable[$goalGroup->id] ?? null));
            if ($goalGroup !== null) {
                unset($reachable[$goalGroup->id]);
            }

            // The final boss only falls on its own leg
            $reachable = array_filter(
                $reachable,
                fn(int $groupId) => !$this->groups[$groupId]->isFinalBoss(),
                ARRAY_FILTER_USE_KEY,
            );

            // Where the walk graph vouches for some walks, the ones it knows nothing about are not taken on faith
            $hasVerified = $goalTarget?->verified === true;
            foreach ($reachable as $reachableTarget) {
                $hasVerified = $hasVerified || $reachableTarget->verified;
            }

            if ($hasVerified) {
                $reachable = array_filter($reachable, static fn(ReachableTarget $reachableTarget) => $reachableTarget->verified);
                if ($goalTarget?->verified === false) {
                    $goalTarget = null;
                }
            }

            if ($floorSwitch !== null) {
                $requiredForces = $detourGoalId !== null || $bossGroup === null ? $targetForces : $targetForces * ($legStartShare + array_sum(
                    array_intersect_key($legShares[$leg], $legFloorIds),
                ));

                // Whatever the floors ahead cannot make up has to come from this one: the final boss does not wait
                if ($isFinalLeg && $detourGoalId === null) {
                    $requiredForces = max($requiredForces, $targetForces - $this->getForcesOnFloors($floorSwitches, $position->floorId));
                }
            } elseif ($detourGoalId !== null || $bossGroup === null || $isFinalLeg) {
                $requiredForces = $targetForces;
            } else {
                $requiredForces = $targetForces * ($legStartShare + array_sum($legShares[$leg]));
            }

            // Close to the target, the packs between the party and the final boss already make up some of what is missing
            if ($isFinalLeg && $detourGoalId === null && $floorSwitch === null && $goalTarget === null && $bossGroup !== null &&
                $targetForces - $this->forces <= $targetForces * self::LOOKAHEAD_SHARE) {
                $requiredForces -= $this->getForcesInTheWay($position, $bossGroup);
            }

            $forcesCandidates = array_filter(
                $reachable,
                fn(ReachableTarget $reachableTarget, int $groupId) => !$this->groups[$groupId]->isBoss() &&
                    $this->getNewForces([$this->groups[$groupId]]) > 0,
                ARRAY_FILTER_USE_BOTH,
            );

            // Short of the target with nothing worth forces in reach: go and get it before the final boss
            $mustCollectElsewhere = $this->forces < $targetForces && $forcesCandidates === [] && $detourGoalId === null &&
                ($bossGroup === null || ($isFinalLeg && $floorSwitch === null && $goalTarget !== null));
            if ($mustCollectElsewhere) {
                $detourGoalId = $this->findNearestGroupId($position, true);
                if ($detourGoalId !== null) {
                    continue;
                }

                if ($bossGroup === null) {
                    break;
                }
            }

            if ($goalTarget !== null && ($this->forces >= $requiredForces || $forcesCandidates === [])) {
                if ($floorSwitch !== null) {
                    array_shift($floorSwitches);
                    $position                        = $floorSwitch->arrival;
                    $legFloorIds[$position->floorId] = true;

                    continue;
                }

                /** @var PullGroup $goalGroup a goal target is only set for a goal group */
                $position = $this->pull($this->getPullGroups($goalGroup, $options, $style), $position, $goalPosition);

                continue;
            }

            if ($this->forces < $requiredForces && $forcesCandidates !== []) {
                $opener = $this->pickByDetour($forcesCandidates, $position, $goalPosition, $style, $targetForces);
            } elseif ($reachable !== []) {
                $opener = $this->pickSmallestDetour($reachable, $position, $goalPosition);
            } else {
                // The spot the last pull ended at can stand in other packs' aggro radius, where the way it came did not
                $alternativePosition = $this->findPositionWithReachableGroups($floorSwitch?->departure);
                if ($alternativePosition !== null) {
                    $position = $alternativePosition;

                    continue;
                }

                $opener = $this->findNearestGroupId($position, false, $goalGroup?->id);
                if ($opener === null) {
                    break;
                }

                $this->aggroViolations++;
            }

            $position = $this->pull($this->getPullGroups($this->groups[$opener], $options, $style), $position, $goalPosition);
        }
    }

    /**
     * The forces still standing on the floors the planned floor switches lead to, other than the floor left behind.
     *
     * @param list<RouteFloorSwitch> $floorSwitches
     */
    private function getForcesOnFloors(array $floorSwitches, int $leftFloorId): int
    {
        $floorIds = [];
        foreach ($floorSwitches as $floorSwitch) {
            $floorIds[$floorSwitch->arrival->floorId] = true;
        }

        unset($floorIds[$leftFloorId]);

        $groups = [];
        foreach ($this->standingGroupIds as $groupId => $true) {
            if (isset($floorIds[$this->groups[$groupId]->position->floorId]) && !$this->groups[$groupId]->isBoss()) {
                $groups[] = $this->groups[$groupId];
            }
        }

        return $this->getNewForces($groups);
    }

    /**
     * Drops the planned floor switches before the first one that leaves the floor, and returns that one.
     *
     * @param list<RouteFloorSwitch> $floorSwitches
     */
    private function findFloorSwitchFrom(array &$floorSwitches, int $floorId): ?RouteFloorSwitch
    {
        foreach ($floorSwitches as $index => $floorSwitch) {
            if ($floorSwitch->departure->floorId === $floorId) {
                $floorSwitches = array_slice($floorSwitches, $index);

                return $floorSwitch;
            }
        }

        return null;
    }

    /**
     * The opener, plus the packs the pull can walk on to - past whatever still stands once the pull's packs are dead -
     * within the style's chain distance, as long as the pull stays within its cap. A boss is pulled alone, and nothing
     * is added once the pull reaches the target forces.
     *
     * @return list<PullGroup>
     */
    private function getPullGroups(PullGroup $opener, WalkedRoutePlanOptions $options, WalkedRouteStyle $style): array
    {
        $pull = [$opener];
        if ($opener->isBoss()) {
            return $pull;
        }

        $cap = self::getPullCap($options->keyLevel) * $style->getPullCapFactor() *
            (1 + $this->randomizer->getFloat(-self::PULL_CAP_JITTER, self::PULL_CAP_JITTER));
        $size = $this->getPackCount($opener);

        $standingEnemyIds = $this->standingEnemyIds;
        $pulledGroupIds   = [];
        while (true) {
            $lastGroup                      = $pull[count($pull) - 1];
            $pulledGroupIds[$lastGroup->id] = true;
            foreach ($lastGroup->getEnemyIds() as $enemyId) {
                unset($standingEnemyIds[$enemyId]);
            }

            $pullForces = $this->getNewForces($pull);
            if ($this->forces + $pullForces >= $options->targetForces) {
                break;
            }

            $reachable = $this->world->getReachableGroups($lastGroup->position, $standingEnemyIds)->groups;
            $reachable = array_filter(
                $reachable,
                fn(ReachableTarget $reachableTarget, int $groupId) => isset($this->standingGroupIds[$groupId]) && !isset($pulledGroupIds[$groupId]),
                ARRAY_FILTER_USE_BOTH,
            );
            $reachable = $this->preferVerified($reachable);

            $nextGroup = null;
            $nextWalk  = INF;
            foreach ($reachable as $groupId => $reachableTarget) {
                $group = $this->groups[$groupId];
                if ($group->isBoss() || $reachableTarget->distance > $style->getChainDistance() || $reachableTarget->distance >= $nextWalk ||
                    $size + $this->getPackCount($group) > $cap || $this->getNewForces([...$pull, $group]) <= $pullForces) {
                    continue;
                }

                $nextWalk  = $reachableTarget->distance;
                $nextGroup = $group;
            }

            if ($nextGroup === null) {
                break;
            }

            $pull[] = $nextGroup;
            $size += $this->getPackCount($nextGroup);
        }

        return $pull;
    }

    /**
     * The forces of the packs the party has to pull, nearest to its way first, before it can walk to the goal group.
     */
    private function getForcesInTheWay(RoutePosition $position, PullGroup $goalGroup): int
    {
        $standingEnemyIds = $this->standingEnemyIds;
        $killedForcesKeys = $this->killedForcesKeys;
        $forces           = 0;
        for ($i = 0; $i < self::LOOKAHEAD_MAX_PULLS; $i++) {
            $reachable = array_filter(
                $this->world->getReachableGroups($position, $standingEnemyIds)->groups,
                fn(ReachableTarget $reachableTarget, int $groupId) => isset($standingEnemyIds[$this->groups[$groupId]->enemies[0]->id]) &&
                    (!$this->groups[$groupId]->isFinalBoss() || $groupId === $goalGroup->id),
                ARRAY_FILTER_USE_BOTH,
            );
            $reachable = $this->preferVerified($reachable);
            if (isset($reachable[$goalGroup->id])) {
                break;
            }

            $nearestGroupId = null;
            $nearestDetour  = INF;
            foreach ($reachable as $groupId => $reachableTarget) {
                $detour = $this->getDetour($groupId, $reachableTarget, $position, $goalGroup->position);
                if ($detour < $nearestDetour) {
                    $nearestDetour  = $detour;
                    $nearestGroupId = $groupId;
                }
            }

            if ($nearestGroupId === null) {
                break;
            }

            foreach ($this->groups[$nearestGroupId]->enemies as $enemy) {
                unset($standingEnemyIds[$enemy->id]);
                if ($enemy->forcesKey !== null && !isset($killedForcesKeys[$enemy->forcesKey])) {
                    $killedForcesKeys[$enemy->forcesKey] = true;
                    $forces += $enemy->forces;
                }
            }

            $position = $this->groups[$nearestGroupId]->position;
        }

        return $forces;
    }

    /**
     * Where the walk graph vouches for some walks, the ones it knows nothing about are not taken on faith.
     *
     * @param  array<int, ReachableTarget> $reachable
     * @return array<int, ReachableTarget>
     */
    private function preferVerified(array $reachable): array
    {
        $verified = array_filter($reachable, static fn(ReachableTarget $reachableTarget) => $reachableTarget->verified);

        return $verified === [] ? $reachable : $verified;
    }

    /**
     * @param  list<PullGroup> $pull
     * @param  RoutePosition   $from where the party stood before the pull
     * @return RoutePosition   where the party stands once the pull is dead: at the pulled group nearest to the goal
     */
    private function pull(array $pull, RoutePosition $from, ?RoutePosition $goalPosition): RoutePosition
    {
        $enemyIds = [];
        foreach ($pull as $group) {
            unset($this->standingGroupIds[$group->id]);
            foreach ($group->enemies as $enemy) {
                $enemyIds[] = $enemy->id;
                unset($this->standingEnemyIds[$enemy->id]);
            }
        }

        $this->forces += $this->getNewForces($pull);
        foreach ($pull as $group) {
            foreach ($group->enemies as $enemy) {
                if ($enemy->forcesKey !== null) {
                    $this->killedForcesKeys[$enemy->forcesKey] = true;
                }
            }
        }

        $position = $pull[count($pull) - 1]->position;
        if ($goalPosition !== null) {
            $nearest = INF;
            foreach ($pull as $group) {
                $distance = $this->world->getWalk($group->position, $goalPosition)->distance;
                if ($distance < $nearest) {
                    $nearest  = $distance;
                    $position = $group->position;
                }
            }
        }

        $this->untriedPositions = [];
        foreach ([...array_map(static fn(PullGroup $group) => $group->position, $pull), $from] as $untriedPosition) {
            if ($untriedPosition->key !== $position->key) {
                $this->untriedPositions[] = $untriedPosition;
            }
        }

        $this->pulls[]         = $enemyIds;
        $this->pullPositions[] = $position;

        return $position;
    }

    /**
     * A position to walk on from after the last pull from which something can be walked to; each is only tried once.
     */
    private function findPositionWithReachableGroups(?RoutePosition $goalPosition): ?RoutePosition
    {
        while ($this->untriedPositions !== []) {
            $position     = array_shift($this->untriedPositions);
            $reachability = $this->world->getReachableGroups($position, $this->standingEnemyIds, $goalPosition);
            if ($reachability->goal !== null || array_intersect_key($reachability->groups, $this->standingGroupIds) !== []) {
                return $position;
            }
        }

        return null;
    }

    /**
     * Samples a group: the less it detours from the way to the goal, and the more of the missing forces it adds, the
     * likelier. Forces beyond the target count against it.
     *
     * @param array<int, ReachableTarget> $candidates not empty
     */
    private function pickByDetour(
        array            $candidates,
        RoutePosition    $position,
        ?RoutePosition   $goalPosition,
        WalkedRouteStyle $style,
        int              $targetForces,
    ): int {
        $missingForces  = max(1, $targetForces - $this->forces);
        $overshootScale = max(1.0, $targetForces * self::OVERSHOOT_SCALE);

        $weights = [];
        foreach ($candidates as $groupId => $reachableTarget) {
            $detour            = $this->getDetour($groupId, $reachableTarget, $position, $goalPosition);
            $forces            = $this->getNewForces([$this->groups[$groupId]]);
            $weights[$groupId] = min($forces, $missingForces) *
                exp(-$detour / $style->getDetourTemperature()) *
                exp(-max(0, $forces - $missingForces) / $overshootScale);
        }

        $total = array_sum($weights);
        if ($total <= 0) {
            return $this->pickSmallestDetour($candidates, $position, $goalPosition);
        }

        $roll = $this->randomizer->getFloat(0, $total);
        foreach ($weights as $groupId => $weight) {
            $roll -= $weight;
            if ($roll <= 0) {
                return $groupId;
            }
        }

        return (int)array_key_last($weights);
    }

    /**
     * @param array<int, ReachableTarget> $candidates not empty
     */
    private function pickSmallestDetour(array $candidates, RoutePosition $position, ?RoutePosition $goalPosition): int
    {
        /** @var non-empty-array<int, float> $detours */
        $detours = [];
        foreach ($candidates as $groupId => $reachableTarget) {
            $detours[$groupId] = $this->getDetour($groupId, $reachableTarget, $position, $goalPosition);
        }

        $smallest = min($detours);
        $tied     = array_keys(array_filter($detours, static fn(float $detour) => $detour <= $smallest + self::DETOUR_TIE_YARDS));

        return $tied[$this->randomizer->getInt(0, count($tied) - 1)];
    }

    /**
     * How much further the walk to the goal gets by going through the group first; without a goal, the walk to it.
     */
    private function getDetour(int $groupId, ReachableTarget $reachableTarget, RoutePosition $position, ?RoutePosition $goalPosition): float
    {
        if ($goalPosition === null) {
            return $reachableTarget->distance;
        }

        return max(0.0, $reachableTarget->distance +
            $this->world->getWalk($this->groups[$groupId]->position, $goalPosition)->distance -
            $this->world->getWalk($position, $goalPosition)->distance);
    }

    /**
     * The standing group nearest to the position by walking distance, whatever stands in the way.
     *
     * @param bool     $withForcesOnly          only non-boss groups that add forces
     * @param int|null $allowedFinalBossGroupId the one final boss group that may be returned
     */
    private function findNearestGroupId(RoutePosition $position, bool $withForcesOnly, ?int $allowedFinalBossGroupId = null): ?int
    {
        $nearestGroupId  = null;
        $nearestDistance = INF;
        foreach ($this->standingGroupIds as $groupId => $true) {
            $group = $this->groups[$groupId];
            if ($withForcesOnly && ($group->isBoss() || $this->getNewForces([$group]) === 0)) {
                continue;
            }

            if ($group->isFinalBoss() && $groupId !== $allowedFinalBossGroupId) {
                continue;
            }

            $distance = $this->world->getWalk($group->position, $position)->distance;
            if ($distance < $nearestDistance) {
                $nearestDistance = $distance;
                $nearestGroupId  = $groupId;
            }
        }

        return $nearestGroupId ?? ($withForcesOnly ? null : $allowedFinalBossGroupId);
    }

    /**
     * @param list<PullGroup> $groups
     */
    private function getNewForces(array $groups): int
    {
        $keys   = [];
        $forces = 0;
        foreach ($groups as $group) {
            foreach ($group->enemies as $enemy) {
                if ($enemy->forcesKey === null || isset($this->killedForcesKeys[$enemy->forcesKey]) || isset($keys[$enemy->forcesKey])) {
                    continue;
                }

                $keys[$enemy->forcesKey] = true;
                $forces += $enemy->forces;
            }
        }

        return $forces;
    }

    private function getPackCount(PullGroup $group): float
    {
        return $group->getHealth() / $this->averagePackHealth;
    }

    /**
     * Health of the median pack that is not a boss; enemies standing alone only count when there are no packs. The
     * median, since a few mappings carry trash with a hundred times the health of the rest.
     */
    private function getAveragePackHealth(): float
    {
        $trash = array_filter($this->groups, static fn(PullGroup $group) => !$group->isBoss() && $group->getHealth() > 0);
        $packs = array_filter($trash, static fn(PullGroup $group) => count($group->enemies) > 1);
        $packs = $packs === [] ? $trash : $packs;
        if ($packs === []) {
            return 1.0;
        }

        $healths = array_values(array_map(static fn(PullGroup $group) => $group->getHealth(), $packs));
        sort($healths);
        $middle = intdiv(count($healths), 2);

        return count($healths) % 2 === 1 ? $healths[$middle] : ($healths[$middle - 1] + $healths[$middle]) / 2;
    }

    /**
     * @param list<int> $bossOrder
     */
    private function getStatistics(RoutePosition $start, array $bossOrder): WalkedRouteStatistics
    {
        $walkedDistance = 0.0;
        $floorSwitches  = 0;
        $from           = $start;
        foreach ($this->pullPositions as $pullPosition) {
            $walk = $this->world->getWalk($from, $pullPosition);
            $walkedDistance += $walk->distance;
            $floorSwitches += count($walk->floorSwitches);
            $from = $pullPosition;
        }

        $backboneDistance = 0.0;
        $from             = $start;
        foreach ($bossOrder as $bossGroupId) {
            $backboneDistance += $this->world->getWalk($from, $this->groups[$bossGroupId]->position)->distance;
            $from = $this->groups[$bossGroupId]->position;
        }

        return new WalkedRouteStatistics($walkedDistance, $backboneDistance, $this->aggroViolations, $floorSwitches);
    }

    /**
     * How many packs of average health one pull may hold at the key level, before the style and per-pull variation.
     */
    public static function getPullCap(int $keyLevel): float
    {
        $levels = array_keys(self::PULL_CAP_BY_KEY_LEVEL);
        if ($keyLevel <= $levels[0]) {
            return self::PULL_CAP_BY_KEY_LEVEL[$levels[0]];
        }

        for ($i = 1; $i < count($levels); $i++) {
            if ($keyLevel <= $levels[$i]) {
                $fromCap  = self::PULL_CAP_BY_KEY_LEVEL[$levels[$i - 1]];
                $toCap    = self::PULL_CAP_BY_KEY_LEVEL[$levels[$i]];
                $progress = ($keyLevel - $levels[$i - 1]) / max(1, $levels[$i] - $levels[$i - 1]);

                return $fromCap + ($toCap - $fromCap) * $progress;
            }
        }

        return self::PULL_CAP_BY_KEY_LEVEL[$levels[count($levels) - 1]];
    }
}
