import {KillZoneChangedMessage} from '../../../../message/listen/models/killzone/changed.js';
import {ModelChangedHandler} from '../modelchangedhandler.js';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelChangedPayload} ModelChangedPayload */

export class KillZoneChangedHandler extends ModelChangedHandler {

    constructor(echo) {
        super(echo, KillZoneChangedMessage.getName());

    }


    /**
     *
     * @param {ModelChangedPayload} e
     * @return boolean
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`KillZoneChangedHandler::onReceive:`, shouldHandle, e);
        if (shouldHandle) {
            let killZoneMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZoneMapObjectGroup();

            // Apply the correct coordinates for our choice of facade
            let coordinates = this._getCorrectLatLngFromEvent(e, false);
            if (coordinates !== false) {
                e.model = $.extend({}, e.model, coordinates);
            }

            let mapObject = killZoneMapObjectGroup.loadMapObject(e.model, null, e.user);
            killZoneMapObjectGroup.setMapObjectVisibility(mapObject, true);

            /** @type {KillZonePathMapObjectGroup} */
            let killZonePathMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZonePathMapObjectGroup();
            killZonePathMapObjectGroup.fetchAndRefresh(e.context_route_key);

            this._showChangedFromEchoNotification(mapObject, e.user);
        }

        return shouldHandle;
    }
}
