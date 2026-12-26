import {MapObject} from '../../../../../models/mapobject.ts';
import {MapTextChangedHandler} from './changed.ts';
import {MapTextDeletedHandler} from './deleted.ts';

describe('MapTextDeletedHandler', () => {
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
        const echo = {map: {mapObjectGroupManager: {getMapTextMapObjectGroup: () => group}}};
        changedHandler = Object.assign(Object.create(MapTextChangedHandler.prototype), {
            echo,
            _latestRequestIdByModelId: {},
            _getCorrectLatLngFromEvent: () => ({}),
        });
        deletedHandler = Object.assign(Object.create(MapTextDeletedHandler.prototype), {echo, _changedHandler: changedHandler});
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        $.ajax = originalAjax;
        vi.restoreAllMocks();
    });

    const change = () => changedHandler.onReceive({model: {id: 5, floor_id: 1}, user: OTHER});
    const answer = (request) => request.success({model: {id: 5, text: 'Wait here'}, model_data: {coordinates: {}}});

    it('onReceive_givenATextDeletedByAnother_deletesOnlyThatText', () => {
        // Arrange
        const mapText = Object.assign(Object.create(MapObject.prototype), {localDelete: vi.fn()});
        group.findMapObjectById.mockImplementation((id) => (id === 5 ? mapText : null));

        // Act
        deletedHandler.onReceive({model_id: 6, model_class: 'MapText', user: OTHER});
        const deletedByOtherId = mapText.localDelete.mock.calls.length;
        deletedHandler.onReceive({model_id: 5, model_class: 'MapText', user: OTHER});

        // Assert
        expect(deletedByOtherId).toBe(0);
        expect(mapText.localDelete).toHaveBeenCalledTimes(1);
    });

    it.each([
        ['AnotherUser', OTHER],
        ['ThisUser', ME],
    ])('onReceive_givenADeleteBy%sWhileTheTextIsFetched_ignoresTheLateAnswer', (name, user) => {
        // Arrange
        change();

        // Act
        deletedHandler.onReceive({model_id: 5, model_class: 'MapText', user});
        answer(requests[0]);

        // Assert
        expect(group.loadMapObject).not.toHaveBeenCalled();
    });

    it('onReceive_givenADeleteOfAnotherText_stillLoadsTheFetchedText', () => {
        // Arrange
        change();

        // Act
        deletedHandler.onReceive({model_id: 6, model_class: 'MapText', user: OTHER});
        answer(requests[0]);

        // Assert
        expect(group.loadMapObject).toHaveBeenCalledTimes(1);
    });
});
