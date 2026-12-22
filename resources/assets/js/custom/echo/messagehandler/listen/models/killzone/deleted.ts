import {KillZoneDeletedMessage} from '../../../../message/listen/models/killzone/deleted.ts';
import {ModelDeletedHandler} from '../modeldeletedhandler.ts';

/** @typedef {import('../../../../../../types/echo.d.ts').ModelDeletedPayload} ModelDeletedPayload */

export class KillZoneDeletedHandler extends ModelDeletedHandler {

    constructor(echo) {
        super(echo, KillZoneDeletedMessage.getName());
    }

    /**
     *
     * @param {ModelDeletedPayload} e
     */
    onReceive(e) {
        let shouldHandle = super.onReceive(e);

        console.log(`KillZoneDeletedHandler::onReceive: ${e.model_id} ${e.model_class}`);

        if (shouldHandle) {

            let killZoneMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZoneMapObjectGroup();

            let mapObject = killZoneMapObjectGroup.findMapObjectById(e.model_id);
            if (mapObject !== null) {
                mapObject.localDelete();

                /** @type {KillZonePathMapObjectGroup} */
                let killZonePathMapObjectGroup = this.echo.map.mapObjectGroupManager.getKillZonePathMapObjectGroup();
                killZonePathMapObjectGroup.fetchAndRefresh(e.context_route_key);

                this._showDeletedFromEcho(mapObject, e.user);
            }
        }

        return shouldHandle;
    }
}
