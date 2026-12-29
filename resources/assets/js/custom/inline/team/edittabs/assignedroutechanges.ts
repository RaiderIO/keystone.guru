export interface KeyLevels {
    min: number;
    max: number;
}

/** A route the team assigned for the dungeon on screen, as rendered by team/overview/content.blade.php. */
export interface AssignedRoute {
    id: number;
    /** Null for the team's default. */
    lineupId: number | null;
    levels: KeyLevels;
    publicKey: string;
    /** Null while the route is not published. */
    title: string | null;
}

export interface AssignedRouteLineup {
    id: number;
    name: string;
}

export interface AssignedRouteContext {
    /** The chosen lineup, null when the team has none. */
    lineup: AssignedRouteLineup | null;
    /** Whether there is another lineup next to the chosen one. */
    hasLineupChoice: boolean;
    /** Of the chosen lineup and of the whole team. */
    assignedRoutes: AssignedRoute[];
}

/** What a moderator is about to assign. */
export interface AssignedRouteProposal {
    publicKey: string;
    lineupId: number | null;
    levels: KeyLevels;
    /** The assigned route this one takes the place of, null for a new one. */
    replacesId: number | null;
}

export function formatKeyLevels(ranges: KeyLevels[]): string {
    return ranges
        .map(range => range.min === range.max ? `+${range.min}` : `+${range.min} – +${range.max}`)
        .join(', ');
}

/**
 * What is left of a range once another one is taken out of it, lowest levels first.
 */
export function subtractKeyLevels(range: KeyLevels, other: KeyLevels): KeyLevels[] {
    if (!overlaps(range, other)) {
        return [range];
    }

    return [
        {min: range.min, max: other.min - 1},
        {min: other.max + 1, max: range.max},
    ].filter(remaining => remaining.min <= remaining.max);
}

/**
 * One sentence for each assigned route that changes or gets in the way when the proposal is saved. Follows
 * TeamAssignedRouteService::clearLevels() and getDungeonCoverage().
 */
export function describeAssignedRouteChanges(context: AssignedRouteContext, proposal: AssignedRouteProposal): string[] {
    let others = context.assignedRoutes.filter(assignedRoute =>
        assignedRoute.id !== proposal.replacesId && overlaps(assignedRoute.levels, proposal.levels));

    let changes = others
        .filter(assignedRoute => assignedRoute.lineupId === proposal.lineupId && assignedRoute.publicKey !== proposal.publicKey)
        .map(assignedRoute => {
            let title = assignedRoute.title ?? lang.get('js.team_assign_unpublished_route');
            let remaining = subtractKeyLevels(assignedRoute.levels, proposal.levels);

            return remaining.length === 0 ?
                lang.get('js.team_assign_replaces', {title: title, levels: formatKeyLevels([assignedRoute.levels])}) :
                lang.get('js.team_assign_shortens', {title: title, levels: formatKeyLevels(remaining)});
        });

    let replaced = context.assignedRoutes.find(assignedRoute => assignedRoute.id === proposal.replacesId);
    if (replaced !== undefined && replaced.lineupId === null && proposal.lineupId !== null) {
        changes.unshift(lang.get('js.team_assign_leaves_team', {
            title: replaced.title ?? lang.get('js.team_assign_unpublished_route'),
            levels: formatKeyLevels([replaced.levels]),
        }));
    }

    // An unpublished route of the lineup does not get in the way of the team's
    let lineup = context.lineup;
    let own = others.filter(assignedRoute => assignedRoute.lineupId !== null && assignedRoute.title !== null);
    if (proposal.lineupId === null && lineup !== null && own.length > 0) {
        changes.push(lang.get('js.team_assign_lineup_keeps_own', {
            lineup: lineup.name,
            levels: formatKeyLevels(own.map(assignedRoute => ({
                min: Math.max(assignedRoute.levels.min, proposal.levels.min),
                max: Math.min(assignedRoute.levels.max, proposal.levels.max),
            }))),
        }));
    }

    return changes;
}

function overlaps(range: KeyLevels, other: KeyLevels): boolean {
    return range.min <= other.max && range.max >= other.min;
}
