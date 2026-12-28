/**
 * The order of the pulls in a route. Pulls share an index when two users add one at the same moment; the id decides
 * then, and a pull that is not saved yet comes last. KillZone::isBefore() is the same rule for the server.
 */
export function compareKillZoneOrder(a: {id: number, index: number}, b: {id: number, index: number}): number {
    if (a.index !== b.index || (a.id > 0) !== (b.id > 0)) {
        return a.index - b.index || (a.id > 0 ? -1 : 1);
    }

    return a.id > 0 ? a.id - b.id : 0;
}
