import {NUMBER_STYLE_ENEMY_FORCES, NUMBER_STYLE_PERCENTAGE, c} from '../../../../constants.ts';
import {DungeonMap} from '../../../../dungeonmap.ts';
import {MapContextLiveSession} from '../../../../mapcontext/mapcontextlivesession.ts';
import {EditKillZoneEnemySelection} from '../../../../mapstate/enemyselection/editkillzoneenemyselection.ts';
import {EnemySelection} from '../../../../mapstate/enemyselection/enemyselection.ts';
import {SelectKillZoneEnemySelectionOverpull} from '../../../../mapstate/enemyselection/selectkillzoneenemyselectionoverpull.ts';
import {ViewKillZoneEnemySelection} from '../../../../mapstate/enemyselection/viewkillzoneenemyselection.ts';
import {KillZone} from '../../../../models/killzone.ts';
import {LiveSessionEnemy} from '../../../../models/livesessionenemy.ts';
import {getFormattedPercentage, getHandlebarsDefaultVariables, isElementFullyVisible} from '../../../../util.ts';
import {CommonMapsKillZonesSidebar} from '../killzonessidebar.ts';
import {RowElement} from './rowelement.ts';
import type {Enemy} from '../../../../models/enemy.ts';
import type {LiveSessionKillZone} from '../../../../models/livesessionkillzone.ts';
import type PickrModule from '@simonwep/pickr';

/** The enemies of one NPC in a pull, as one line of its enemy list. */
interface PullNpc {
    name: string;
    awakened: boolean;
    inspiring: boolean;
    /** The first of the enemies */
    enemy: Enemy;
    count: number;
    enemy_forces: number;
}

export class RowElementKillZone extends RowElement {

    declare initialized: boolean;
    declare selected: boolean;
    declare killZone: KillZone;
    declare colorPicker: PickrModule | null;

    constructor(killZonesSidebar: CommonMapsKillZonesSidebar, killZone: KillZone) {
        super(killZonesSidebar, killZonesSidebar.options.edit ? 'map_killzonessidebar_killzone_row_edit_template' : 'map_killzonessidebar_killzone_row_view_template');

        console.assert(killZonesSidebar instanceof CommonMapsKillZonesSidebar, 'killZonesSidebar is not a CommonMapsKillZonesSidebar', this);
        console.assert(killZone instanceof KillZone, 'killZone is not a KillZone', this);

        this.initialized = false;
        this.selected = false;
        this.killZone = killZone;
        this.colorPicker = null;

        this.killZone.register(KillZone.SIGNALS.KILLZONE_CHANGED, this, this.updateText.bind(this));
    }

    /**
     * @inheritDoc
     */
    _getTemplateData(): Record<string, any> {
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        return {
            'id': this.killZone.id,
            'color': this.killZone.color, // For viewing
            'has_kill_area': this.killZone.hasKillArea() ? '1' : '0',
            'icon_boss_url': `${this.map.options.assetsBaseUrl}/images/mapicon/raid_marker_skull.png`,
            'icon_modifier_awakened_url': `${this.map.options.assetsBaseUrl}/images/enemymodifiers/awakened.png`,
            'icon_modifier_shrouded_url': `${this.map.options.assetsBaseUrl}/images/enemymodifiers/shrouded.png`,
            'icon_modifier_shrouded_zul_gamux_url': `${this.map.options.assetsBaseUrl}/images/enemymodifiers/shrouded_zul_gamux.png`,
            'icon_modifier_inspiring_url': `${this.map.options.assetsBaseUrl}/images/enemymodifiers/inspiring.png`,
        };
    }

    /**
     * Selects a killzone based on a killzone, instead of a button click.
     * @private
     */
    _selectKillZoneByMapObject(killZone: KillZone) {
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        this._killZoneRowClicked.call($(`#map_killzonessidebar_killzone_${this.killZone.id}.selectable`));
    }

    /**
     * Called when someone clicked on a killzone row and wants to switch selections accordingly
     * @private
     */
    _killZoneRowClicked(this: HTMLElement | JQuery, clickEvent?: JQuery.TriggeredEvent) {
        // this is the element that was clicked, NOT this class

        // If there was an event, prevent clicking the 'expand' button also selecting the kill zone
        if (clickEvent !== null && typeof clickEvent !== 'undefined') {
            let $target = $(clickEvent.target);
            let $parent = $($target.parent());
            if ($target.hasClass('btn') || $target.hasClass('pcr-button') || $parent.is('button')) {
                return;
            }
        }

        let map = getState().getDungeonMap();
        // Get the currently selected killzone ID, if any (so we may deselect it)
        let currentlySelectedKillZoneId = 0;
        let currentMapState = map.getMapState();
        if (currentMapState !== null && currentMapState instanceof EnemySelection) {
            currentlySelectedKillZoneId = currentMapState.getMapObject().id;
        }

        // Get the ID of the killzone that the user wants to select (or deselect)
        let selectedKillZoneId = parseInt($(this).closest('.map_killzonessidebar_killzone').data('id'));
        if (selectedKillZoneId === currentlySelectedKillZoneId) {
            // Selected what was already selected; select nothing instead
            selectedKillZoneId = 0;
        }

        // Find the killzone and if found, switch our map to a selection for that killzone
        let newMapState = null;
        if (selectedKillZoneId > 0) {
            let killZoneMapObjectGroup = map.mapObjectGroupManager.getKillZoneMapObjectGroup()!;

            let killZone = killZoneMapObjectGroup.findMapObjectById(selectedKillZoneId);
            if (killZone !== null) {
                let mapContext = getState().getMapContext();
                if (mapContext instanceof MapContextLiveSession && mapContext.mayMarkOverpulls()) {
                    newMapState = new SelectKillZoneEnemySelectionOverpull(map, killZone);
                } else if (map.options.edit) {
                    newMapState = new EditKillZoneEnemySelection(map, killZone);
                } else {
                    // Just highlight the pull when the user clicked a pull
                    newMapState = new ViewKillZoneEnemySelection(map, killZone);
                }

                // Move the map to the killzone's center location
                map.focusOnKillZone(killZone);
            }
        }

        // Either de-select, or add a new state to the map
        map.setMapState(newMapState);
    }

    /**
     * @inheritDoc
     */
    updateText() {
        super.updateText();
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        let killZoneEnemyForces = this.killZone.getEnemyForces();
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_enemy_forces_container:not(.draggable--original)`).toggle(killZoneEnemyForces > 0);

        if (getState().getKillZonesNumberStyle() === NUMBER_STYLE_PERCENTAGE) {
            let enemyForcesCumulativePercent = getFormattedPercentage(this.killZone.getEnemyForcesCumulative(), this.map.enemyForcesManager.getEnemyForcesRequired());
            let enemyForcesPercent = getFormattedPercentage(killZoneEnemyForces, this.map.enemyForcesManager.getEnemyForcesRequired());

            $(`#map_killzonessidebar_killzone_${this.killZone.id}_enemy_forces_cumulative:not(.draggable--original)`)
                .text(`${enemyForcesCumulativePercent}%`)
                .attr('title', `+${enemyForcesPercent}%`)
                .refreshTooltips();

            // console.warn('refresh tooltips percentage', this.killZone.id);
        } else if (getState().getKillZonesNumberStyle() === NUMBER_STYLE_ENEMY_FORCES) {
            $(`#map_killzonessidebar_killzone_${this.killZone.id}_enemy_forces_cumulative:not(.draggable--original)`)
                .text(`${this.killZone.getEnemyForcesCumulative()}/${this.map.enemyForcesManager.getEnemyForcesRequired()}`)
                .attr('title', `+${killZoneEnemyForces}`)
                .refreshTooltips();

            // console.warn('refresh tooltips enemy forces', this.killZone.id);
        }
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_index:not(.draggable--original)`).text(this.killZone.getIndex());
        // Not by id: while a row is dragged there are two of it, and jQuery finds only the first element with an id
        $(`.map_killzonessidebar_killzone[data-id="${this.killZone.id}"]`).toggleClass('chained', this.killZone.getChainedPreviousKillZone() !== null);

        // Show boss icon or not
        let bossNames: string[] = [];
        let hasAwakened = false, hasInspiring = false, hasShrouded = false,
            hasShroudedZulGamux = false;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let i = 0; i < this.killZone.enemies.length; i++) {
            let enemyId = this.killZone.enemies[i];
            for (let enemyKey in enemyMapObjectGroup.objects) {
                let enemy = enemyMapObjectGroup.objects[enemyKey];
                if (enemy.id === enemyId) {
                    if (enemy.isBossNpc()) {
                        bossNames.push(lang.get(enemy.npc!.name));
                    } else if (!hasAwakened && enemy.isAwakenedNpc()) {
                        hasAwakened = true;
                    } else if (!hasInspiring && enemy.isInspiring()) {
                        hasInspiring = true;
                    } else if (!hasShrouded && enemy.isShrouded()) {
                        hasShrouded = true;
                    } else if (!hasShroudedZulGamux && enemy.isShroudedZulGamux()) {
                        hasShroudedZulGamux = true;
                    }
                    break;
                }
            }
        }

        let hasAnything = bossNames.length > 0 || hasAwakened || hasInspiring || hasShrouded || hasShroudedZulGamux;

        let cumulativeShroudedEnemyStacks = this.killZone.getShroudedEnemyStacksCumulative();
        // Reset any previous states
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_placeholder:not(.draggable--original)`).toggle(!hasAnything);
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_has_boss:not(.draggable--original)`)
            .attr('title', lang.get(`js.kill_zone_has_boss_label`, {bosses: bossNames.join(', ')}))
            .toggle(bossNames.length > 0)
            .refreshTooltips();
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_has_awakened:not(.draggable--original)`).toggle(hasAwakened);
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_has_inspiring:not(.draggable--original)`).toggle(hasInspiring);
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_has_shrouded:not(.draggable--original)`).toggle(hasShrouded)
            .find('.shrouded_stacks').text(cumulativeShroudedEnemyStacks);
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_has_shrouded_zul_gamux:not(.draggable--original)`).toggle(hasShroudedZulGamux)
            .find('.shrouded_stacks').text(cumulativeShroudedEnemyStacks);
        $(`#map_killzonessidebar_killzone_${this.killZone.id}_description:not(.draggable--original)`).html(
            c.map.sanitizeText(this.killZone.description)
        );
        // $(`#map_killzonessidebar_killzone_${this.killZone.id}_grip:not(.draggable--original)`).css('color', this.killZone.color);
        // .css('color', killZone.color).css('text-shadow', `1px 1px #222`);
    }

    /**
     * @inheritDoc
     */
    refresh() {
        super.refresh();
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        this.updateText();

        let isLiveSession = getState().getMapContext() instanceof MapContextLiveSession;

        // Fill the enemy list
        let npcs: PullNpc[] = [];
        let obsoleteNpcs: PullNpc[] = [];
        let overpulledNpcs: PullNpc[] = [];

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        let addEnemyToNpcList = (function (enemyId: number) {
            let enemy = enemyMapObjectGroup.findMapObjectById(enemyId);

            // If enemy found and said enemy has an npc
            if (enemy !== null && enemy.npc !== null) {
                let npcArr;
                // Put the enemy in the correct bucket
                if( enemy instanceof LiveSessionEnemy ) {
                    npcArr = (enemy.getOverpulledKillZoneId() !== null ? overpulledNpcs :
                        (enemy.isObsolete() ? obsoleteNpcs : npcs)
                    );
                } else {
                    npcArr = npcs;
                }
                // If not in our array, add it
                if (!npcArr.hasOwnProperty(enemy.npc.id)) {
                    npcArr[enemy.npc.id] = {
                        name: lang.get(enemy.npc.name),
                        awakened: enemy.isAwakenedNpc(),
                        inspiring: false, // Will be set below
                        enemy: enemy,
                        count: 0,
                        enemy_forces: 0
                    };
                }

                npcArr[enemy.npc.id].count++;
                npcArr[enemy.npc.id].enemy_forces += enemy.getEnemyForces();
                npcArr[enemy.npc.id].inspiring = npcArr[enemy.npc.id].inspiring || enemy.isInspiring();
            }
        }).bind(this);

        // Add both overpulled enemies and regular enemies to their respective lists
        if(isLiveSession) {
            let overpulledEnemies = (this.killZone as LiveSessionKillZone).getOverpulledEnemies();
            for (let i = 0; i < overpulledEnemies.length; i++) {
                addEnemyToNpcList(overpulledEnemies[i]);
            }
        }

        for (let i = 0; i < this.killZone.enemies.length; i++) {
            addEnemyToNpcList(this.killZone.enemies[i]);
        }

        let $enemyList = $(`#map_killzonessidebar_killzone_${this.killZone.id}_enemy_list`);
        $enemyList.children().remove();

        let addNpcToUI = (function (this: RowElementKillZone, index: string, npc: PullNpc) {
            let template = Handlebars.templates['map_killzonessidebar_killzone_row_enemy_template'];

            let data = $.extend({}, getHandlebarsDefaultVariables(), {
                'id': index,
                'pull_color': this.killZone.color,
                'enemy_forces': npc.enemy_forces,
                'enemy_forces_percent': getFormattedPercentage(npc.enemy_forces, this.map.enemyForcesManager.getEnemyForcesRequired()),
                'count': npc.count,
                'name': lang.get(npc.name),
                'awakened': npc.awakened,
                'inspiring': npc.inspiring,
                // Single source of truth for the state icon & color: see LiveSessionEnemy.getPullStateOverlay()
                'state_overlay': npc.enemy.getPullStateOverlay(),
                'boss': npc.enemy.isBossNpc(),
                'dangerous': npc.enemy.npc!.dangerous === 1,
                'enemy_portrait_url': `${this.map.options.assetsBaseUrl}/${npc.enemy.npc!.enemy_portrait_url}`,
            });

            let $enemy = $(template(data));
            $enemyList.append($enemy);
            $enemy.refreshTooltips();
        }).bind(this);

        // Rebuild the npc lists
        for (let index in overpulledNpcs) {
            if (overpulledNpcs.hasOwnProperty(index)) {
                addNpcToUI(index, overpulledNpcs[index]);
            }
        }

        for (let index in obsoleteNpcs) {
            if (obsoleteNpcs.hasOwnProperty(index)) {
                addNpcToUI(index, obsoleteNpcs[index]);
            }
        }

        for (let index in npcs) {
            if (npcs.hasOwnProperty(index)) {
                addNpcToUI(index, npcs[index]);
            }
        }

        // Add spells to the pull if applicable
        let $spellList = $(`#map_killzonessidebar_killzone_${this.killZone.id}_spell_list`);
        $spellList.children().remove();
        let template = Handlebars.templates['map_killzonessidebar_killzone_row_spell_template'];

        for (let index in this.killZone.spells) {
            let spell = this.killZone.spells[index];

            let data = $.extend({}, getHandlebarsDefaultVariables(), spell, {
                'pull_color': this.killZone.color,
            });

            let $spell = $(template(data));
            $spell.refreshTooltips();
            $spellList.append($spell);
        }

        // Toggle the row color based on overpulled or obsolete npcs
        if (getState().getMapContext() instanceof MapContextLiveSession) {
            let $row = $(`#map_killzonessidebar_killzone_${this.killZone.id}`);
            $row.toggleClass('bg-success', overpulledNpcs.length > 0);
            $row.toggleClass('bg-danger', obsoleteNpcs.length > 0);
        }

        this.initialized = true;
    }

    /**
     * @inheritDoc
     **/
    render($targetContainer: JQuery, $after: JQuery | null = null) {
        super.render($targetContainer, $after);
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        let self = this;

        this.$visual!.find('.map_killzonessidebar_killzone_chained').refreshTooltips();

        // Make it interactive
        $(`#map_killzonessidebar_killzone_${self.killZone.id}.selectable`).unbind('click').bind('click', this._killZoneRowClicked);

        if (this.killZonesSidebar.options.edit) {
            $(`#map_killzonessidebar_killzone_${self.killZone.id}_edit`).unbind('click').bind('click', function (clickedEvent) {
                // User wants to edit this pull
                self.killZonesSidebar.pullWorkBench.editPull(self.killZone.id);
            });
        }
    }

    /**
     * Selects the killzone in the sidebar
     */
    select(selected: boolean) {
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        // Deselect if we were selected and shouldn't be
        let classes = 'selected bg-success';
        if (this.selected && !selected) {
            $(`#map_killzonessidebar_killzone_${this.killZone.id}.selected`).removeClass(classes);
        }

        // Select the new one if we should
        if (!this.selected && selected) {
            $(`#map_killzonessidebar_killzone_${this.killZone.id}.selectable`).addClass(classes);

            // Make sure we can see the killzone in the sidebar
            let $killzone = $(`#map_killzonessidebar_killzone_${this.killZone.id}`);
            if ($killzone.length > 0 && !isElementFullyVisible($killzone[0])) {
                $killzone[0].scrollIntoView({behavior: 'smooth'});
            }

            // // If we're editing a pull through the workbench, open this pull instead now
            let pullWorkBench = this.killZonesSidebar.pullWorkBench;
            if (pullWorkBench.isActive()) {
                // Only force a reopen if this pull is already the one open in the workbench -
                // otherwise this is a genuine switch to a different pull, which must still depress
                // the previously open pull's edit-toggle button.
                let forceReopen = pullWorkBench.killZone !== null && pullWorkBench.killZone.id === this.killZone.id;
                pullWorkBench.editPull(this.killZone.id, {forceReopen: forceReopen})
            }
        }

        this.selected = selected;
    }

    /**
     * Gets the kill zone for this enemy.
     */
    getKillZone(): KillZone {
        console.assert(this instanceof RowElementKillZone, 'this is not a RowElementKillZone', this);

        return this.killZone;
    }

    /**
     * @param callback Called once the row has faded out
     */
    remove(callback?: () => void) {
        super.remove();

        let self = this;
        $(`#map_killzonessidebar_killzone_${self.killZone.id}`).fadeOut({
            complete: function () {
                // When done, remove completely
                $(`#map_killzonessidebar_killzone_${self.killZone.id}`).remove();

                // Tell the user what to do next!
                if ($('#killzones_container .selectable').length === 0) {
                    $('#killzones_no_pulls').show();
                }

                if (typeof callback === 'function') {
                    callback();
                }
            }
        });

        // Unset it, ish
        this.colorPicker = null;
        $('#killzones_no_pulls').hide();


        this.killZone.unregister(KillZone.SIGNALS.KILLZONE_CHANGED, this);
        getState().getDungeonMap().unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
    }
}
