import {KillZoneChangedMessage} from '../../../../message/listen/models/killzone/changed.ts';
import {ModelChangedHandler} from '../modelchangedhandler.ts';
import {c} from '../../../../../constants.ts';
import type {EchoMessageUser} from '../../../../../mapobjectgroups/mapobjectgroup.ts';
import type {KillZoneChangedPayload} from '../../../../../../types/echo.d.ts';

export class KillZoneChangedHandler extends ModelChangedHandler {
    /** The changes nobody was told about yet, by the public key of the user who made them */
    declare _unannouncedChanges: Map<string, {user: EchoMessageUser, killZones: Set<KillZone>}>;
    declare _scheduleNotifications: () => void;

    constructor(echo: EchoHandler) {
        super(echo, KillZoneChangedMessage.getName());

        this._unannouncedChanges = new Map();
        this._scheduleNotifications = _.debounce(this._showNotifications.bind(this), c.map.echo.burstWaitMs, {maxWait: c.map.echo.burstMaxWaitMs});
    }

    /**
     * Shows one notification per user, no matter how many pulls that user changed.
     * @private
     */
    _showNotifications() {
        for (let {user, killZones} of this._unannouncedChanges.values()) {
            let [killZone] = killZones;
            if (killZones.size === 1) {
                this._showChangedFromEchoNotification(killZone, user);
            } else {
                this._showEchoNotification('js.echo_pulls_changed_notification', {count: String(killZones.size)}, user);
            }
        }
        this._unannouncedChanges.clear();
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
            killZonePathMapObjectGroup.scheduleFetchAndRefresh(e.context_route_key);

            let changes = this._unannouncedChanges.get(e.user.public_key) ?? {user: e.user, killZones: new Set()};
            changes.killZones.add(mapObject);
            this._unannouncedChanges.set(e.user.public_key, changes);
            this._scheduleNotifications();
        }

        return shouldHandle;
    }
}
