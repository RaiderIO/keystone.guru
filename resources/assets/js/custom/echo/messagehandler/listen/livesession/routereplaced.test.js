import {RouteReplacedHandler} from './routereplaced.ts';

// What is under test is that a viewer of the live session is told to reload once an upgrade draft replaced the route
// the page loaded.

/**
 * @returns {Object} The EchoHandler surface MessageHandler.onReceive uses.
 */
function makeEcho() {
    return {map: {}, getUserByPublicKey: () => null};
}

describe('RouteReplacedHandler', () => {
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
        delete global.showWarningNotification;
    });

    test('constructor_givenAnEcho_listensForTheRouteReplacedBroadcast', () => {
        // Act
        const handler = new RouteReplacedHandler(makeEcho());

        // Assert
        expect(handler.getMessage()).toBe('.livesession-routereplaced');
    });

    test('onReceive_givenARouteReplacedBroadcast_showsAStickyReloadNotice', () => {
        // Arrange
        global.showWarningNotification = vi.fn();
        const handler = new RouteReplacedHandler(makeEcho());

        // Act
        handler.onReceive({__name: 'livesession-routereplaced', user: {public_key: 'someone'}});

        // Assert
        expect(global.showWarningNotification).toHaveBeenCalledTimes(1);
        expect(global.showWarningNotification).toHaveBeenCalledWith(
            'js.mapping_version_upgrade_route_replaced_label',
            {timeout: false},
        );
    });
});
