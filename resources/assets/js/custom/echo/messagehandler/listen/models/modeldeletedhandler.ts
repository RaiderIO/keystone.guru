import {BaseModelHandler} from './basemodelhandler.ts';
import type {EchoMessageUser} from '../../../../mapobjectgroups/mapobjectgroup.ts';
import type {ModelDeletedPayload} from '../../../../../types/echo.d.ts';

export class ModelDeletedHandler extends BaseModelHandler {

    /**
     * Checks if a received _deleted_ event is applicable to this map object group.
     *
     * @private
     */
    _shouldHandleDeletedEchoEvent(e: ModelDeletedPayload): boolean {
        console.assert(this instanceof ModelDeletedHandler, 'this is not a ModelDeletedHandler', this);
        console.assert(typeof e.model_id !== 'undefined', 'model_id was not defined in received event!', this, e);

        return this._shouldHandleEchoEvent(e);
    }

    /**
     *
     * @protected
     */
    _showDeletedFromEcho(localMapObject: MapObject, user: EchoMessageUser) {
        console.assert(this instanceof ModelDeletedHandler, 'this is not a ModelDeletedHandler', this);

        let state = getState();
        if (state.isEchoEnabled() && state.getUser().public_key !== user.public_key && user.name !== null) {
            // The notification renders as HTML, and both values can hold another user's text
            showInfoNotification(lang.get('js.echo_object_deleted_notification', {
                object: Handlebars.escapeExpression(localMapObject.toString()),
                user: Handlebars.escapeExpression(user.name)
            }));
        }
    }

    onReceive(e: ModelDeletedPayload): boolean {
        super.onReceive(e);

        return this._shouldHandleDeletedEchoEvent(e);
    }
}
