import {pickHexFromHandlers} from '../colorutil.ts';
import {c} from '../constants.ts';
import {KillZonePathMapObjectGroup} from './killzonepathmapobjectgroup.ts';

const {fakeEmitterOf, signalsOf} = require('../../test/signals');

const point = (floorId, lat, lng) => ({floor_id: floorId, lat: lat, lng: lng});
const segment = (floorId, offset) => [point(floorId, offset, offset), point(floorId, offset + 1, offset + 1)];
const transportSegment = (points) => ({points: points, transport: true});
const colorAt = (progress) => pickHexFromHandlers(c.map.killZonePath.defaultHandlers, progress);

/**
 * A group wired up just enough to run refresh(): Object.create bypasses the MapObjectGroup
 * constructor chain, which wants a real map manager, and the layer-building collaborators are
 * replaced by spies so the test can count what was created and destroyed.
 *
 * @param {Number} [currentFloorId]
 * @returns {KillZonePathMapObjectGroup}
 */
function buildGroup(currentFloorId = 1) {
    const group = Object.create(KillZonePathMapObjectGroup.prototype);

    group._killZonePaths = [];
    group._renderedSegments = null;
    group.objects = [];
    group.currentId = 1;
    group.clear = vi.fn();
    group.createNewPath = vi.fn((points, options) => ({points: points, color: options.polyline.color, cleanup: vi.fn(), localDelete: vi.fn(), setChained: vi.fn()}));
    group.manager = {getKillZoneMapObjectGroup: () => null};
    group.setMapObjectVisibility = vi.fn();
    group.setLayerToMapObject = vi.fn();

    globalThis.getState = () => ({getCurrentFloor: () => ({id: currentFloorId})});

    return group;
}

/**
 * @param {KillZonePathMapObjectGroup} group
 */
function forgetCalls(group) {
    group.clear.mockClear();
    group.createNewPath.mockClear();
    group.setLayerToMapObject.mockClear();
}

describe('KillZonePathMapObjectGroup.refresh', () => {
    it('builds a polyline per drawable segment on the first run', () => {
        const group = buildGroup();

        group.refresh([segment(1, 0), segment(1, 10)]);

        expect(group.createNewPath.mock.calls).toEqual([
            [segment(1, 0), {polyline: {color: colorAt(0)}}],
            [segment(1, 10), {polyline: {color: colorAt(100)}}],
        ]);
        const paths = group.createNewPath.mock.results.map((result) => result.value);
        expect(group.setMapObjectVisibility.mock.calls).toEqual([[paths[0], true], [paths[1], true]]);
    });

    it('drops segments that have fewer than two points on the current floor', () => {
        const group = buildGroup(1);

        group.refresh([[point(1, 0, 0), point(2, 1, 1)], segment(1, 10)]);

        expect(group.createNewPath).toHaveBeenCalledOnce();
    });

    // The regression this pins (#4590): every save rebuilt all 23 polylines of a 24-pull route.
    it('recreates nothing when the incoming paths are identical to the drawn ones', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0), segment(1, 10), segment(1, 20)]);
        forgetCalls(group);

        group.refresh([segment(1, 0), segment(1, 10), segment(1, 20)]);

        expect(group.clear).not.toHaveBeenCalled();
        expect(group.createNewPath).not.toHaveBeenCalled();
        expect(group.setLayerToMapObject).not.toHaveBeenCalled();
    });

    it('recreates only the segment whose points moved', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0), segment(1, 10), segment(1, 20)]);
        const untouched = group._renderedSegments[0].path;
        forgetCalls(group);

        group.refresh([segment(1, 0), [point(1, 10, 10), point(1, 99, 99)], segment(1, 20)]);

        expect(group.clear).not.toHaveBeenCalled();
        expect(group.createNewPath).toHaveBeenCalledOnce();
        expect(group.createNewPath.mock.calls[0][0]).toEqual([point(1, 10, 10), point(1, 99, 99)]);
        expect(group._renderedSegments[0].path).toBe(untouched);
    });

    it.each([
        ['latitude', [point(1, 10, 10), point(1, 99, 11)]],
        ['longitude', [point(1, 10, 10), point(1, 11, 99)]],
    ])('recreates a segment when only the %s of a point moved', (coordinate, movedSegment) => {
        const group = buildGroup();
        group.refresh([segment(1, 0), segment(1, 10)]);
        forgetCalls(group);

        group.refresh([segment(1, 0), movedSegment]);

        expect(group.createNewPath).toHaveBeenCalledOnce();
        expect(group.createNewPath.mock.calls[0][0]).toEqual(movedSegment);
    });

    // A pull moved within the route shifts a segment's position, and with it its gradient colour.
    it('recreates a segment whose colour changed even though its points did not', () => {
        const group = buildGroup(1);
        group.refresh([segment(1, 0), segment(2, 50)]);
        forgetCalls(group);

        group.refresh([segment(2, 50), segment(1, 0)]);

        expect(group.clear).not.toHaveBeenCalled();
        expect(group.createNewPath.mock.calls).toEqual([[segment(1, 0), {polyline: {color: colorAt(100)}}]]);
    });

    it('destroys the path it replaces so it leaves no layer behind', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0)]);
        const replaced = group._renderedSegments[0].path;
        replaced.cleanup = vi.fn();
        replaced.localDelete = vi.fn();
        forgetCalls(group);

        group.refresh([[point(1, 0, 0), point(1, 99, 99)]]);

        expect(group.setLayerToMapObject).toHaveBeenCalledWith(null, replaced);
        expect(replaced.cleanup).toHaveBeenCalledOnce();
        expect(replaced.localDelete).toHaveBeenCalledOnce();
    });

    it('rebuilds everything when a segment was added, so the colour gradient is redistributed', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0), segment(1, 10)]);
        forgetCalls(group);

        group.refresh([segment(1, 0), segment(1, 10), segment(1, 20)]);

        expect(group.clear).toHaveBeenCalledOnce();
        expect(group.createNewPath).toHaveBeenCalledTimes(3);
    });

    // Deleting all pulls calls refresh([]); the diff must not swallow it.
    it('rebuilds when the paths are emptied', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0)]);
        forgetCalls(group);

        group.refresh([]);

        expect(group.clear).toHaveBeenCalledOnce();
        expect(group.createNewPath).not.toHaveBeenCalled();
        expect(group._renderedSegments).toEqual([]);
    });

    // A floor change (update()) and a path weight change both call refresh() without paths, and the
    // weight is read inside createNewPath() - so those must not take the diff path.
    it('always rebuilds every polyline when called without paths', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0), segment(1, 10)]);
        forgetCalls(group);

        group.refresh();

        expect(group.clear).toHaveBeenCalledOnce();
        expect(group.createNewPath).toHaveBeenCalledTimes(2);
    });
});

describe('KillZonePathMapObjectGroup chained pulls', () => {
    const connection = (fromId, toId, points, transport = false) =>
        ({points: points, transport: transport, from_kill_zone_id: fromId, to_kill_zone_id: toId});

    /**
     * @param {Array<Number[]>} chains Pairs of pull ids that are connected.
     * @returns {{group: KillZonePathMapObjectGroup, chains: Array<Number[]>}}
     */
    function buildChainedGroup(chains) {
        const group = buildGroup();
        const killZones = {1: {id: 1}, 2: {id: 2}, 3: {id: 3}};
        group.manager = {
            getKillZoneMapObjectGroup: () => ({
                findMapObjectById: (id) => killZones[id] ?? null,
                chainedPulls: {isConnected: (from, to) => chains.some(([fromId, toId]) => fromId === from.id && toId === to.id)},
            }),
        };

        return {group, chains};
    }

    const markedStates = (group) => group._renderedSegments.map(({path}) => path.setChained.mock.lastCall[0]);

    it('refresh_givenAChain_marksEveryPartOfTheLineBetweenItsPullsOnly', () => {
        // Arrange
        const {group} = buildChainedGroup([[1, 2]]);

        // Act
        group.refresh([
            connection(null, 1, segment(1, 0)),
            connection(1, 2, segment(1, 10)),
            connection(1, 2, segment(1, 20), true),
            connection(2, 3, segment(1, 30)),
        ]);

        // Assert
        expect(markedStates(group)).toEqual([false, true, true, false]);
    });

    it('refresh_givenASegmentWithoutPulls_leavesItUnmarked', () => {
        // Arrange
        const {group} = buildChainedGroup([[1, 2]]);

        // Act
        group.refresh([segment(1, 0), connection(1, 2, segment(1, 10))]);

        // Assert
        expect(markedStates(group)).toEqual([false, true]);
    });

    it('refresh_givenAPullThatIsGone_leavesItsLineUnmarked', () => {
        // Arrange
        const {group} = buildChainedGroup([[1, 2]]);

        // Act
        group.refresh([connection(1, 2, segment(1, 0)), connection(2, 99, segment(1, 10))]);

        // Assert
        expect(markedStates(group)).toEqual([true, false]);
    });

    it('refresh_givenTheSameLineBetweenOtherPulls_marksItWithoutDrawingItAgain', () => {
        // Arrange
        const {group} = buildChainedGroup([[1, 2]]);
        group.refresh([connection(1, 3, segment(1, 0))]);
        const markedBefore = markedStates(group);
        forgetCalls(group);

        // Act
        group.refresh([connection(1, 2, segment(1, 0))]);

        // Assert
        expect(group.createNewPath).not.toHaveBeenCalled();
        expect(markedBefore).toEqual([false]);
        expect(markedStates(group)).toEqual([true]);
    });

    it('refresh_givenAMovedLineOfAChain_marksTheNewLine', () => {
        // Arrange
        const {group} = buildChainedGroup([[1, 2]]);
        group.refresh([connection(1, 2, segment(1, 0))]);
        const replaced = group._renderedSegments[0].path;

        // Act
        group.refresh([connection(1, 2, segment(1, 50))]);

        // Assert
        expect(group._renderedSegments[0].path).not.toBe(replaced);
        expect(markedStates(group)).toEqual([true]);
    });

    describe('load', () => {
        afterEach(() => {
            vi.restoreAllMocks();
        });

        /**
         * @returns {{group: KillZonePathMapObjectGroup, chains: Number[][], killZoneMapObjectGroup: Signalable, state: Signalable}}
         */
        function buildLoadableGroup() {
            const {group, chains} = buildChainedGroup([]);
            const killZoneMapObjectGroup = Object.assign(fakeEmitterOf('KillZoneMapObjectGroup'), group.manager.getKillZoneMapObjectGroup());
            const state = Object.assign(fakeEmitterOf('StateManager'), {
                getCurrentFloor: () => ({id: 1}),
                getMapContext: () => ({getKillZonePaths: () => [connection(1, 2, segment(1, 0))]}),
            });
            group.manager = {getKillZoneMapObjectGroup: () => killZoneMapObjectGroup};
            group._subscriptions = new Map();
            globalThis.StateManager = {SIGNALS: signalsOf('StateManager')};
            globalThis.KillZoneMapObjectGroup = {SIGNALS: signalsOf('KillZoneMapObjectGroup')};
            globalThis.getState = () => state;

            return {group, chains, killZoneMapObjectGroup, state};
        }

        it('load_givenTheChainsChangeLater_updatesTheMarkingWithoutNewPaths', () => {
            // Arrange
            const {group, chains, killZoneMapObjectGroup} = buildLoadableGroup();
            group.load();
            const markedBefore = markedStates(group);
            forgetCalls(group);

            // Act
            chains.push([1, 2]);
            killZoneMapObjectGroup.signal('chainedpulls:changed');

            // Assert
            expect(markedBefore).toEqual([false]);
            expect(markedStates(group)).toEqual([true]);
            expect(group.createNewPath).not.toHaveBeenCalled();
        });

        it('load_givenAnotherRouteIsLoaded_handlesEachSignalOnce', () => {
            // Arrange - as in production: in debug mode Signalable ignores the second listener
            vi.spyOn(Signalable, 'debug', 'get').mockReturnValue(false);
            const {group, killZoneMapObjectGroup, state} = buildLoadableGroup();
            group.load();
            group.load();
            group.refresh = vi.fn();
            group._refreshChainedSegments = vi.fn();
            group._fetchAndRefreshCurrentRoute = vi.fn();
            const sent = [
                () => killZoneMapObjectGroup.signal('save:success', {object: {}}),
                () => killZoneMapObjectGroup.signal('delete:success', {json: {}}),
                () => killZoneMapObjectGroup.signal('chainedpulls:changed'),
                () => state.signal(StateManager.SIGNALS.KILLZONEPATHWEIGHT_CHANGED),
                () => state.signal(StateManager.SIGNALS.KILLZONEPATHWALKED_CHANGED),
            ];

            // Act
            const callCounts = sent.map(send => {
                vi.clearAllMocks();
                send();

                return [group.refresh, group._refreshChainedSegments, group._fetchAndRefreshCurrentRoute].map(fn => fn.mock.calls.length);
            });

            // Assert
            expect(callCounts).toEqual([[1, 0, 0], [1, 0, 0], [0, 1, 0], [1, 0, 0], [0, 0, 1]]);
        });
    });
});

describe('KillZonePathMapObjectGroup transport rides', () => {
    it('draws a transport ride as a transport path in its place in the colour gradient', () => {
        const group = buildGroup();

        group.refresh([segment(1, 0), transportSegment(segment(1, 10)), segment(1, 20)]);

        expect(group.createNewPath.mock.calls).toEqual([
            [segment(1, 0), {polyline: {color: colorAt(0)}}],
            [segment(1, 10), {polyline: {color: colorAt(50)}, transport: true}],
            [segment(1, 20), {polyline: {color: colorAt(100)}}],
        ]);
    });

    it('draws each run of a transport ride that leaves the floor and comes back', () => {
        const group = buildGroup(1);

        group.refresh([transportSegment([
            point(1, 0, 0), point(1, 1, 1), point(2, 2, 2), point(1, 3, 3), point(1, 4, 4),
        ])]);

        expect(group.createNewPath.mock.calls.map((call) => call[0])).toEqual([
            [point(1, 0, 0), point(1, 1, 1)],
            [point(1, 3, 3), point(1, 4, 4)],
        ]);
    });

    it('recreates a segment that turned into a transport ride with the same points', () => {
        const group = buildGroup();
        group.refresh([segment(1, 0), segment(1, 10)]);
        forgetCalls(group);

        group.refresh([segment(1, 0), transportSegment(segment(1, 10))]);

        expect(group.createNewPath.mock.calls).toEqual([[segment(1, 10), {polyline: {color: colorAt(100)}, transport: true}]]);
    });

    it.each([
        [true, '10, 10'],
        [false, undefined],
    ])('dashes the layer of a transport path: transport %s', (transport, expectedDashArray) => {
        const group = buildGroup();
        group.manager = {map: {options: {noUI: false}}};
        group._restorePoints = () => [];
        globalThis.L = {polyline: vi.fn((latLngs, options) => options)};

        const options = group._createLayer({transport: transport});

        expect(options.dashArray).toBe(expectedDashArray);
        expect(options.pane).toBe('overlayPane');
    });
});

describe('KillZonePathMapObjectGroup._fetchAndRefreshCurrentRoute', () => {
    globalThis.MapContextDungeonRoute = class MapContextDungeonRoute {
        static SIGNALS = signalsOf('MapContextDungeonRoute');

        getPublicKey() {
            return 'abcdef1';
        }
    };

    it('fetches the paths of the route on the map', () => {
        const group = buildGroup();
        group.fetchAndRefresh = vi.fn();
        globalThis.getState = () => ({getMapContext: () => new MapContextDungeonRoute()});

        group._fetchAndRefreshCurrentRoute();

        expect(group.fetchAndRefresh.mock.calls).toEqual([['abcdef1']]);
    });

    it('fetches nothing when the map shows no route', () => {
        const group = buildGroup();
        group.fetchAndRefresh = vi.fn();
        globalThis.getState = () => ({getMapContext: () => ({})});

        group._fetchAndRefreshCurrentRoute();

        expect(group.fetchAndRefresh).not.toHaveBeenCalled();
    });
});
