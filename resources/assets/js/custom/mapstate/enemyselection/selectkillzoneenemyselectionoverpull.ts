import {ajaxRequest} from '../../ajaxrequest.ts';
import {Enemy} from '../../models/enemy.ts';
import {KillZone, LeafletKillZoneIconEditMode} from '../../models/killzone.ts';
import {LiveSessionEnemy} from '../../models/livesessionenemy.ts';
import {getHandlebarsDefaultVariables} from '../../util.ts';
import {EnemySelection} from './enemyselection.ts';

/**
 * Lets a user who may mark overpulls in the live session mark enemies outside of any pull as overpulled in the
 * selected pull, or un-mark them, one pack per click. The picks are saved when the selection stops; the state
 * broadcast that follows brings every viewer, this one included, in line with the server.
 *
 * @deprecated Overpulls are detected from the combat log by LiveSessionOverpullDetectionService on the server.
 */
export class SelectKillZoneEnemySelectionOverpull extends EnemySelection<KillZone> {

    declare currentSnackbarId: string | null;
    declare isOverpulledByEnemyId: Map<number, boolean>;

    constructor(map: DungeonMap, sourceMapObject: KillZone, previousKillZoneEnemySelection: MapState | null = null) {
        super(map, sourceMapObject);

        this.currentSnackbarId = null;

        /** Whether each enemy the user toggled should end up overpulled */
        this.isOverpulledByEnemyId = new Map();
    }

    getName() {
        return 'SelectKillZoneEnemySelectionOverpull';
    }

    /**
     * Filters an enemy if it should be selectable or not.
     * @param source MapObject
     * @param enemyCandidate Enemy
     * @protected
     */
    _filter(source: KillZone, enemyCandidate: Enemy): boolean {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);
        console.assert(source instanceof KillZone, 'source is not a KillZone', source);
        console.assert(enemyCandidate instanceof Enemy, 'enemyCandidate is not an Enemy', enemyCandidate);

        return enemyCandidate.getKillZone() === null;
    }

    /**
     * The way the icon looks when an enemy may be selected.
     * @protected
     */
    _getLayerIcon() {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);
        return LeafletKillZoneIconEditMode;
    }

    start() {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        super.start();

        let self = this;

        let template = Handlebars.templates['map_controls_snackbar_overpull_start_template'];

        this.currentSnackbarId = getState().addSnackbar(
            template($.extend({}, getHandlebarsDefaultVariables())), {
                onDomAdded: function () {
                    $('#overpull_selection_finished').on('click', function () {
                        // Trigger a stop
                        self.map.setMapState(null);
                    });
                }
            }
        );

        this.register(EnemySelection.SIGNALS.ENEMYSELECTION_ENEMYSELECTED, this, function (enemySelectedEvent) {
            let packEnemies = enemySelectedEvent.data.enemy.getPackBuddies();
            packEnemies.push(enemySelectedEvent.data.enemy);

            for (let i = 0; i < packEnemies.length; i++) {
                self.toggleOverpulled(packEnemies[i]);
            }
        });
    }

    toggleOverpulled(enemy: LiveSessionEnemy) {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        let isOverpulled = enemy.getOverpulledKillZoneId() === null;
        this.isOverpulledByEnemyId.set(enemy.id, isOverpulled);

        if (isOverpulled) {
            (this.sourceMapObject as LiveSessionKillZone).addOverpulledEnemy(enemy);
            enemy.setOverpulledKillZoneId(this.sourceMapObject.id);
        } else {
            enemy.setOverpulledKillZoneId(null);
        }
    }

    hasChanges(): boolean {
        return this.isOverpulledByEnemyId.size > 0;
    }

    stop() {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        super.stop();

        this._saveOverpulledEnemies();

        this.cleanup();
    }

    cleanup() {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        super.cleanup();

        if (this.currentSnackbarId !== null) {
            getState().removeSnackbar(this.currentSnackbarId);
            this.currentSnackbarId = null;
        }
    }

    /**
     * @private
     */
    _saveOverpulledEnemies() {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        let self = this;

        let mapContext = getState().getMapContext() as MapContextLiveSession;

        let deletedIds: number[] = [];
        let addedIds: number[] = [];

        for (let [enemyId, isOverpulled] of this.isOverpulledByEnemyId) {
            (isOverpulled ? addedIds : deletedIds).push(enemyId);
        }

        // Prevent having these two requests running at the same time and causing race conditions and wrong results
        if (deletedIds.length > 0) {
            ajaxRequest<{obsolete_enemy_ids: number[]} | undefined>({
                type: 'DELETE',
                url: `/ajax/${mapContext.getPublicKey()}/live/${mapContext.getLiveSessionPublicKey()}/overpulledenemy`,
                dataType: 'json',
                data: {
                    kill_zone_id: this.sourceMapObject.id,
                    enemy_ids: deletedIds,
                    no_result: addedIds.length > 0 ? 1 : 0
                },
                success: function (json) {
                    // Obsolete enemies will be added when the overpulled enemies are pushed instead
                    if (addedIds.length > 0) {
                        self._addNewOverpulledEnemies(addedIds);
                    } else {
                        self._applyObsoleteEnemies(json);
                    }
                },
                error: this._revertToLiveSessionState.bind(this)
            });
        } else if (addedIds.length > 0) {
            this._addNewOverpulledEnemies(addedIds);
        }
    }

    /**
     *
     * @private
     */
    _addNewOverpulledEnemies(enemyIds: number[]) {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        let mapContext = getState().getMapContext() as MapContextLiveSession;

        ajaxRequest<{obsolete_enemy_ids: number[]} | undefined>({
            type: 'POST',
            url: `/ajax/${mapContext.getPublicKey()}/live/${mapContext.getLiveSessionPublicKey()}/overpulledenemy`,
            dataType: 'json',
            data: {
                kill_zone_id: this.sourceMapObject.id,
                enemy_ids: enemyIds
            },
            success: this._applyObsoleteEnemies.bind(this),
            error: this._revertToLiveSessionState.bind(this)
        });
    }

    /**
     * The picks were not saved, so show the live session as the server last described it.
     * @private
     */
    _revertToLiveSessionState() {
        let liveSessionStateManager = this.map.liveSessionStateManager ?? null;
        if (liveSessionStateManager !== null) {
            liveSessionStateManager.applyCurrentState();
        }
    }

    /**
     * Shows the route correction right away; the state broadcast confirms it moments later, or carries it when
     * this response is lost.
     *
     * @private
     */
    _applyObsoleteEnemies(json: {obsolete_enemy_ids: number[]} | undefined) {
        console.assert(this instanceof SelectKillZoneEnemySelectionOverpull, 'this is not a SelectKillZoneEnemySelectionOverpull', this);

        if (!json || !Array.isArray(json.obsolete_enemy_ids)) {
            return;
        }

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let key in enemyMapObjectGroup.objects) {
            let enemy = enemyMapObjectGroup.objects[key];

            if (enemy instanceof LiveSessionEnemy) {
                enemy.setObsolete(json.obsolete_enemy_ids.includes(enemy.id));
            }
        }
    }

    static isEnemySelectable(enemy: Enemy): boolean {
        // If it's looks stupid and it works it's not stupid
        let source = new KillZone(getState().getDungeonMap(), null);
        let result = (new SelectKillZoneEnemySelectionOverpull(getState().getDungeonMap(), source))._filter(source, enemy);
        source.cleanup();
        return result;
    }
}
