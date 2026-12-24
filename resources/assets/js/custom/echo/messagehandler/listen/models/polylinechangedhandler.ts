import {ModelChangedHandler} from './modelchangedhandler.ts';
import type {PolylineMapObjectGroup} from '../../../../mapobjectgroups/polylinemapobjectgroup.ts';
import type {PolylineChangedPayload} from '../../../../../types/echo.d.ts';

/**
 * Loads a line another user drew or changed. The broadcast carries no coordinates: a line can have enough vertices to
 * exceed Reverb's message size cap, so they are fetched from the server.
 */
export abstract class PolylineChangedHandler<T extends Polyline = Polyline> extends ModelChangedHandler {

    // Answers may arrive out of order: only the request with the latest id of its model may be applied
    declare _latestRequestIdByModelId: Record<number, number>;

    protected constructor(echo: EchoHandler, message: string) {
        super(echo, message);

        this._latestRequestIdByModelId = {};
    }

    /**
     * The name of the model in its ajax URL.
     */
    abstract _getModelName(): string;

    abstract _getMapObjectGroup(): PolylineMapObjectGroup<T>;

    /**
     * Ignores the answer of any request for this model that is still in flight.
     */
    invalidateRequests(modelId: number): void {
        this._latestRequestIdByModelId[modelId] = (this._latestRequestIdByModelId[modelId] || 0) + 1;
    }

    onReceive(e: PolylineChangedPayload): boolean {
        let shouldHandle = super.onReceive(e);

        console.log(`PolylineChangedHandler::onReceive: ${this._getModelName()}`, shouldHandle, e);
        if (shouldHandle) {
            let mapObjectGroup = this._getMapObjectGroup();

            this.invalidateRequests(e.model.id);
            let requestId = this._latestRequestIdByModelId[e.model.id];

            $.ajax({
                type: 'GET',
                url: `/ajax/${getState().getMapContext().getPublicKey()}/${this._getModelName()}/${e.model.id}`,
                dataType: 'json',
                success: (json) => {
                    // A newer changed or deleted event for this model arrived while this request was in flight
                    if (this._latestRequestIdByModelId[e.model.id] !== requestId) {
                        return;
                    }

                    e.model_data = json.model_data;

                    // Apply the correct coordinates for our choice of facade
                    let coordinates = this._getCorrectLatLngFromEvent(e);
                    if (coordinates !== false) {
                        if (coordinates.length > 0) {
                            e.model.floor_id = coordinates[0].floor_id;
                        }
                        e.model.polyline.vertices_json = JSON.stringify(coordinates);
                    }

                    let mapObject = mapObjectGroup.loadMapObject(e.model, null, e.user);
                    mapObjectGroup.setMapObjectVisibility(mapObject, mapObject.shouldBeVisible());
                }
            });
        }

        return shouldHandle;
    }
}
