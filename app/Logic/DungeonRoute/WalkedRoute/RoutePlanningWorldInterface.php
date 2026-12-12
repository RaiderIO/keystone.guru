<?php

namespace App\Logic\DungeonRoute\WalkedRoute;

/**
 * The dungeon as {@see WalkedRoutePlanner} sees it: where a party starts, what it can pull, what it can walk to past
 * what still stands, and how far it is between two positions. Everything is in ids, in-game yards and plain values.
 */
interface RoutePlanningWorldInterface
{
    /**
     * @return list<RoutePosition> the starts a route of this dungeon can begin at; never empty when there are groups
     */
    public function getDungeonStarts(): array;

    /**
     * @return array<int, PullGroup> group id => group; every pullable enemy is in exactly one group
     */
    public function getGroups(): array;

    /**
     * The groups on the position's floor that can be walked to without walking into the aggro radius of any other
     * standing enemy, and whether the goal position can be reached that way.
     *
     * @param array<int, true> $standingEnemyIds enemy id => true, for every enemy not killed yet
     */
    public function getReachableGroups(RoutePosition $from, array $standingEnemyIds, ?RoutePosition $goal = null): RouteReachability;

    /**
     * The shortest walk from one position to another on any floors, through the floor switches. A floor switch can be
     * one-way, so the walk back may be longer. Within a floor a walk is as long either way, and the planner asks for many
     * walks from or to the same position, so an implementation may compute and keep everything around one position at once.
     */
    public function getWalk(RoutePosition $from, RoutePosition $to): RouteWalk;
}
