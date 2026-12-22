import {LeafletIconUserMousePositionUnknown, UserMousePositionVisual} from '../iconvisuals/usermousepositionvisual.js';
import {UserMousePosition} from './usermouseposition.ts';

// The real Handlebars template is compiled here so the assertions cover the markup as it ships.
const fs = require('fs');
const path = require('path');
const Handlebars = require('handlebars');

// Mirrors the helper registered in bootstrap.ts, limited to the operator the template uses.
Handlebars.registerHelper('ifCond', function (v1, operator, v2, options) {
    return (v1 == v2) === (operator === '==') ? options.fn(this) : options.inverse(this);
});

global.Handlebars = {
    templates: {
        map_user_mouse_position_visual_template: Handlebars.compile(
            fs.readFileSync(
                path.join(__dirname, '../../handlebars/map_user_mouse_position_visual_template.handlebars'),
                'utf8'
            )
        ),
    },
};

let originalGetState;

beforeEach(() => {
    originalGetState = global.getState;
});

afterEach(() => {
    global.getState = originalGetState;
});

/**
 * A user mouse position on a bare prototype (Object.create), so the constructor's signal wiring does not run.
 *
 * @param {Object} options
 * @returns {{userMousePosition: UserMousePosition, mapObjectGroup: Object, layer: Object}}
 */
function buildUserMousePosition({visible = false, layerIcon = null} = {}) {
    const mapObjectGroup = {setMapObjectVisibility: vi.fn()};
    const layer = {getIcon: () => layerIcon, setIcon: vi.fn(), setLatLng: vi.fn()};

    const userMousePosition = Object.assign(Object.create(UserMousePosition.prototype), {
        public_key: 'abcdef',
        initials: 'WW',
        color: '#ff0000',
        avatar_url: null,
        floor_id: 1,
        player: null,
        layer: layer,
        map: {mapObjectGroupManager: {getUserMousePositionMapObjectGroup: () => mapObjectGroup}},
        isVisible: () => visible,
        shouldBeVisible: () => true,
    });
    userMousePosition.visual = new UserMousePositionVisual(null, userMousePosition);

    return {userMousePosition, mapObjectGroup, layer};
}

describe('UserMousePosition.onPositionsReceived', () => {
    let players;

    beforeEach(() => {
        players = [];
        global.UserMousePositionPlayer = class UserMousePositionPlayer {
            constructor(userMousePosition, message, previousPlayer) {
                this.args = [userMousePosition, message, previousPlayer];
                this.start = vi.fn();
                this.stop = vi.fn();
                players.push(this);
            }
        };
        global.getState = () => ({getCurrentFloor: () => ({id: 3})});
    });

    test('onPositionsReceived_givenAMessageForTheCurrentFloor_replacesThePlayerAndStartsIt', () => {
        // Arrange
        const {userMousePosition} = buildUserMousePosition();
        const previousPlayer = {stop: vi.fn()};
        userMousePosition.player = previousPlayer;
        const message = {floor_id: 3, points: []};

        // Act
        userMousePosition.onPositionsReceived(message);

        // Assert
        expect(previousPlayer.stop).toHaveBeenCalledTimes(1);
        expect(players).toHaveLength(1);
        expect(players[0].args).toEqual([userMousePosition, message, previousPlayer]);
        expect(players[0].start).toHaveBeenCalledTimes(1);
        expect(userMousePosition.player).toBe(players[0]);
    });

    test('onPositionsReceived_givenAMessageForAnotherFloor_startsNoPlayerButTracksTheFloor', () => {
        // Arrange
        const {userMousePosition, mapObjectGroup} = buildUserMousePosition();
        userMousePosition.shouldBeVisible = () => false;

        // Act
        userMousePosition.onPositionsReceived({floor_id: 4, points: []});

        // Assert
        expect(players).toHaveLength(0);
        expect(userMousePosition.player).toBeNull();
        expect(userMousePosition.floor_id).toBe(4);
        expect(mapObjectGroup.setMapObjectVisibility).toHaveBeenCalledWith(userMousePosition, false);
    });
});

describe('UserMousePosition._refreshVisual', () => {
    beforeEach(() => {
        global.getState = () => ({getMapZoomLevel: () => 3});
    });

    test('refreshVisual_givenAVisibleMarker_setsTheRenderedIcon', () => {
        // Arrange
        const {userMousePosition, layer} = buildUserMousePosition({visible: true, layerIcon: {}});

        // Act
        userMousePosition._refreshVisual();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledTimes(1);
        expect(layer.setIcon.mock.calls[0][0].options.html).toContain('WW');
    });

    test('refreshVisual_givenAHiddenMarkerStillOnThePlaceholderIcon_setsTheRenderedIcon', () => {
        // Arrange
        const {userMousePosition, layer} = buildUserMousePosition({visible: false, layerIcon: LeafletIconUserMousePositionUnknown});

        // Act
        userMousePosition._refreshVisual();

        // Assert
        expect(layer.setIcon).toHaveBeenCalledTimes(1);
    });

    test('refreshVisual_givenAHiddenMarkerWithARenderedIcon_leavesTheIconAlone', () => {
        // Arrange
        const {userMousePosition, layer} = buildUserMousePosition({visible: false, layerIcon: {}});

        // Act
        userMousePosition._refreshVisual();

        // Assert
        expect(layer.setIcon).not.toHaveBeenCalled();
    });
});

describe('UserMousePosition.setPosition', () => {
    test('setPosition_givenAPosition_storesItAndMovesTheMarker', () => {
        // Arrange
        const {userMousePosition, layer} = buildUserMousePosition();

        // Act
        userMousePosition.setPosition(1.5, -2.5);

        // Assert
        expect(userMousePosition.lat).toBe(1.5);
        expect(userMousePosition.lng).toBe(-2.5);
        expect(layer.setLatLng).toHaveBeenCalledWith({lat: 1.5, lng: -2.5});
    });
});
