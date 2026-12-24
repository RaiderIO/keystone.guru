import {ModelChangedHandler} from '../modelchangedhandler.ts';
import {MapTextChangedHandler} from './changed.ts';

describe('MapTextChangedHandler', () => {
    const originalGetState = globalThis.getState;
    const originalAjax = $.ajax;
    let requests;
    let group;
    let handler;
    let mapText;

    beforeEach(() => {
        requests = [];
        $.ajax = (options) => requests.push(options);
        globalThis.getState = () => ({getMapContext: () => ({getPublicKey: () => 'abc'})});
        vi.spyOn(console, 'log').mockImplementation(() => {});
        vi.spyOn(ModelChangedHandler.prototype, 'onReceive').mockReturnValue(true);

        mapText = null;
        group = {
            findMapObjectById: () => mapText,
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
    const answer = (fontSize, coordinates = {}) => ({model: {id: 5, floor_id: 1, font_size: fontSize, text: 'Wait here'}, model_data: {coordinates}});
    const loadedFontSizes = () => group.loadMapObject.mock.calls.map(([model]) => model.font_size);

    function givenAMapText() {
        let callback = null;
        let isSaving = false;
        mapText = {
            _saveSequence: 0,
            isSaving: () => isSaving,
            afterSaving: (newCallback) => (isSaving ? callback = newCallback : newCallback()),
            startSave: () => {
                mapText._saveSequence++;
                isSaving = true;
            },
            finishSave: () => {
                isSaving = false;
                callback?.();
            },
        };
    }

    it('onReceive_givenATextChangedAgainSinceTheEvent_loadsEverythingFromTheAnswer', () => {
        // Arrange
        const coordinates = {lat: -1, lng: 2, floor_id: 3, font_scale: 2};

        // Act
        handler.onReceive(changedEvent(40));
        requests[0].success(answer(80, coordinates));

        // Assert
        expect(requests[0].url).toBe('/ajax/abc/maptext/5');
        expect(group.loadMapObject.mock.calls[0][0]).toEqual({id: 5, font_size: 80, text: 'Wait here', ...coordinates});
    });

    it('onReceive_givenTheOlderRequestAnswersLast_keepsTheNewerText', () => {
        // Arrange
        handler.onReceive(changedEvent(40));
        handler.onReceive(changedEvent(80));

        // Act
        requests[1].success(answer(80));
        requests[0].success(answer(40));

        // Assert
        expect(loadedFontSizes()).toEqual([80]);
    });

    it('onReceive_givenALocalSaveFinishedWhileFetching_dropsTheAnswerAndFetchesAgain', () => {
        // Arrange
        givenAMapText();
        handler.onReceive(changedEvent(40));
        mapText.startSave();
        mapText.finishSave();

        // Act
        requests[0].success(answer(40));
        const loadedFromTheOldAnswer = loadedFontSizes();
        requests[1]?.success(answer(80));

        // Assert
        expect(loadedFromTheOldAnswer).toEqual([]);
        expect(loadedFontSizes()).toEqual([80]);
        expect(requests).toHaveLength(2);
    });

    it('onReceive_givenALocalSaveStillInFlight_fetchesAgainOnlyOnceItIsAnswered', () => {
        // Arrange
        givenAMapText();
        mapText.startSave();
        handler.onReceive(changedEvent(40));

        // Act
        requests[0].success(answer(40));
        const requestCountDuringTheSave = requests.length;
        mapText.finishSave();

        // Assert
        expect(requestCountDuringTheSave).toBe(1);
        expect(requests).toHaveLength(2);
        expect(loadedFontSizes()).toEqual([]);
    });

    it('onReceive_givenTheTextDeletedDuringTheLocalSave_doesNotFetchItAgain', () => {
        // Arrange
        givenAMapText();
        mapText.startSave();
        handler.onReceive(changedEvent(40));
        requests[0].success(answer(40));

        // Act
        handler.invalidateRequests(5);
        mapText.finishSave();

        // Assert
        expect(requests).toHaveLength(1);
    });

    it('onReceive_givenTheTextIsGoneLocally_doesNotBringItBack', () => {
        // Arrange
        givenAMapText();
        handler.onReceive(changedEvent(40));

        // Act
        mapText = null;
        requests[0].success(answer(40));

        // Assert
        expect(group.loadMapObject).not.toHaveBeenCalled();
    });
});
