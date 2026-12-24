import {ModelChangedHandler} from '../modelchangedhandler.ts';
import {PolygonChangedHandler} from './changed.ts';

describe('PolygonChangedHandler', () => {
    const originalGetState = globalThis.getState;
    const originalAjax = $.ajax;
    let requests;
    let group;
    let handler;

    beforeEach(() => {
        requests = [];
        $.ajax = (options) => requests.push(options);
        globalThis.getState = () => ({getMapContext: () => ({getPublicKey: () => 'abc'})});
        vi.spyOn(console, 'log').mockImplementation(() => {});
        vi.spyOn(ModelChangedHandler.prototype, 'onReceive').mockReturnValue(true);

        group = {
            loadMapObject: vi.fn(() => ({shouldBeVisible: () => true})),
            setMapObjectVisibility: vi.fn(),
        };
        handler = Object.create(PolygonChangedHandler.prototype);
        handler.echo = {map: {mapObjectGroupManager: {getPolygonRouteMapObjectGroup: () => group}}};
        handler._latestRequestIdByModelId = {};
        handler._getCorrectLatLngFromEvent = (e) => e.model_data.coordinates;
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        $.ajax = originalAjax;
        vi.restoreAllMocks();
    });

    const changedEvent = (fillOpacity) => ({model: {id: 5, floor_id: 1, fill_opacity: fillOpacity, polyline: {}}, user: {}});

    it('onReceive_givenAChangedPolygon_loadsItWithTheFetchedCoordinates', () => {
        // Arrange
        const coordinates = [{lat: -1, lng: 2, floor_id: 3}];

        // Act
        handler.onReceive(changedEvent(40));
        requests[0].success({model_data: {coordinates}});

        // Assert
        expect(requests[0].url).toBe('/ajax/abc/polygon/5');
        const model = group.loadMapObject.mock.calls[0][0];
        expect(model.floor_id).toBe(3);
        expect(model.fill_opacity).toBe(40);
        expect(JSON.parse(model.polyline.vertices_json)).toEqual(coordinates);
    });

    it('onReceive_givenTheOlderRequestAnswersLast_keepsTheNewerPolygon', () => {
        // Arrange
        const answer = {model_data: {coordinates: []}};
        handler.onReceive(changedEvent(40));
        handler.onReceive(changedEvent(80));

        // Act
        requests[1].success(answer);
        requests[0].success(answer);

        // Assert
        expect(group.loadMapObject.mock.calls.map(([model]) => model.fill_opacity)).toEqual([80]);
    });
});
