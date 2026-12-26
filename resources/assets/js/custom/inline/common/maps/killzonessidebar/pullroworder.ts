import {compareKillZoneOrder} from '../../../../models/killzoneorder.ts';

/**
 * The order the rows should be in.
 * @param shownIds The pulls in the order of their rows. Those without an index are gone, and are left out.
 */
export function sortPullIds(shownIds: number[], indexes: Map<number, number>): number[] {
    return shownIds
        .filter((id) => indexes.has(id))
        .sort((a, b) => compareKillZoneOrder({id: a, index: indexes.get(a)!}, {id: b, index: indexes.get(b)!}));
}

/**
 * Puts a pull in its dropped place in the given order: behind the closest pull above it that was not moved, or first
 * when there is none. A pull that somebody else moved during the drag is not where the user dropped this one.
 * @param ids The order to place the pull in
 * @param droppedIds The order of the rows after the drop, which includes the pull
 */
export function placePullId(ids: number[], pullId: number, droppedIds: number[]): number[] {
    let result = ids.filter((id) => id !== pullId);
    let movedIds = getPullIdsToMove(droppedIds.filter((id) => result.includes(id)), result);
    let previousId = droppedIds
        .slice(0, droppedIds.indexOf(pullId))
        .filter((id) => result.includes(id) && !movedIds.has(id))
        .pop();

    result.splice(previousId === undefined ? 0 : result.indexOf(previousId) + 1, 0, pullId);

    return result;
}

/**
 * The smallest set of pulls to move to get from one order to the other: all but the longest run that is in order already.
 * @param shownIds Must hold the same pulls as wantedIds
 */
export function getPullIdsToMove(shownIds: number[], wantedIds: number[]): Set<number> {
    let shownPositions = new Map(shownIds.map((id, position) => [id, position]));
    let positions = wantedIds.map((id) => shownPositions.get(id)!);

    // Per pull, the length of the longest run that ends with it and the pull before it in that run
    let lengths: number[] = [];
    let previous: number[] = [];
    let last = -1;
    for (let i = 0; i < positions.length; i++) {
        lengths[i] = 1;
        previous[i] = -1;
        for (let j = 0; j < i; j++) {
            if (positions[j] < positions[i] && lengths[j] + 1 > lengths[i]) {
                lengths[i] = lengths[j] + 1;
                previous[i] = j;
            }
        }
        if (last === -1 || lengths[i] > lengths[last]) {
            last = i;
        }
    }

    let result = new Set(wantedIds);
    for (let i = last; i !== -1; i = previous[i]) {
        result.delete(wantedIds[i]);
    }

    return result;
}

/**
 * Moves the existing rows into the given order, keeping keyboard focus where it is.
 * @param rows The row of each pull, in the order they are shown in
 * @returns Whether any row had to move
 */
export function movePullRows(rows: Map<number, HTMLElement>, wantedIds: number[]): boolean {
    let shownIds = [...rows.keys()].filter((id) => wantedIds.includes(id));
    let idsToMove = getPullIdsToMove(shownIds, wantedIds);
    if (idsToMove.size === 0) {
        return false;
    }

    let focusedElement = document.activeElement;
    let firstRow = rows.get(shownIds[0])!;

    wantedIds.forEach((id, position) => {
        if (!idsToMove.has(id)) {
            return;
        }

        let row = rows.get(id)!;
        if (position === 0) {
            firstRow.before(row);
        } else {
            rows.get(wantedIds[position - 1])!.after(row);
        }
    });

    // An element that is moved in the document loses focus
    if (focusedElement instanceof HTMLElement && focusedElement !== document.activeElement) {
        focusedElement.focus({preventScroll: true});
    }

    return true;
}
