import {DUNGEON_THE_NEXUS} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {EchoControls} from '../mapcontrols/echocontrols.ts';
import {FactionDisplayControls} from '../mapcontrols/factiondisplaycontrols.ts';
import {AdminDrawControls} from './admindrawcontrols.ts';
import {AdminEnemyMultiEdit} from './adminenemymultiedit.ts';
import {AdminPanelControls} from './adminpanelcontrols.ts';
import {EnemyAttaching} from './enemyattaching.ts';
import type {DungeonMapOptions} from '../dungeonmap.ts';
import type {MapControl} from '../mapcontrols/mapcontrol.ts';
import type {AdminEnemy} from './adminenemy.ts';

export class AdminDungeonMap extends DungeonMap {

    declare currentMDTEnemyMappingEnemy: AdminEnemy | null;
    declare enemyAttaching: EnemyAttaching | undefined;
    declare enemyMultiEdit: AdminEnemyMultiEdit | undefined;

    constructor(mapid: string, options: DungeonMapOptions) {
        super(mapid, options);
        this.currentMDTEnemyMappingEnemy = null;
    }

    /**
     * Create instances of all controls that will be added to the map (UI on the map itself)
     * @protected
     */
    _getMapControls(editableLayers: L.FeatureGroup): MapControl[] {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);
        let result: MapControl[] = [];

        if (getState().getMapContext().getDungeon().key === DUNGEON_THE_NEXUS) {
            result.push(new FactionDisplayControls(this));
        }

        if (!this.options.readonly) {
            result.push(new AdminDrawControls(this, editableLayers));
        }
        // result.push(new EnemyVisualControls(this));
        result.push(new AdminPanelControls(this));

        if (getState().isEchoEnabled()) {
            result.push(new EchoControls(this));
        }

        return result;
    }

    /**
     * Forwards its arguments rather than swallowing them: DungeonMap.refreshLeafletMap() defaults
     * clearMapState to true, so dropping them here cleared the map state on every floor switch - the
     * floor change handler deliberately passes false so that a selection survives switching floors,
     * which is the only way to build a cross-floor enemy forces checkpoint.
     */
    refreshLeafletMap(clearMapState: boolean = true, center: L.LatLngExpression | null = null, zoom: number | null = null): void {
        super.refreshLeafletMap(clearMapState, center, zoom);

        this.enemyAttaching?.cleanup();
        this.enemyAttaching = new EnemyAttaching(this);

        // The floor's enemies are replaced, so a selection made on the previous floor is gone
        this.enemyMultiEdit?.cleanup();
        this.enemyMultiEdit = new AdminEnemyMultiEdit(this);
    }

    /**
     * There's no sandbox mode for admins, they just know.
     */
    isSandboxModeEnabled(): boolean {
        return false;
    }
}
