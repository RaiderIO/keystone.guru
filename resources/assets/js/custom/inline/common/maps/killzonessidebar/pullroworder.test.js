import {getPullIdsToMove, movePullRows, placePullId, sortPullIds} from './pullroworder.ts';

/**
 * @param {number[]} ids
 * @returns {Map<number, HTMLElement>}
 */
function renderRows(ids) {
    document.body.innerHTML = `<div id="rows">${ids.map((id) => `<div data-id="${id}"><button>${id}</button></div>`).join('')}</div>`;

    return new Map([...document.querySelectorAll('#rows > div')].map((row) => [Number(row.dataset.id), row]));
}

/** @returns {number[]} */
function shownIds() {
    return [...document.querySelectorAll('#rows > div')].map((row) => Number(row.dataset.id));
}

describe('sortPullIds', () => {
    test('sortPullIds_givenNewIndexes_returnsIndexOrder', () => {
        // Act
        const result = sortPullIds([10, 11, 12], new Map([[10, 3], [11, 1], [12, 2]]));

        // Assert
        expect(result).toEqual([11, 12, 10]);
    });

    test('sortPullIds_givenSharedIndex_returnsIdOrder', () => {
        // Act
        const result = sortPullIds([12, 10, 11], new Map([[10, 2], [11, 1], [12, 2]]));

        // Assert
        expect(result).toEqual([11, 10, 12]);
    });

    test('sortPullIds_givenRowOfDeletedPull_leavesItOut', () => {
        // Act
        const result = sortPullIds([10, 11, 12], new Map([[10, 1], [12, 2]]));

        // Assert
        expect(result).toEqual([10, 12]);
    });
});

describe('placePullId', () => {
    test.each([
        ['BehindAnotherPull', [14, 10, 11, 12, 13], [11, 12, 10, 13, 14], [14, 11, 12, 10, 13]],
        ['BehindAPullThatIsGone', [10, 11, 13], [11, 12, 10, 13], [11, 10, 13]],
        ['AtTheTop', [11, 12, 10], [10, 11, 12], [10, 11, 12]],
        ['BehindAPullThatWasMovedAway', [13, 11, 12, 14, 10], [11, 12, 13, 10, 14], [13, 11, 12, 10, 14]],
        ['BehindTheFirstPullThatWasMovedAway', [10, 12, 13, 11], [11, 10, 12, 13], [10, 12, 13, 11]],
    ])('placePullId_givenDropped%s_returnsItsPlaceBetweenThePullsThatStayed', (_name, ids, droppedIds, expected) => {
        // Act
        const result = placePullId(ids, 10, droppedIds);

        // Assert
        expect(result).toEqual(expected);
    });
});

describe('getPullIdsToMove', () => {
    test.each([
        ['first to last', [2, 3, 4, 5, 1], [1]],
        ['last to first', [5, 1, 2, 3, 4], [5]],
        ['two pulls', [3, 1, 2, 5, 4], [3, 4]],
        ['nothing', [1, 2, 3, 4, 5], []],
    ])('getPullIdsToMove_givenMoved_%s_returnsOnlyThosePulls', (_name, wantedIds, expected) => {
        // Act
        const result = getPullIdsToMove([1, 2, 3, 4, 5], wantedIds);

        // Assert
        expect([...result].sort()).toEqual(expected);
    });
});

describe('movePullRows', () => {
    test.each([
        ['first to last', [2, 3, 4, 5, 1]],
        ['last to first', [5, 1, 2, 3, 4]],
        ['reversed', [5, 4, 3, 2, 1]],
        ['mixed', [3, 5, 1, 4, 2]],
    ])('movePullRows_given_%s_showsTheSameRowsInThatOrder', (_name, wantedIds) => {
        // Arrange
        const rows = renderRows([1, 2, 3, 4, 5]);

        // Act
        const result = movePullRows(rows, wantedIds);

        // Assert
        expect(result).toBe(true);
        expect(shownIds()).toEqual(wantedIds);
        expect([...document.querySelectorAll('#rows > div')]).toEqual(wantedIds.map((id) => rows.get(id)));
    });

    test('movePullRows_givenSameOrder_touchesNothing', () => {
        // Arrange
        const rows = renderRows([1, 2, 3]);
        const observer = new MutationObserver(() => {});
        observer.observe(document.getElementById('rows'), {childList: true});

        // Act
        const result = movePullRows(rows, [1, 2, 3]);

        // Assert
        expect(result).toBe(false);
        expect(observer.takeRecords()).toEqual([]);
        movePullRows(rows, [2, 1, 3]);
        expect(observer.takeRecords()).not.toEqual([]);
    });

    test('movePullRows_givenFocusInTheMovedRow_keepsFocus', () => {
        // Arrange
        const rows = renderRows([1, 2, 3]);
        const button = rows.get(1).querySelector('button');
        button.focus();

        // Act
        movePullRows(rows, [2, 3, 1]);

        // Assert
        expect(shownIds()).toEqual([2, 3, 1]);
        expect(document.activeElement).toBe(button);
    });
});
