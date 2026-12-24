import {MapObject} from '../../../../../models/mapobject.ts';
import {PolygonChangedHandler} from './changed.ts';
import {PolygonDeletedHandler} from './deleted.ts';

describe('PolygonDeletedHandler', () => {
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
        const echo = {map: {mapObjectGroupManager: {getPolygonRouteMapObjectGroup: () => group}}};
        changedHandler = Object.assign(Object.create(PolygonChangedHandler.prototype), {
            echo,
            _latestRequestIdByModelId: {},
            _getCorrectLatLngFromEvent: () => [],
        });
        deletedHandler = Object.assign(Object.create(PolygonDeletedHandler.prototype), {echo, _changedHandler: changedHandler});
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        $.ajax = originalAjax;
        vi.restoreAllMocks();
    });

    const change = () => changedHandler.onReceive({model: {id: 5, floor_id: 1, polyline: {}}, user: OTHER});
    const answer = (request) => request.success({model_data: {coordinates: []}});

    it('onReceive_givenAPolygonDeletedByAnother_deletesOnlyThatPolygon', () => {
        // Arrange
        const polygon = Object.assign(Object.create(MapObject.prototype), {localDelete: vi.fn()});
        group.findMapObjectById.mockImplementation((id) => (id === 5 ? polygon : null));

        // Act
        deletedHandler.onReceive({model_id: 6, model_class: 'Polygon', user: OTHER});
        const deletedByOtherId = polygon.localDelete.mock.calls.length;
        deletedHandler.onReceive({model_id: 5, model_class: 'Polygon', user: OTHER});

        // Assert
        expect(deletedByOtherId).toBe(0);
        expect(polygon.localDelete).toHaveBeenCalledTimes(1);
    });

    it.each([
        ['AnotherUser', OTHER],
        ['ThisUser', ME],
    ])('onReceive_givenADeleteBy%sWhileCoordinatesAreFetched_ignoresTheLateAnswer', (name, user) => {
        // Arrange
        change();

        // Act
        deletedHandler.onReceive({model_id: 5, model_class: 'Polygon', user});
        answer(requests[0]);

        // Assert
        expect(group.loadMapObject).not.toHaveBeenCalled();
    });

    it('onReceive_givenADeleteOfAnotherPolygon_stillLoadsTheFetchedPolygon', () => {
        // Arrange
        change();

        // Act
        deletedHandler.onReceive({model_id: 6, model_class: 'Polygon', user: OTHER});
        answer(requests[0]);

        // Assert
        expect(group.loadMapObject).toHaveBeenCalledTimes(1);
    });
});
