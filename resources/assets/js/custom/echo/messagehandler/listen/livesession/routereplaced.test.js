const {signalsOf} = require('../../../../../test/signals');
// The base MessageHandler is stubbed: what is under test is that a viewer of the live session is told to reload once
// an upgrade draft replaced the route the page loaded.

global.MessageHandler = class MessageHandler {
    static SIGNALS = signalsOf('MessageHandler');

    constructor(echo, message) {
        this.echo = echo;
        this.message = message;
    }

    onReceive(e) {
    }
};
global.LiveSessionRouteReplacedMessage = class LiveSessionRouteReplacedMessage {
    static getName() {
        return 'livesession-routereplaced';
    }
};

const {RouteReplacedHandler} = require('./routereplaced.js');

describe('RouteReplacedHandler', () => {
    afterEach(() => {
        delete global.showWarningNotification;
    });

    test('constructor_givenAnEcho_listensForTheRouteReplacedBroadcast', () => {
        // Act
        const handler = new RouteReplacedHandler({});

        // Assert
        expect(handler.message).toBe('livesession-routereplaced');
    });

    test('onReceive_givenARouteReplacedBroadcast_showsAStickyReloadNotice', () => {
        // Arrange
        global.showWarningNotification = vi.fn();
        const handler = new RouteReplacedHandler({});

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
