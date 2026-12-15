import {DUNGEON_THE_NEXUS} from '../constants.js';
import {DungeonMap} from '../dungeonmap.js';
import {EchoControls} from '../mapcontrols/echocontrols.js';
import {FactionDisplayControls} from '../mapcontrols/factiondisplaycontrols.js';
import {AdminDrawControls} from './admindrawcontrols.js';
import {AdminEnemyMultiEdit} from './adminenemymultiedit.js';
import {AdminPanelControls} from './adminpanelcontrols.js';
import {EnemyAttaching} from './enemyattaching.js';

/** @typedef {import('../../types/mapping.d.ts').Dungeon} Dungeon */

export class AdminDungeonMap extends DungeonMap {

    constructor(mapid, options) {
        super(mapid, options);
        this.currentMDTEnemyMappingEnemy = null;
    }

    /**
     * Create instances of all controls that will be added to the map (UI on the map itself)
     * @param editableLayers
     * @returns {*[]}
     * @protected
     */
    _getMapControls(editableLayers) {
        console.assert(this instanceof DungeonMap, 'this is not a DungeonMap', this);
        let result = [];

        if (/** @type {Dungeon} */ (getState().getMapContext().getDungeon()).key === DUNGEON_THE_NEXUS) {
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
    refreshLeafletMap(clearMapState = true, center = null, zoom = null) {
        super.refreshLeafletMap(clearMapState, center, zoom);

        this.enemyAttaching = new EnemyAttaching(this);

        // The floor's enemies are replaced, so a selection made on the previous floor is gone
        this.enemyMultiEdit?.cleanup();
        this.enemyMultiEdit = new AdminEnemyMultiEdit(this);
    }

    /**
     * There's no sandbox mode for admins, they just know.
     * @returns {boolean}
     */
    isSandboxModeEnabled() {
        return false;
    }
}
