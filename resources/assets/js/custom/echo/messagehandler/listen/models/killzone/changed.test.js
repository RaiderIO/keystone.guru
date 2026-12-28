import {KillZonePathMapObjectGroup} from '../../../../../mapobjectgroups/killzonepathmapobjectgroup.ts';
import {KillZoneChangedHandler} from './changed.ts';
import {KillZoneDeletedHandler} from './deleted.ts';

// ---------------------------------------------------------------------------
// Both handlers with the real debounce of the lines group. Only the server, the pulls and the notification are stand-ins.
// ---------------------------------------------------------------------------

describe('KillZoneChangedHandler.onReceive', () => {
    const previous = {};
    const anna = {public_key: 'anna', name: 'Anna'};
    const ben = {public_key: 'ben', name: 'Ben'};
    let changedHandler;
    let deletedHandler;
    let pulls;

    beforeEach(() => {
        vi.useFakeTimers();
        vi.spyOn(console, 'log').mockImplementation(() => {});
        ['$', 'getState', 'lang', 'Handlebars', 'showInfoNotification'].forEach(name => previous[name] = globalThis[name]);
        globalThis.$ = {...previous.$, ajax: vi.fn()};
        globalThis.Handlebars = require('handlebars');
        globalThis.showInfoNotification = vi.fn();
        globalThis.lang = {get: (key, values) => `${key.replace('js.', '')} ${JSON.stringify(values)}`};
        globalThis.getState = () => ({isEchoEnabled: () => true, getUser: () => ({public_key: 'local-user'}), getMapContext: () => ({register: () => {}})});

        pulls = {};
        const pathGroup = new (class extends KillZonePathMapObjectGroup {
            reset() {
                return this;
            }

            _updateVisibility() {
            }
        })(Object.assign(Object.create(globalThis.MapObjectGroupManager.prototype), {map: {register: () => {}}}), false);
        const pullGroup = {
            loadMapObject: ({id, index}) => pulls[id] = Object.assign(pulls[id] ?? {toString() {
                return `Pull ${this.index}`;
            }, localDelete: () => {}, cleanup: () => {}}, {index}),
            findMapObjectById: (id) => pulls[id] ?? null,
            setMapObjectVisibility: () => {},
        };
        const echo = {
            getUserByPublicKey: () => null,
            map: {mapObjectGroupManager: {getKillZoneMapObjectGroup: () => pullGroup, getKillZonePathMapObjectGroup: () => pathGroup}},
        };
        changedHandler = new KillZoneChangedHandler(echo);
        deletedHandler = new KillZoneDeletedHandler(echo);
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
        Object.assign(globalThis, previous);
    });

    /**
     * @param {number} id
     * @param {number} index
     * @param {Object} user
     */
    function change(id, index, user = anna) {
        changedHandler.onReceive({model: {id, index}, order_revision: id, context_route_key: 'abc', user});
        vi.advanceTimersByTime(50);
    }

    /** @returns {string[]} */
    const requestedUrls = () => globalThis.$.ajax.mock.calls.map(([{url}]) => url);

    /** @returns {string[]} */
    const notifications = () => globalThis.showInfoNotification.mock.calls.map(([text]) => text);

    it('onReceive_givenOneChange_refreshesTheLinesAndNamesThePull', () => {
        // Act
        change(7, 3);
        vi.advanceTimersByTime(250);

        // Assert
        expect(requestedUrls()).toEqual(['/ajax/abc/killzone/paths']);
        expect(notifications()).toEqual(['echo_object_changed_notification {"object":"Pull 3","user":"Anna"}']);
    });

    it('onReceive_givenABurstFromOneUser_sendsOneRequestAndShowsOneNotification', () => {
        // Act
        for (let i = 1; i <= 20; i++) {
            change(i, i);
        }
        const shownBefore = [requestedUrls().length, notifications().length, Object.keys(pulls).length];
        vi.advanceTimersByTime(1000);

        // Assert
        expect(shownBefore).toEqual([0, 0, 20]);
        expect(requestedUrls()).toEqual(['/ajax/abc/killzone/paths']);
        expect(notifications()).toEqual(['echo_pulls_changed_notification {"count":"20","user":"Anna"}']);
    });

    it('onReceive_givenSeveralChangesOfOnePull_namesThatPullOnce', () => {
        // Act
        change(7, 3);
        change(7, 4);
        vi.advanceTimersByTime(1000);

        // Assert
        expect(notifications()).toEqual(['echo_object_changed_notification {"object":"Pull 4","user":"Anna"}']);
    });

    it('onReceive_givenABurstFromTwoUsers_showsOneNotificationForEach', () => {
        // Act
        change(1, 1, anna);
        change(2, 2, ben);
        change(3, 3, anna);
        vi.advanceTimersByTime(1000);

        // Assert
        expect(requestedUrls()).toHaveLength(1);
        expect(notifications()).toEqual([
            'echo_pulls_changed_notification {"count":"2","user":"Anna"}',
            'echo_object_changed_notification {"object":"Pull 2","user":"Ben"}',
        ]);
    });

    it('onReceive_givenTwoChangesFarApart_showsBoth', () => {
        // Act
        change(1, 1);
        vi.advanceTimersByTime(1000);
        change(2, 2);
        vi.advanceTimersByTime(1000);

        // Assert
        expect(requestedUrls()).toHaveLength(2);
        expect(notifications()).toEqual([
            'echo_object_changed_notification {"object":"Pull 1","user":"Anna"}',
            'echo_object_changed_notification {"object":"Pull 2","user":"Anna"}',
        ]);
    });

    it('onReceive_givenChangesThatKeepComing_doesNotWaitForTheLast', () => {
        // Act
        for (let i = 0; i < 70; i++) {
            change(i % 10 + 1, i % 10 + 1);
        }

        // Assert
        expect(requestedUrls()).toHaveLength(1);
        expect(notifications()).toEqual(['echo_pulls_changed_notification {"count":"10","user":"Anna"}']);
    });

    it('onReceive_givenADeleteThatRenumbersTheRest_sendsOneRequest', () => {
        // Arrange
        change(1, 1);
        vi.advanceTimersByTime(1000);
        globalThis.$.ajax.mockClear();

        // Act
        deletedHandler.onReceive({model_id: 1, model_class: 'KillZone', context_route_key: 'abc', user: anna});
        change(2, 1);
        change(3, 2);
        vi.advanceTimersByTime(1000);

        // Assert
        expect(requestedUrls()).toEqual(['/ajax/abc/killzone/paths']);
    });
});
