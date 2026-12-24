import {KillZoneDeletedMessage} from '../../../../message/listen/models/killzone/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';
import type {ModelDeletedPayload} from '../../../../../../types/echo.d.ts';

export class KillZoneDeletedHandler extends ModelDeletedHandler {

    constructor(echo: EchoHandler) {
        super(echo, KillZoneDeletedMessage.getName());
    }

    onReceive(e: ModelDeletedPayload) {
        let shouldHandle = super.onReceive(e);

        console.log(`KillZoneDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {

            let killZoneMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;

            let mapObject = killZoneMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();
                // Detaching the enemies redraws the outline around the kill area that is left
                mapObject.cleanup();

                let killZonePathMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZonePathMapObjectGroup()!;
                killZonePathMapObjectGroup.scheduleFetchAndRefresh(e.context_route_key);

                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
