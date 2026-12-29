import {MapObject} from '../../../../models/mapobject.ts';
import {ArrowChangedHandler} from './arrow/changed.ts';
import {ArrowDeletedHandler} from './arrow/deleted.ts';
import {BrushlineChangedHandler} from './brushline/changed.ts';
import {BrushlineDeletedHandler} from './brushline/deleted.ts';
import {PathChangedHandler} from './path/changed.ts';
import {PathDeletedHandler} from './path/deleted.ts';
import {PolygonChangedHandler} from './polygon/changed.ts';
import {PolygonDeletedHandler} from './polygon/deleted.ts';

describe.each([
    ['Arrow', ArrowChangedHandler, ArrowDeletedHandler, 'getArrowMapObjectGroup'],
    ['Brushline', BrushlineChangedHandler, BrushlineDeletedHandler, 'getBrushlineMapObjectGroup'],
    ['Path', PathChangedHandler, PathDeletedHandler, 'getPathMapObjectGroup'],
    ['Polygon', PolygonChangedHandler, PolygonDeletedHandler, 'getPolygonRouteMapObjectGroup'],
])('PolylineDeletedHandler for a %s', (modelClass, ChangedHandler, DeletedHandler, groupGetter) => {
    const originalGetState = globalThis.getState;
    const originalAjax = $.ajax;
    const OTHER = {public_key: 'other', name: null};
    const ME = {public_key: 'me', name: null};
    let requests;
    let group;
    let changedHandler;
    let deletedHandler;

    beforeEach(() => {
        requests = [];
        $.ajax = (options) => requests.push(options);
        globalThis.getState = () => ({
            getMapContext: () => ({getPublicKey: () => 'abc'}),
            getUser: () => ME,
            isEchoEnabled: () => true,
        });
        vi.spyOn(console, 'log').mockImplementation(() => {});

        group = {
            findMapObjectById: vi.fn(() => null),
            loadMapObject: vi.fn(() => ({shouldBeVisible: () => true})),
            setMapObjectVisibility: vi.fn(),
        };
        const echo = {map: {mapObjectGroupManager: {[groupGetter]: () => group}}};
        changedHandler = Object.assign(Object.create(ChangedHandler.prototype), {
            echo,
            _latestRequestIdByModelId: {},
            _getCorrectLatLngFromEvent: () => [],
        });
        deletedHandler = Object.assign(Object.create(DeletedHandler.prototype), {echo, _changedHandler: changedHandler});
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        $.ajax = originalAjax;
        vi.restoreAllMocks();
    });

    const change = () => changedHandler.onReceive({model: {id: 5, floor_id: 1, polyline: {}}, user: OTHER});
    const answer = (request) => request.success({model_data: {coordinates: []}});

    it('onReceive_givenALineDeletedByAnother_deletesOnlyThatLine', () => {
        // Arrange
        const line = Object.assign(Object.create(MapObject.prototype), {localDelete: vi.fn()});
        group.findMapObjectById.mockImplementation((id) => (id === 5 ? line : null));

        // Act
        deletedHandler.onReceive({model_id: 6, model_class: modelClass, user: OTHER});
        const deletedByOtherId = line.localDelete.mock.calls.length;
        deletedHandler.onReceive({model_id: 5, model_class: modelClass, user: OTHER});

        // Assert
        expect(deletedByOtherId).toBe(0);
        expect(line.localDelete).toHaveBeenCalledTimes(1);
    });

    it.each([
        ['AnotherUser', OTHER],
        ['ThisUser', ME],
    ])('onReceive_givenADeleteBy%sWhileCoordinatesAreFetched_ignoresTheLateAnswer', (name, user) => {
        // Arrange
        change();

        // Act
        deletedHandler.onReceive({model_id: 5, model_class: modelClass, user});
        answer(requests[0]);

        // Assert
        expect(group.loadMapObject).not.toHaveBeenCalled();
    });

    it('onReceive_givenADeleteOfAnotherLine_stillLoadsTheFetchedLine', () => {
        // Arrange
        change();

        // Act
        deletedHandler.onReceive({model_id: 6, model_class: modelClass, user: OTHER});
        answer(requests[0]);

        // Assert
        expect(group.loadMapObject).toHaveBeenCalledTimes(1);
    });
});
