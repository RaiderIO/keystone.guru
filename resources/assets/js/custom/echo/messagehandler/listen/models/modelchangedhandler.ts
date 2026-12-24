import {BaseModelHandler} from './basemodelhandler.ts';
import {MAP_FACADE_STYLE_FACADE} from '../../../../constants.ts';
import type {EchoMessageUser} from '../../../../mapobjectgroups/mapobjectgroup.ts';
import type {MessageCoordinates} from '../../../../../types/echo.d.ts';

export class ModelChangedHandler extends BaseModelHandler {
    // /**
    //  * Checks if a received _changed_ event is applicable to this map object group.
    //  *
    //  * @param {Object} e
    //  * @returns {boolean}
    //  * @private
    //  */
    // _shouldHandleChangedEchoEvent(e) {
    //     console.assert(this instanceof ModelChangedHandler, 'this is not a ModelChangedHandler', this);
    //     console.assert(typeof e.model !== 'undefined', 'model was not defined in received event!', this, e);
    //     console.assert(typeof e.model.floor_id !== 'undefined', 'model.floor_id was not defined in received event!', this, e);
    //
    //     // floor -1 means it's omnipresent (such as killzones)
    //     let result = this._shouldHandleEchoEvent(e);
    //
    //     return result;

    // let state = getState();
    // let currentFloorId = state.getCurrentFloor().id;
    //
    // if (typeof e.model.model_data !== 'undefined' && typeof e.model.model_data.coordinates !== 'undefined') {
    //     result = result && (
    //         // Use facade?
    //         state.isCurrentDungeonFacadeEnabled() ?
    //             //
    //             e.model.model_data.coordinates.facade.floor_id === currentFloorId :
    //             e.model.model_data.coordinates.split_floors.floor_id === currentFloorId
    //     )
    // } else {
    //     result = result && (e.model.floor_id === currentFloorId || e.model.floor_id === -1);
    // }
    //
    // return result;
    // }

    /**
     * @template T
     * @protected
     */
    _getCorrectLatLngFromEvent<T>(e: {model_data?: {coordinates?: MessageCoordinates<T>}}, expectsCoordinates: boolean = true): T | false {
        console.assert(this instanceof ModelChangedHandler, 'this is not a ModelChangedHandler', this);

        let result: T | false;

        if (typeof e.model_data !== 'undefined' && typeof e.model_data.coordinates !== 'undefined') {
            let coordinates = e.model_data.coordinates;
            let state = getState();

            if (state.isCurrentDungeonFacadeEnabled() && state.getMapFacadeStyle() === MAP_FACADE_STYLE_FACADE) {
                result = coordinates.facade;
            } else {
                result = coordinates.split_floors;
            }
        } else {
            if (expectsCoordinates) {
                console.error('No coordinates found in changed event!', e);
            }
            result = false;
        }

        return result;
    }

    /**
     *
     * @protected
     */
    _showChangedFromEchoNotification(localMapObject: MapObject, user: EchoMessageUser) {
        console.assert(this instanceof ModelChangedHandler, 'this is not a ModelChangedHandler', this);

        this._showEchoNotification('js.echo_object_changed_notification', {object: localMapObject.toString()}, user);
    }

    /**
     * @param replacements The placeholders of the text, except for the user
     * @protected
     */
    _showEchoNotification(langKey: string, replacements: Record<string, string>, user: EchoMessageUser) {
        console.assert(this instanceof ModelChangedHandler, 'this is not a ModelChangedHandler', this);

        let state = getState();
        if (state.isEchoEnabled() && state.getUser().public_key !== user.public_key && user.name !== null) {
            // The notification renders as HTML, and the values can hold another user's text
            let escaped = Object.entries({...replacements, user: user.name}).map(([name, value]) => [name, Handlebars.escapeExpression(value)]);
            showInfoNotification(lang.get(langKey, Object.fromEntries(escaped)));
        }
    }
}
