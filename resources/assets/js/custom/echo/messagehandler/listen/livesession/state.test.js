import {LiveSessionStateHandler} from './state.ts';

// What is under test is that the handler hands the broadcast state to the map's LiveSessionStateManager, whoever
// caused the broadcast.

const state = {killed: [5], in_combat: [], obsolete: [], overpulled: [[6, 7]], players: []};

/**
 * @param {Object} map
 * @returns {Object} The EchoHandler surface MessageHandler.onReceive uses.
 */
function makeEcho(map) {
    return {map: map, getUserByPublicKey: () => null};
}

describe('LiveSessionStateHandler', () => {
    let originalGetState;

    beforeEach(() => {
        originalGetState = global.getState;
        global.getState = () => ({
            getUser: () => ({public_key: 'me'}),
            getCurrentFloor: () => ({id: 1}),
        });
    });

    afterEach(() => {
        global.getState = originalGetState;
    });

    test('constructor_givenAnEcho_listensForTheStateBroadcast', () => {
        // Act
        const handler = new LiveSessionStateHandler(makeEcho({}));

        // Assert
        expect(handler.getMessage()).toBe('.livesession-state');
    });

    test('onReceive_givenAStateBroadcast_handsTheStateToTheMap', () => {
        // Arrange
        const setState = vi.fn();
        const handler = new LiveSessionStateHandler(makeEcho({liveSessionStateManager: {setState: setState}}));

        // Act
        handler.onReceive({__name: 'livesession-state', user: {public_key: 'me'}, state: state});

        // Assert
        expect(setState).toHaveBeenCalledTimes(1);
        expect(setState).toHaveBeenCalledWith(state);
    });

    test('onReceive_givenAMapWithoutLiveSession_ignoresTheBroadcast', () => {
        // Arrange
        const handler = new LiveSessionStateHandler(makeEcho({liveSessionStateManager: null}));

        // Act + Assert
        expect(() => handler.onReceive({__name: 'livesession-state', user: {public_key: 'me'}, state: state})).not.toThrow();
    });
});
