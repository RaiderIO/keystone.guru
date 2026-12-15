import {Icon} from './icon.ts';
import {MapIcon} from './mapicon.ts';

let originalGetState;
let originalLang;

beforeEach(() => {
    originalGetState = global.getState;
    originalLang = global.lang;
    global.getState = () => ({getMapContext: () => ({getTeamId: () => 12})});
    global.lang = {get: vi.fn((key) => key)};
    // The inherited attributes need a full map context; these tests cover MapIcon's own show_across_team attribute
    vi.spyOn(Icon.prototype, '_getAttributes').mockReturnValue([]);
});

afterEach(() => {
    global.getState = originalGetState;
    global.lang = originalLang;
    vi.restoreAllMocks();
});

/**
 * @param {Number|null} teamId
 * @returns {{mapIcon: MapIcon, attribute: Attribute}}
 */
function buildMapIconWithShowAcrossTeam(teamId) {
    const mapIcon = Object.create(MapIcon.prototype);
    mapIcon._cachedAttributes = null;
    mapIcon.team_id = teamId;
    mapIcon.show_across_team = null;

    const attribute = mapIcon._getAttributes().find((candidate) => candidate.name === 'show_across_team');

    return {mapIcon: mapIcon, attribute: attribute};
}

describe('MapIcon show_across_team attribute', () => {
    it('setter_givenTrue_assignsTheRouteTeam', () => {
        // Arrange
        const {mapIcon, attribute} = buildMapIconWithShowAcrossTeam(null);

        // Act
        attribute.setter(true);

        // Assert
        expect(mapIcon.show_across_team).toBe(true);
        expect(mapIcon.team_id).toBe(12);
    });

    it('setter_givenFalse_clearsTheTeam', () => {
        // Arrange
        const {mapIcon, attribute} = buildMapIconWithShowAcrossTeam(12);

        // Act
        attribute.setter(false);

        // Assert
        expect(mapIcon.show_across_team).toBe(false);
        expect(mapIcon.team_id).toBeNull();
    });

    test.each([
        ['ATeam_returnsTrue', 12, true],
        ['NoTeam_returnsFalse', null, false],
    ])('getter_givenNoStoredValueAnd%s', (label, teamId, expected) => {
        // Arrange
        const {attribute} = buildMapIconWithShowAcrossTeam(teamId);

        // Act
        const value = attribute.getter();

        // Assert
        expect(value).toBe(expected);
    });
});
