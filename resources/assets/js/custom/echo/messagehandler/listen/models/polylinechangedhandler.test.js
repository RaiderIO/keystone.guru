import {ModelChangedHandler} from './modelchangedhandler.ts';
import {ArrowChangedHandler} from './arrow/changed.ts';
import {BrushlineChangedHandler} from './brushline/changed.ts';
import {PathChangedHandler} from './path/changed.ts';
import {PolygonChangedHandler} from './polygon/changed.ts';

describe.each([
    ['arrow', ArrowChangedHandler, 'getArrowMapObjectGroup'],
    ['brushline', BrushlineChangedHandler, 'getBrushlineMapObjectGroup'],
    ['path', PathChangedHandler, 'getPathMapObjectGroup'],
    ['polygon', PolygonChangedHandler, 'getPolygonRouteMapObjectGroup'],
])('PolylineChangedHandler for a %s', (name, ChangedHandler, groupGetter) => {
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
        handler = Object.create(ChangedHandler.prototype);
        handler.echo = {map: {mapObjectGroupManager: {[groupGetter]: () => group}}};
        handler._latestRequestIdByModelId = {};
        handler._getCorrectLatLngFromEvent = (e) => e.model_data.coordinates;
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        $.ajax = originalAjax;
        vi.restoreAllMocks();
    });

    const changedEvent = (weight) => ({model: {id: 5, floor_id: 1, polyline: {weight}}, user: {}});

    it('onReceive_givenAChangedLine_loadsItWithTheFetchedCoordinates', () => {
        // Arrange
        const coordinates = [{lat: -1, lng: 2, floor_id: 3}];

        // Act
        handler.onReceive(changedEvent(1));
        requests[0].success({model_data: {coordinates}});

        // Assert
        expect(requests[0].url).toBe(`/ajax/abc/${name}/5`);
        const model = group.loadMapObject.mock.calls[0][0];
        expect(model.floor_id).toBe(3);
        expect(model.polyline.weight).toBe(1);
        expect(JSON.parse(model.polyline.vertices_json)).toEqual(coordinates);
    });

    it('onReceive_givenTheOlderRequestAnswersLast_keepsTheNewerLine', () => {
        // Arrange
        const answer = {model_data: {coordinates: []}};
        handler.onReceive(changedEvent(1));
        handler.onReceive(changedEvent(4));

        // Act
        requests[1].success(answer);
        requests[0].success(answer);

        // Assert
        expect(group.loadMapObject.mock.calls.map(([model]) => model.polyline.weight)).toEqual([4]);
    });
});
