import {KillZoneChangedMessage} from '../../../../message/listen/models/killzone/changed.ts';
import {ModelChangedHandler} from '../modelchangedhandler.ts';
import type {KillZoneChangedPayload} from '../../../../../../types/echo.d.ts';

export class KillZoneChangedHandler extends ModelChangedHandler {

    constructor(echo: EchoHandler) {
        super(echo, KillZoneChangedMessage.getName());

    }


    onReceive(e: KillZoneChangedPayload): boolean {
        let shouldHandle = super.onReceive(e);

        console.log(`KillZoneChangedHandler::onReceive:`, shouldHandle, e);
        if (shouldHandle) {
            let killZoneMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;

            // Apply the correct coordinates for our choice of facade
            let coordinates = this._getCorrectLatLngFromEvent(e, false);
            if (coordinates !== false) {
                e.model = $.extend({}, e.model, coordinates);
            }

            let mapObject = killZoneMapObjectGroup.loadMapObject({...e.model, order_revision: e.order_revision}, null, e.user);
            killZoneMapObjectGroup.setMapObjectVisibility(mapObject, true);

            let killZonePathMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZonePathMapObjectGroup()!;
            killZonePathMapObjectGroup.fetchAndRefresh(e.context_route_key);

            this._showChangedFromEchoNotification(mapObject, e.user);
        }

        return shouldHandle;
    }
}
