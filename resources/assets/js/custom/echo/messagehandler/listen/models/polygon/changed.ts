import {PolygonChangedMessage} from '../../../../message/listen/models/polygon/changed.ts';
import {ModelChangedHandler} from '../modelchangedhandler.ts';
import type {PolylineChangedPayload} from '../../../../../../types/echo.d.ts';

export class PolygonChangedHandler extends ModelChangedHandler {

    declare _latestRequestIdByModelId: Record<number, number>;

    constructor(echo: EchoHandler) {
        super(echo, PolygonChangedMessage.getName());

        // Coordinates are now fetched asynchronously (see onReceive below), so two changed
        // events for the same polygon arriving close together may have their GET requests resolve
        // out of order. Track the most recently received event per polygon id and let a stale
        // response's callback no-op instead of overwriting newer state.
        this._latestRequestIdByModelId = {};
    }

    /**
     * Ignores the answer of any request for this polygon that is still in flight.
     */
    invalidateRequests(modelId: number): void {
        this._latestRequestIdByModelId[modelId] = (this._latestRequestIdByModelId[modelId] || 0) + 1;
    }

    onReceive(e: PolylineChangedPayload): boolean {
        let shouldHandle = super.onReceive(e);

        console.log(`PolygonChangedHandler::onReceive:`, shouldHandle, e);
        if (shouldHandle) {
            let self = this;
            let polygonMapObjectGroup = this.echo.map.mapObjectGroupManager.getPolygonRouteMapObjectGroup()!;

            this.invalidateRequests(e.model.id);
            let requestId = this._latestRequestIdByModelId[e.model.id];

            // The broadcast carries no coordinates: a large polygon exceeds Reverb's message size cap
            $.ajax({
                type: 'GET',
                url: `/ajax/${getState().getMapContext().getPublicKey()}/polygon/${e.model.id}`,
                dataType: 'json',
                success: function (json) {
                    // A newer changed or deleted event for this polygon arrived while this request
                    // was in flight - let that one win instead.
                    if (self._latestRequestIdByModelId[e.model.id] !== requestId) {
                        return;
                    }

                    e.model_data = json.model_data;

                    // Apply the correct coordinates for our choice of facade
                    let coordinates = self._getCorrectLatLngFromEvent(e);
                    if (coordinates !== false) {
                        if (coordinates.length > 0) {
                            e.model.floor_id = coordinates[0].floor_id;
                        }
                        e.model.polyline.vertices_json = JSON.stringify(coordinates);
                    }

                    let mapObject = polygonMapObjectGroup.loadMapObject(e.model, null, e.user);
                    polygonMapObjectGroup.setMapObjectVisibility(mapObject, mapObject.shouldBeVisible());
                }
            });
        }

        return shouldHandle;
    }
}
