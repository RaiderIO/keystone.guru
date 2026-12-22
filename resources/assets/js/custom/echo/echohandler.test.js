import {EchoHandler} from './echohandler.ts';
import {Message} from './message/message.ts';
import {MessageFactory} from './message/messagefactory.ts';
import {DungeonMap} from '../dungeonmap.js';
import {Signalable} from '../signalable.ts';

// EchoHandler joins the map's presence channel through Laravel Echo. Laravel Echo and the presence channel are
// stubbed; the message handlers are the real ones.

/**
 * @returns {DungeonMap} A DungeonMap that only carries what the message handlers touch on construction.
 */
function makeMap(leafletMap = new L.Evented()) {
    return Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
        options: {edit: false},
        leafletMap: leafletMap,
    });
}

/**
 * A presence channel that remembers the callbacks registered on it, so a test can play Pusher's part.
 */
function makePresenceChannel() {
    const channel = {callbacks: {}, listened: [], whisperListened: []};
    channel.listen = (event) => {
        channel.listened.push(event);
        return channel;
    };
    channel.listenForWhisper = (event) => {
        channel.whisperListened.push(event);
        return channel;
    };
    for (const method of ['here', 'joining', 'leaving', 'error']) {
        channel[method] = (callback) => {
            channel.callbacks[method] = callback;
            return channel;
        };
    }
    return channel;
}

function arrangeEchoHandler() {
    const presenceChannel = makePresenceChannel();
    window.startLaravelEcho = () => {
    };
    window.LaravelEcho = {
        connector: {pusher: {connection: {bind: () => {
        }}}},
        join: () => presenceChannel,
    };
    global.getState = () => ({
        getMapContext: () => ({getEchoChannelName: () => 'route-edit.route'}),
        getUser: () => ({public_key: 'me'}),
        getCurrentFloor: () => ({id: 1}),
    });

    const echoHandler = new EchoHandler(makeMap());
    const subscriptions = [];
    echoHandler.register('presence:subscribed', subscriptions, () => subscriptions.push('subscribed'));

    return {echoHandler, presenceChannel, subscriptions};
}

describe('EchoHandler', () => {
    test('connect_givenThePresenceChannelSubscribed_signalsTheSubscription', () => {
        // Arrange
        const {echoHandler, presenceChannel, subscriptions} = arrangeEchoHandler();

        // Act
        echoHandler.connect();
        presenceChannel.callbacks.here([]);

        // Assert
        expect(subscriptions).toEqual(['subscribed']);
    });

    test('connect_givenThePresenceChannelSubscribedAgainAfterAReconnect_signalsEverySubscription', () => {
        // Arrange
        const {echoHandler, presenceChannel, subscriptions} = arrangeEchoHandler();
        echoHandler.connect();
        presenceChannel.callbacks.here([]);

        // Act
        presenceChannel.callbacks.here([]);

        // Assert
        expect(subscriptions).toEqual(['subscribed', 'subscribed']);
    });

    test('connect_givenNoSubscriptionYet_signalsNothing', () => {
        // Arrange
        const {echoHandler, subscriptions} = arrangeEchoHandler();

        // Act
        echoHandler.connect();

        // Assert
        expect(subscriptions).toEqual([]);
    });

    test('connect_givenThePresenceChannel_listensForEveryMessageTheMessageFactoryBuilds', () => {
        // Arrange
        const {echoHandler, presenceChannel} = arrangeEchoHandler();

        // Act
        echoHandler.connect();

        // Assert
        const events = [...presenceChannel.listened, ...presenceChannel.whisperListened];
        expect(presenceChannel.listened).toHaveLength(17);
        expect(presenceChannel.whisperListened).toEqual(['.mouse-position', '.viewport']);
        const unbuildable = events.filter(event => !(new MessageFactory().create(event.substring(1), {}) instanceof Message));
        expect(unbuildable).toEqual([]);
    });

    test('followUserByPublicKey_givenAMouseDownOnTheMap_unfollowsAndStopsListening', () => {
        // Arrange
        const {echoHandler} = arrangeEchoHandler();
        const leafletMap = echoHandler.map.leafletMap;
        echoHandler.getUserByPublicKey = () => ({
            setFollowing: () => {
            },
            adjustViewportToThisUser: () => {
            },
        });
        echoHandler.followUserByPublicKey('alice');
        const listeningWhileFollowing = leafletMap.listens('mousedown');

        // Act
        leafletMap.fire('mousedown');

        // Assert
        expect(listeningWhileFollowing).toBe(true);
        expect(echoHandler.isFollowingUser()).toBe(false);
        expect(leafletMap.listens('mousedown')).toBe(false);
    });
});
