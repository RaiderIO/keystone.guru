import {EchoHandler} from './echohandler.ts';
import {ArrowChangedHandler} from './messagehandler/listen/models/arrow/changed.ts';
import {ArrowDeletedHandler} from './messagehandler/listen/models/arrow/deleted.ts';
import {BrushlineChangedHandler} from './messagehandler/listen/models/brushline/changed.ts';
import {BrushlineDeletedHandler} from './messagehandler/listen/models/brushline/deleted.ts';
import {PathChangedHandler} from './messagehandler/listen/models/path/changed.ts';
import {PathDeletedHandler} from './messagehandler/listen/models/path/deleted.ts';
import {PolygonChangedHandler} from './messagehandler/listen/models/polygon/changed.ts';
import {PolygonDeletedHandler} from './messagehandler/listen/models/polygon/deleted.ts';
import {Message} from './message/message.ts';
import {MessageFactory} from './message/messagefactory.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {Signalable} from '../signalable.ts';

// EchoHandler joins the map's presence channel through Laravel Echo. Laravel Echo and the presence channel are
// stubbed; the message handlers are the real ones.

/**
 * @returns {DungeonMap} A DungeonMap that only carries what the message handlers touch on construction.
 */
function makeMap() {
    return Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {
        options: {edit: false},
        leafletMap: makeLeafletMap(),
        mapObjectGroupManager: {
            getUserMousePositionMapObjectGroup: () => ({
                createNewUserMousePosition: () => ({localDelete: vi.fn(), cleanup: vi.fn()}),
            }),
        },
    });
}

/**
 * Like Leaflet, only removes a listener when given the function that was added.
 */
function makeLeafletMap() {
    const listeners = [];
    return {
        listeners: listeners,
        on: (event, fn) => listeners.push({event, fn}),
        off: (event, fn) => {
            const index = listeners.findIndex(listener => listener.event === event && listener.fn === fn);
            if (index !== -1) {
                listeners.splice(index, 1);
            }
        },
    };
}

/**
 * Emits what pusher-js' ConnectionManager emits on a state change: state_change, then the new state's own name.
 */
function makeConnection() {
    const bound = [];
    return {
        state: 'initialized',
        bind: (event, callback) => bound.push({event, callback}),
        setState(state) {
            const states = {previous: this.state, current: state};
            this.state = state;
            bound.filter(({event}) => event === 'state_change').forEach(({callback}) => callback(states));
            bound.filter(({event}) => event === state).forEach(({callback}) => callback());
        },
    };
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
    const connection = makeConnection();
    window.startLaravelEcho = () => {
    };
    window.LaravelEcho = {
        connector: {pusher: {connection: connection}},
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

    return {echoHandler, presenceChannel, connection, subscriptions};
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
        expect(presenceChannel.listened).toHaveLength(18);
        expect(presenceChannel.whisperListened).toEqual(['.mouse-position', '.viewport']);
        const unbuildable = events.filter(event => !(new MessageFactory().create(event.substring(1), {}) instanceof Message));
        expect(unbuildable).toEqual([]);
    });

    test.each([
        ['Arrow', ArrowChangedHandler, ArrowDeletedHandler],
        ['Brushline', BrushlineChangedHandler, BrushlineDeletedHandler],
        ['Path', PathChangedHandler, PathDeletedHandler],
        ['Polygon', PolygonChangedHandler, PolygonDeletedHandler],
    ])('constructor_givenThe%sHandlers_letsADeleteReachTheListeningChangedHandler', (name, ChangedHandler, DeletedHandler) => {
        // Arrange, Act
        const {echoHandler} = arrangeEchoHandler();

        // Assert
        const changedHandler = echoHandler._handlers.find(handler => handler instanceof ChangedHandler);
        const deletedHandler = echoHandler._handlers.find(handler => handler instanceof DeletedHandler);
        expect(changedHandler).toBeInstanceOf(ChangedHandler);
        expect(deletedHandler._changedHandler).toBe(changedHandler);
    });

    test('connect_givenTheConnectionDrops_removesEveryUser', () => {
        // Arrange
        const {echoHandler, presenceChannel, connection} = arrangeEchoHandler();
        echoHandler.connect();
        connection.setState('connected');
        presenceChannel.callbacks.here([{public_key: 'me', name: 'Me'}, {public_key: 'alice', name: 'Alice'}]);
        const users = echoHandler.getUsers();
        const removed = [];
        echoHandler.register('user:remove', removed, (event) => removed.push(event.data.user.getPublicKey()));

        // Act
        connection.setState('connecting');

        // Assert
        expect(echoHandler.getUsers()).toEqual([]);
        expect(removed).toEqual(['me', 'alice']);
        expect(users.map(user => user.mapobject.localDelete.mock.calls.length)).toEqual([1, 1]);
    });

    test('connect_givenTheFollowedUserIsBackAfterAReconnect_followsTheNewUser', () => {
        // Arrange
        const {echoHandler, presenceChannel, connection} = arrangeEchoHandler();
        const alice = {public_key: 'alice', name: 'Alice'};
        echoHandler.connect();
        connection.setState('connected');
        presenceChannel.callbacks.here([alice]);
        echoHandler.followUserByPublicKey('alice');
        const followedBefore = echoHandler.getFollowingUser();

        // Act
        connection.setState('connecting');
        connection.setState('connected');
        presenceChannel.callbacks.here([alice]);

        // Assert
        expect(echoHandler.getFollowingUser()).not.toBe(followedBefore);
        expect(echoHandler.getFollowingUser()).toBe(echoHandler.getUsers()[0]);
        expect(echoHandler.getFollowingUser().getFollowing()).toBe(true);
    });

    test('refollowUser_givenTheUserLeft_followsNobody', () => {
        // Arrange
        const {echoHandler, presenceChannel} = arrangeEchoHandler();
        const alice = {public_key: 'alice', name: 'Alice'};
        echoHandler.connect();
        presenceChannel.callbacks.here([alice]);
        echoHandler.followUserByPublicKey('alice');
        echoHandler.unfollowUser();
        presenceChannel.callbacks.leaving(alice);

        // Act
        const refollow = () => echoHandler.refollowUser();

        // Assert
        expect(refollow).not.toThrow();
        expect(echoHandler.isFollowingUser()).toBe(false);
    });

    test('unfollowUser_givenAFollowedUser_removesTheMapListener', () => {
        // Arrange
        const {echoHandler, presenceChannel} = arrangeEchoHandler();
        const {listeners} = echoHandler.map.leafletMap;
        echoHandler.connect();
        presenceChannel.callbacks.here([{public_key: 'alice', name: 'Alice'}]);
        echoHandler.followUserByPublicKey('alice');
        const eventsWhileFollowing = listeners.map(({event}) => event);

        // Act
        echoHandler.unfollowUser();

        // Assert
        expect(eventsWhileFollowing).toEqual(['mousedown touchstart']);
        expect(listeners).toEqual([]);
    });

    test.each(['mousedown', 'touchstart'])('followUserByPublicKey_given%sOnTheMap_unfollowsTheUser', (type) => {
        // Arrange
        const {echoHandler} = arrangeEchoHandler();
        const followedUser = {setFollowing: vi.fn(), adjustViewportToThisUser: vi.fn()};
        const container = document.createElement('div');
        document.body.appendChild(container);
        echoHandler.map.leafletMap = L.map(container, {center: [0, 0], zoom: 1});
        vi.spyOn(echoHandler, 'getUserByPublicKey').mockReturnValue(followedUser);
        echoHandler.followUserByPublicKey('someone');
        const followedBefore = echoHandler.isFollowingUser();

        // Act
        container.dispatchEvent(Object.assign(new Event(type, {bubbles: true}), {
            clientX: 10,
            clientY: 10,
            touches: [{clientX: 10, clientY: 10}],
        }));

        // Assert
        expect(followedBefore).toBe(true);
        expect(echoHandler.isFollowingUser()).toBe(false);
        expect(followedUser.setFollowing).toHaveBeenLastCalledWith(false);
    });
});
