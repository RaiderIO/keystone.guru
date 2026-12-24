import {MapTextChangedMessage} from '../../../../message/listen/models/maptext/changed.ts';
import {ModelChangedHandler} from '../modelchangedhandler.ts';
import type {ModelChangedPayload} from '../../../../../../types/echo.d.ts';

export class MapTextChangedHandler extends ModelChangedHandler {

    declare _latestRequestIdByModelId: Record<number, number>;

    constructor(echo: EchoHandler) {
        super(echo, MapTextChangedMessage.getName());

        // The text is fetched asynchronously (see onReceive below), so two changed
        // events for the same text arriving close together may have their GET requests resolve
        // out of order. Track the most recently received event per text id and let a stale
        // response's callback no-op instead of overwriting newer state.
        this._latestRequestIdByModelId = {};
    }

    /**
     * Ignores the answer of any request for this text that is still in flight.
     */
    invalidateRequests(modelId: number): void {
        this._latestRequestIdByModelId[modelId] = (this._latestRequestIdByModelId[modelId] || 0) + 1;
    }

    onReceive(e: ModelChangedPayload): boolean {
        let shouldHandle = super.onReceive(e);

        console.log(`MapTextChangedHandler::onReceive:`, shouldHandle, e);
        if (shouldHandle) {
            this._fetch(e.model.id, e.user);
        }

        return shouldHandle;
    }

    /**
     * The broadcast carries no text: a long one exceeds Reverb's message size cap. The whole text is fetched, so that
     * its parts always belong together.
     * @protected
     */
    _fetch(modelId: number, user: ModelChangedPayload['user']): void {
        let self = this;
        let mapTextMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapTextMapObjectGroup()!;
        let mapTextAtRequest = mapTextMapObjectGroup.findMapObjectById(modelId);
        let saveSequence = mapTextAtRequest?._saveSequence;

        this.invalidateRequests(modelId);
        let requestId = this._latestRequestIdByModelId[modelId];

        $.ajax({
            type: 'GET',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/maptext/${modelId}`,
            dataType: 'json',
            success: function (json) {
                // A newer changed or deleted event for this text arrived while this request
                // was in flight - let that one win instead.
                if (self._latestRequestIdByModelId[modelId] !== requestId) {
                    return;
                }

                let mapText = mapTextMapObjectGroup.findMapObjectById(modelId);
                // Deleted here, of which the event has yet to arrive
                if (mapTextAtRequest !== null && mapText === null) {
                    return;
                }

                // The answer may predate a save of our own, which only a new answer tells
                if (mapText !== null && (mapText.isSaving() || mapText._saveSequence !== saveSequence)) {
                    mapText.afterSaving(() => {
                        if (self._latestRequestIdByModelId[modelId] === requestId) {
                            self._fetch(modelId, user);
                        }
                    });
                    return;
                }

                // Apply the correct coordinates for our choice of facade
                let coordinates = self._getCorrectLatLngFromEvent(json);
                let model = $.extend({}, json.model, coordinates === false ? {} : coordinates);

                let mapObject = mapTextMapObjectGroup.loadMapObject(model, null, user);
                mapTextMapObjectGroup.setMapObjectVisibility(mapObject, mapObject.shouldBeVisible());
            }
        });
    }
}
