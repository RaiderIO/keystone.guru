export interface KeyLevels {
    min: number;
    max: number;
}

/** A route the team agreed on for the dungeon on screen, as rendered by team/overview/content.blade.php. */
export interface AgreedRoute {
    id: number;
    /** Null for the team's default. */
    lineupId: number | null;
    levels: KeyLevels;
    publicKey: string;
    /** Null while the route is not published. */
    title: string | null;
}

export interface AgreedRouteLineup {
    id: number;
    name: string;
}

export interface AgreedRouteContext {
    /** The chosen lineup, null when the team has none. */
    lineup: AgreedRouteLineup | null;
    /** Whether there is another lineup next to the chosen one. */
    hasLineupChoice: boolean;
    /** Of the chosen lineup and of the whole team. */
    agreedRoutes: AgreedRoute[];
}

/** What a moderator is about to agree on. */
export interface AgreedRouteProposal {
    publicKey: string;
    lineupId: number | null;
    levels: KeyLevels;
    /** The agreed route this one takes the place of, null for a new one. */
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
 * One sentence for each agreed route that changes or gets in the way when the proposal is saved. Follows
 * TeamAgreedRouteService::clearLevels() and getDungeonCoverage().
 */
export function describeAgreedRouteChanges(context: AgreedRouteContext, proposal: AgreedRouteProposal): string[] {
    let others = context.agreedRoutes.filter(agreedRoute =>
        agreedRoute.id !== proposal.replacesId && overlaps(agreedRoute.levels, proposal.levels));

    let changes = others
        .filter(agreedRoute => agreedRoute.lineupId === proposal.lineupId && agreedRoute.publicKey !== proposal.publicKey)
        .map(agreedRoute => {
            let title = agreedRoute.title ?? lang.get('js.team_agree_unpublished_route');
            let remaining = subtractKeyLevels(agreedRoute.levels, proposal.levels);

            return remaining.length === 0 ?
                lang.get('js.team_agree_replaces', {title: title, levels: formatKeyLevels([agreedRoute.levels])}) :
                lang.get('js.team_agree_shortens', {title: title, levels: formatKeyLevels(remaining)});
        });

    let replaced = context.agreedRoutes.find(agreedRoute => agreedRoute.id === proposal.replacesId);
    if (replaced !== undefined && replaced.lineupId === null && proposal.lineupId !== null) {
        changes.unshift(lang.get('js.team_agree_leaves_team', {
            title: replaced.title ?? lang.get('js.team_agree_unpublished_route'),
            levels: formatKeyLevels([replaced.levels]),
        }));
    }

    // An unpublished route of the lineup does not get in the way of the team's
    let lineup = context.lineup;
    let own = others.filter(agreedRoute => agreedRoute.lineupId !== null && agreedRoute.title !== null);
    if (proposal.lineupId === null && lineup !== null && own.length > 0) {
        changes.push(lang.get('js.team_agree_lineup_keeps_own', {
            lineup: lineup.name,
            levels: formatKeyLevels(own.map(agreedRoute => ({
                min: Math.max(agreedRoute.levels.min, proposal.levels.min),
                max: Math.min(agreedRoute.levels.max, proposal.levels.max),
            }))),
        }));
    }

    return changes;
}

function overlaps(range: KeyLevels, other: KeyLevels): boolean {
    return range.min <= other.max && range.max >= other.min;
}
