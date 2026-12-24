import {describeAgreedRouteChanges, formatKeyLevels, subtractKeyLevels} from './agreedroutechanges.ts';

const LINEUP = {id: 7, name: 'Brewmaster'};

/**
 * @param {Object} overrides
 * @returns {Object}
 */
function agreedRoute(overrides = {}) {
    return {id: 1, lineupId: null, levels: {min: 5, max: 10}, publicKey: 'old', title: 'Old', ...overrides};
}

/**
 * @param {Object} overrides
 * @returns {Object}
 */
function proposal(overrides = {}) {
    return {publicKey: 'new', lineupId: null, levels: {min: 5, max: 10}, replacesId: null, ...overrides};
}

describe('formatKeyLevels', () => {
    it.each([
        [[{min: 2, max: 9}], '+2 – +9'],
        [[{min: 7, max: 7}], '+7'],
        [[{min: 2, max: 4}, {min: 9, max: 9}], '+2 – +4, +9'],
    ])('formatKeyLevels_given%j_returns%s', (ranges, expected) => {
        // Act & Assert
        expect(formatKeyLevels(ranges)).toBe(expected);
    });
});

describe('subtractKeyLevels', () => {
    it.each([
        ['exact', 5, 10, []],
        ['around', 4, 11, []],
        ['inside', 7, 8, [[5, 6], [9, 10]]],
        ['left', 2, 5, [[6, 10]]],
        ['right', 10, 15, [[5, 9]]],
        ['below', 2, 4, [[5, 10]]],
        ['above', 11, 15, [[5, 10]]],
    ])('subtractKeyLevels_givenRange%s_returnsWhatIsLeft', (name, min, max, expected) => {
        // Act
        const result = subtractKeyLevels({min: 5, max: 10}, {min, max});

        // Assert
        expect(result.map(range => [range.min, range.max])).toEqual(expected);
    });
});

describe('describeAgreedRouteChanges', () => {
    let previousLang;

    beforeEach(() => {
        previousLang = globalThis.lang;
        globalThis.lang = {get: (key, replacements = {}) => [key, ...Object.values(replacements)].join('|')};
    });

    afterEach(() => {
        globalThis.lang = previousLang;
    });

    it.each([
        ['all of its levels', {min: 2, max: 12}, 'js.team_agree_replaces|Old|+5 – +10'],
        ['some of its levels', {min: 7, max: 8}, 'js.team_agree_shortens|Old|+5 – +6, +9 – +10'],
    ])('describeAgreedRouteChanges_givenAnotherRouteFor%s_saysWhatHappensToIt', (name, levels, expected) => {
        // Act
        const result = describeAgreedRouteChanges({lineup: null, agreedRoutes: [agreedRoute()]}, proposal({levels}));

        // Assert
        expect(result).toEqual([expected]);
    });

    it.each([
        ['other levels', {}, {levels: {min: 11, max: 12}}],
        ['the same route', {publicKey: 'new'}, {}],
        ['the one it replaces', {}, {replacesId: 1}],
        ['the whole team while it is for a lineup', {}, {lineupId: LINEUP.id}],
    ])('describeAgreedRouteChanges_givenAnAgreedRouteFor%s_saysNothing', (name, existing, proposed) => {
        // Act
        const result = describeAgreedRouteChanges({lineup: LINEUP, agreedRoutes: [agreedRoute(existing)]}, proposal(proposed));

        // Assert
        expect(result).toEqual([]);
    });

    it.each([
        ['ALineup', {}, LINEUP.id, ['js.team_agree_leaves_team|Old|+5 – +10']],
        ['TheWholeTeamStill', {}, null, []],
        ['TheWholeTeamInsteadOfALineup', {lineupId: LINEUP.id}, null, []],
    ])('describeAgreedRouteChanges_givenAnExistingAgreementIsChangedTo%s_saysWhatTheRestOfTheTeamLoses', (name, existing, lineupId, expected) => {
        // Act - the levels change too, but the whole agreement is taken away from the others
        const result = describeAgreedRouteChanges(
            {lineup: LINEUP, agreedRoutes: [agreedRoute(existing)]},
            proposal({publicKey: 'old', replacesId: 1, lineupId, levels: {min: 7, max: 12}}),
        );

        // Assert
        expect(result).toEqual(expected);
    });

    it('describeAgreedRouteChanges_givenAnUnpublishedRoute_doesNotNameIt', () => {
        // Act
        const result = describeAgreedRouteChanges({lineup: null, agreedRoutes: [agreedRoute({title: null})]}, proposal());

        // Assert
        expect(result).toEqual(['js.team_agree_replaces|js.team_agree_unpublished_route|+5 – +10']);
    });

    it('describeAgreedRouteChanges_givenTheLineupHasItsOwnRoute_saysItKeepsThatForTheSharedLevels', () => {
        // Arrange
        const agreedRoutes = [
            agreedRoute({lineupId: LINEUP.id, levels: {min: 8, max: 14}}),
            agreedRoute({id: 2, lineupId: LINEUP.id, levels: {min: 7, max: 7}, title: null}),
            agreedRoute({id: 3, lineupId: LINEUP.id, levels: {min: 2, max: 6}}),
        ];

        // Act
        const result = describeAgreedRouteChanges({lineup: LINEUP, agreedRoutes}, proposal());

        // Assert
        expect(result).toEqual(['js.team_agree_lineup_keeps_own|Brewmaster|+8 – +10, +5 – +6']);
    });
});
