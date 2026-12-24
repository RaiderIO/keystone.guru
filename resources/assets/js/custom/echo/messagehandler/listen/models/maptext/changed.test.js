import {ModelChangedHandler} from '../modelchangedhandler.ts';
import {MapTextChangedHandler} from './changed.ts';

describe('MapTextChangedHandler', () => {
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
        handler = Object.create(MapTextChangedHandler.prototype);
        handler.echo = {map: {mapObjectGroupManager: {getMapTextMapObjectGroup: () => group}}};
        handler._latestRequestIdByModelId = {};
        handler._getCorrectLatLngFromEvent = (e) => e.model_data.coordinates;
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        $.ajax = originalAjax;
        vi.restoreAllMocks();
    });

    const changedEvent = (fontSize) => ({model: {id: 5, floor_id: 1, font_size: fontSize}, user: {}});

    it('onReceive_givenAChangedText_loadsItWithTheFetchedTextAndCoordinates', () => {
        // Arrange
        const coordinates = {lat: -1, lng: 2, floor_id: 3};

        // Act
        handler.onReceive(changedEvent(40));
        requests[0].success({text: 'Wait here', model_data: {coordinates}});

        // Assert
        expect(requests[0].url).toBe('/ajax/abc/maptext/5');
        const model = group.loadMapObject.mock.calls[0][0];
        expect(model).toEqual({id: 5, font_size: 40, text: 'Wait here', lat: -1, lng: 2, floor_id: 3});
    });

    it('onReceive_givenTheOlderRequestAnswersLast_keepsTheNewerText', () => {
        // Arrange
        const answer = {text: 'Wait here', model_data: {coordinates: {}}};
        handler.onReceive(changedEvent(40));
        handler.onReceive(changedEvent(80));

        // Act
        requests[1].success(answer);
        requests[0].success(answer);

        // Assert
        expect(group.loadMapObject.mock.calls.map(([model]) => model.font_size)).toEqual([80]);
    });
});
