import {ModelDeletedHandler} from './modeldeletedhandler.ts';
import type {PolylineChangedHandler} from './polylinechangedhandler.ts';
import type {ModelDeletedPayload} from '../../../../../types/echo.d.ts';

export abstract class PolylineDeletedHandler<T extends Polyline = Polyline> extends ModelDeletedHandler {

    declare _changedHandler: PolylineChangedHandler<T>;

    protected constructor(echo: EchoHandler, message: string, changedHandler: PolylineChangedHandler<T>) {
        super(echo, message);

        this._changedHandler = changedHandler;
    }

    onReceive(e: ModelDeletedPayload): boolean {
        let shouldHandle = super.onReceive(e);

        console.log(`PolylineDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        // Also for our own deletes: the coordinates of another user's change may still be on their way
        this._changedHandler.invalidateRequests(e.model_id);

        if (shouldHandle) {
            let mapObject = this._changedHandler._getMapObjectGroup().findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
