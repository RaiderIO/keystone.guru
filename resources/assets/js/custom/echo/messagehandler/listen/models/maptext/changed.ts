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
            let self = this;
            let mapTextMapObjectGroup = this.echo.map.mapObjectGroupManager.getMapTextMapObjectGroup()!;

            this.invalidateRequests(e.model.id);
            let requestId = this._latestRequestIdByModelId[e.model.id];

            // The broadcast carries neither text nor coordinates: a long text exceeds Reverb's message size cap
            $.ajax({
                type: 'GET',
                url: `/ajax/${getState().getMapContext().getPublicKey()}/maptext/${e.model.id}`,
                dataType: 'json',
                success: function (json) {
                    // A newer changed or deleted event for this text arrived while this request
                    // was in flight - let that one win instead.
                    if (self._latestRequestIdByModelId[e.model.id] !== requestId) {
                        return;
                    }

                    e.model_data = json.model_data;

                    // Apply the correct coordinates for our choice of facade
                    let coordinates = self._getCorrectLatLngFromEvent(e);
                    e.model = $.extend({}, e.model, {text: json.text}, coordinates === false ? {} : coordinates);

                    let mapObject = mapTextMapObjectGroup.loadMapObject(e.model, null, e.user);
                    mapTextMapObjectGroup.setMapObjectVisibility(mapObject, mapObject.shouldBeVisible());
                }
            });
        }

        return shouldHandle;
    }
}
