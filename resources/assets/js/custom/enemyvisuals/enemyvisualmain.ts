import {AFFIX_SHROUDED, NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS, c} from '../constants.ts';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.ts';
import {Enemy} from '../models/enemy.ts';
import {EnemyPatrol} from '../models/enemypatrol.ts';
import {getHandlebarsDefaultVariables} from '../util.ts';
import {EnemyVisualIcon} from './enemyvisualicon.ts';
import type {EnemyVisual} from './enemyvisual.ts';
import type {EnemyVisualCanvasContent} from './enemyvisualicon.ts';

export interface EnemyVisualSize {
    /** Whole pixels */
    iconSize: [number, number];
}

export interface EnemyVisualMainTemplateData {
    id: number;
    main_visual_outer_classes: string;
    main_visual_inner_classes: string;
    main_visual_inner_style: string;
    selection_classes: string[];
    /** The markup inside the inner circle, for visuals that show more than an icon */
    main_visual_html?: string;
}

export class EnemyVisualMain extends EnemyVisualIcon {
    declare _sizeCache: EnemyVisualSize[];

    constructor(enemyvisual: EnemyVisual) {
        super(enemyvisual);

        let self = this;

        // Listen to changes in the NPC to update the icon and re-draw the visual
        this.enemyvisual.enemy.register(Enemy.SIGNALS.ENEMY_SET_NPC, this, function () {
            // getSize()'s cache is keyed on zoom level only, so a cached size from before this
            // NPC change (different health/classification) would otherwise be served as-is.
            self._sizeCache = [];
            self._refreshNpc();
        });
        this._sizeCache = [];
    }

    _getTemplateData(width?: number, height?: number, margin?: number): EnemyVisualMainTemplateData {
        let data = super._getTemplateData(width, height, margin);

        let mainVisualOuterClasses: string[] = [];
        let mainVisualInnerClasses = ['enemy_icon', this.iconName];
        let mainVisualInnerStyle: string[] = [];

        // Handle Teeming display
        let npc = this.enemyvisual.enemy.npc;
        if (npc !== null) {
            let state = getState();
            let mapContext = state.getMapContext();
            if (state.hasEnemyAggressivenessBorder()) {
                mainVisualOuterClasses.push(npc.aggressiveness);
            }

            let alwaysHasDangerousBorder = this.enemyvisual.enemy.isBossNpc() || this.enemyvisual.enemy.isRareNpc();
            if ((state.hasEnemyDangerousBorder() || alwaysHasDangerousBorder) && (npc.dangerous || this.enemyvisual.enemy.isImportant())) {
                mainVisualInnerClasses.push('dangerous');
                if (this.enemyvisual.enemy.isRareNpc()) {
                    mainVisualInnerClasses.push('rare');
                }
            } else if (this.enemyvisual.enemy.isAwakenedNpc()) {
                mainVisualInnerClasses.push('awakened');
            } else if (this.enemyvisual.enemy.enemy_patrol_id !== null) {
                mainVisualInnerClasses.push('patrol');
                if (this.enemyvisual.enemy.enemyPatrol instanceof EnemyPatrol) {
                    mainVisualInnerStyle.push(`border-color: ${this.enemyvisual.enemy.enemyPatrol.polyline.color};`)
                }
            }

            if (this.isSpeedrunRequiredNpc()) {
                mainVisualInnerClasses.push('required_npc');
            }

            let hasShroudedAffix = mapContext.hasAffix(AFFIX_SHROUDED);
            if (this.enemyvisual.enemy.isShrouded() && hasShroudedAffix) {
                mainVisualInnerClasses.push('shrouded');
            } else if (this.enemyvisual.enemy.isShroudedZulGamux() && hasShroudedAffix) {
                mainVisualInnerClasses.push('shrouded_zul_gamux');
            } else if (this.enemyvisual.enemy.isNotShrouded() && state.isMapAdmin()) {
                mainVisualInnerClasses.push('no_shrouded');
            } else if (this.enemyvisual.enemy.isInspiring()) {
                mainVisualInnerClasses.push('inspiring');
            } else if (this.enemyvisual.enemy.isEncrypted()) {
                mainVisualInnerClasses.push('encrypted');
            } else if (this.enemyvisual.enemy.isTormented()) {
                mainVisualInnerClasses.push('tormented');
            } else if (this.enemyvisual.enemy.isRequiresActivation()) {
                mainVisualInnerClasses.push('requires_activation');
            }
        }

        // Any additional classes to add for when the enemy is selectable
        // let selectionClasses = [];
        // if (this.enemyvisual.enemy.isSelectable()) {
        //     selectionClasses.push('selected_enemy_icon');
        // }

        return $.extend(data, {
            // Set the main icon
            main_visual_outer_classes: mainVisualOuterClasses.join(' '),
            main_visual_inner_classes: mainVisualInnerClasses.join(' '),
            main_visual_inner_style: mainVisualInnerStyle.join(' '),
            selection_classes: [] // selectionClasses.join(' ')
        });
    }

    /**
     * Whether this enemy's NPC is required for the dungeon's speedrun.
     */
    isSpeedrunRequiredNpc(): boolean {
        if (this.enemyvisual.enemy.npc === null || !this.enemyvisual.enemy.npc_id) {
            return false;
        }

        let mapContext = getState().getMapContext();
        if (!(mapContext instanceof MapContextDungeonRoute) || mapContext.getDungeonDifficulty() === null) {
            return false;
        }

        let requiredNpcs = mapContext.getDungeonSpeedrunRequiredNpcs(mapContext.getDungeonDifficulty());

        for (let index in requiredNpcs) {
            let requiredNpc = requiredNpcs[index];
            if (requiredNpc.dungeon_speedrun_required_npc_npcs
                .map((e: {npc_id: number}) => e.npc_id)
                .includes(this.enemyvisual.enemy.npc_id)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Must be overridden by implementing classes
     * @protected
     */
    _refreshNpc() {

    }

    /**
     * Fills the inner circle with the portrait of the enemy's NPC, or with the enemy's state overlay when it has one.
     * @protected
     */
    _addPortraitTemplateData(data: EnemyVisualMainTemplateData): EnemyVisualMainTemplateData {
        data.main_visual_outer_classes += ' enemy_icon_npc_enemy_portrait text-white text-center';

        let enemy = this.enemyvisual.enemy;
        let overlay = enemy.getStateOverlay();
        let template = Handlebars.templates['map_enemy_visual_enemy_portrait_template'];

        let mainVisualData = $.extend({}, getHandlebarsDefaultVariables(), {
            id: enemy.id,
            // Hide the portrait when an overlay is active
            enemy_portrait_url: overlay !== null ? null : this._getPortraitUrl(),
            // Expensive calculation - only do it when we're going to use it
            width: overlay !== null ? this._getTextWidth(3) : 0,
            state_icon: overlay !== null ? overlay.iconClass : null,
            state_color: overlay !== null ? overlay.colorClass : null,
        });

        data.main_visual_html = template(mainVisualData);

        return data;
    }

    /**
     * The canvas counterpart of _addPortraitTemplateData().
     * @protected
     */
    _getPortraitCanvasContent(): EnemyVisualCanvasContent {
        let overlay = this.enemyvisual.enemy.getStateOverlay();

        return {
            classes: 'enemy_icon_npc_enemy_portrait_inner',
            imageUrl: overlay !== null ? null : this._getPortraitUrl(),
            text: overlay === null ? null : {
                value: null,
                classes: `enemy_state ${overlay.colorClass} fa ${overlay.iconClass}`,
                fontSize: this._getTextWidth(3),
            },
        };
    }

    /**
     * @private
     */
    _getPortraitUrl(): string {
        let npc = this.enemyvisual.enemy.npc;
        let assetsBaseUrl = this.enemyvisual.map.options.assetsBaseUrl;

        return npc === null ?
            `${assetsBaseUrl}/images/enemyportraits/unknown.png` :
            `${assetsBaseUrl}/${npc.enemy_portrait_url}`;
    }

    /**
     * @protected
     */
    _getTextWidth(textLength: number = 1): number {
        let size = this.enemyvisual.mainVisual!.getSize();
        let width = size.iconSize[0];

        width -= c.map.enemy.calculateMargin(width);

        // More characters to display..
        if (textLength >= 4) {
            width -= 22;
        } else if (textLength === 3) {
            width -= 17;
        } else if (textLength === 2) {
            width -= 14;
        } else {
            width -= 10;
        }

        // State overlay icons require additional addition to keep them looking nice
        let stateOverlay = this.enemyvisual.enemy.getStateOverlay();
        if (stateOverlay !== null) {
            width += 4;
        }

        // Dangerous = less space
        if ((this.enemyvisual.enemy.npc !== null && this.enemyvisual.enemy.npc.dangerous) || this.enemyvisual.enemy.isImportant() || this.enemyvisual.enemy.enemy_patrol_id !== null) {
            width -= 2;

            // State overlay icons require additional subtraction to keep them looking nice
            if (stateOverlay !== null) {
                width -= 1;
            }
        }


        // Inverse zoom
        width += (c.map.leafletSettings.maxZoom - getState().getMapZoomLevel());

        return width;
    }

    getSize(): EnemyVisualSize {
        console.assert(this instanceof EnemyVisualMain, 'this is not an EnemyVisualMain!', this);

        let state = getState();
        // zoomSnap: 0 lets the map land on fractional zoom levels (mouse-wheel zooming), so the
        // key must be quantized - otherwise every distinct fractional zoom is a fresh cache entry
        // that's written once and never hit again, and the cache grows unbounded. Rounding the
        // offset itself (rather than the zoom level first) keeps the existing 1px granularity.
        let zoomLevelOffset = Math.round(state.getMapZoomLevel() * 2);

        // Don't do expensive calculations if we don't need to
        if (this._sizeCache.hasOwnProperty(zoomLevelOffset)) {
            return this._sizeCache[zoomLevelOffset];
        }

        let mapContext = state.getMapContext();
        let health = this.enemyvisual.enemy.npc === null ?
            0 :
            mapContext.getNpcHealth(this.enemyvisual.enemy.npc);
        if (this.enemyvisual.enemy.npc === null) {
            if (!state.isMapAdmin()) {
                console.warn('Enemy has no NPC!', this.enemyvisual.enemy);
            }
        } else {
            // Special catch for all dungeon enemies
            if (this.enemyvisual.enemy.npc.dungeon_id === -1) {
                health = (mapContext.getNpcsMinHealth() + mapContext.getNpcsMaxHealth()) / 2;
            }
        }
        let calculatedSize = c.map.enemy.calculateSize(
            health,
            mapContext.getNpcsMinHealth(),
            mapContext.getNpcsMaxHealth()
        );

        // Smaller MDT icons to make it easier to link them
        if (this.enemyvisual.enemy.is_mdt) {
            calculatedSize *= c.map.enemy.mdt_size_factor;
        }

        // If boss, grow
        if (this.enemyvisual.enemy.npc !== null && [NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS].includes(this.enemyvisual.enemy.npc.classification_id)) {
            calculatedSize *= c.map.enemy.boss_size_factor;
        }


        // Whole pixels only: the canvas renderer caches each enemy's image per integer size, and a
        // fractional size would make that cache as unbounded as this one would be unquantised.
        let quantisedSize = Math.max(1, Math.round(calculatedSize + zoomLevelOffset));
        this._sizeCache[zoomLevelOffset] = {
            iconSize: [quantisedSize, quantisedSize]
        };
        return this.getSize();
    }

    getName(): string {
        return 'EnemyVisualName';
    }

    cleanup() {
        super.cleanup();
        console.assert(this instanceof EnemyVisualMain, 'this is not an EnemyVisualMain!', this);

        this.enemyvisual.enemy.unregister(Enemy.SIGNALS.ENEMY_SET_NPC, this);
    }
}
