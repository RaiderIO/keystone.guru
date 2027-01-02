import {AFFIX_AWAKENED, AFFIX_BEGUILING, AFFIX_BOLSTERING, AFFIX_ENCRYPTED, AFFIX_FORTIFIED, AFFIX_INSPIRING, AFFIX_SHROUDED, AFFIX_TORMENTED, AFFIX_TYRANNICAL, AFFIX_XALATATHS_GUILE, DUNGEON_DIFFICULTIES, ENEMY_SEASONAL_TYPE_AWAKENED, ENEMY_SEASONAL_TYPE_BEGUILING, ENEMY_SEASONAL_TYPE_ENCRYPTED, ENEMY_SEASONAL_TYPE_INSPIRING, ENEMY_SEASONAL_TYPE_MDT_PLACEHOLDER, ENEMY_SEASONAL_TYPE_NO_SHROUDED, ENEMY_SEASONAL_TYPE_REQUIRES_ACTIVATION, ENEMY_SEASONAL_TYPE_SHROUDED, ENEMY_SEASONAL_TYPE_SHROUDED_ZUL_GAMUX, ENEMY_SEASONAL_TYPE_TORMENTED, GAME_VERSION_CLASSIC_ERA, GAME_VERSION_RETAIL, GAME_VERSION_SOD, GAME_VERSION_TBC, GAME_VERSION_WOTLK, NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_ELITE, NPC_CLASSIFICATION_ID_FINAL_BOSS, NPC_CLASSIFICATION_ID_NORMAL, NPC_CLASSIFICATION_ID_RARE, NPC_ID_NATHREZIM_INFILTRATOR, NPC_ID_ZUL_GAMUX, NPC_TYPE_CRITTER, WOWHEAD_LOCALE_PATHS, c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {MapContext} from '../mapcontext/mapcontext.ts';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.ts';
import {getHandlebarsDefaultVariables} from '../util.ts';
import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';
import {VersionableMapObject} from './versionablemapobject.ts';
import type {EnemyPayload} from '../../types/map-payload.d.ts';
import type {MapObjectOptions} from './mapobject.ts';
import type {Spell} from './static/spell.ts';
import type {EnemyForcesCheckpoint} from './enemyforcescheckpoint.ts';
import type {EnemyPatrol} from './enemypatrol.ts';
import type {EnemyPack} from './enemypack.ts';
import type {Floor, Npc} from '../../types/mapping.d.ts';
import {ajaxRequest} from '../ajaxrequest.ts';

// Default icon; placeholder while placing a new enemy. This can't really use the Visual system, it'd require
// too much rewrites. Better to just make a small placeholder like this and assign it to the below constructs.
export let DefaultEnemyIcon = new (L.divIcon as unknown as typeof L.DivIcon)({className: 'enemy_icon'});
export let MDTEnemyIconSelected = new (L.divIcon as unknown as typeof L.DivIcon)({className: 'enemy_icon mdt_enemy_icon leaflet-edit-marker-selected'});

export let LeafletEnemyMarker = L.Marker.extend({
    options: {
        icon: DefaultEnemyIcon
    }
});

L.Draw.Enemy = L.Draw.Marker.extend({
    statics: {
        TYPE: 'enemy'
    },
    options: {
        icon: DefaultEnemyIcon
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: object) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.Enemy.TYPE;

        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

export interface EnemyVisualDataEntry {
    key: string;
    value: unknown;
    info?: string | false;
}

export interface NpcWorthScore {
    key_level_min: number;
    key_level_max: number | null;
    run_count: number;
    score: number | null;
    kill_rate: number | null;
    wipe_rate: number | null;
}

export interface EnemyVisualData {
    info: EnemyVisualDataEntry[];
    custom: {html: string}[];
}

export interface EnemyStateOverlay {
    iconClass: string;
    colorClass: string;
}

export class Enemy extends VersionableMapObject {
    static SIGNALS = Object.freeze({
        ...VersionableMapObject.SIGNALS,
        ENEMY_SET_NPC: 'enemy:set_npc',
        ENEMY_SET_RAID_MARKER: 'enemy:set_raid_marker',
        KILLZONE_ATTACHED: 'killzone:attached',
        KILLZONE_DETACHED: 'killzone:detached',
        ENEMY_SELECTED: 'enemy:selected',
        ENEMY_CLICKED: 'enemy:clicked',
        ENEMY_RAIDMARKER_CONTEXTMENU: 'enemy:raidmarker_contextmenu',
        ENEMY_CONTEXTMENU: 'enemy:contextmenu',
        MDT_CONNECTED: 'mdt_connected',
        KILLED_CHANGED: 'killed:changed',
        OBSOLETE_CHANGED: 'obsolete:changed',
        KEPT_CHANGED: 'kept:changed',
        OVERPULLED_CHANGED: 'overpulled:changed',
        INCOMBAT_CHANGED: 'incombat:changed',
        INCLUDED_CHANGED: 'included:changed',
        EXCLUDED_CHANGED: 'excluded:changed',
    });

    declare layer: L.Marker | null;
    declare tooltipText: string;
    // Used for keeping track of what kill zone this enemy is attached to
    declare kill_zone: KillZone | null;
    // May be set when loaded from server
    declare npc: Npc | null;
    declare enemyPatrol: EnemyPatrol | null;
    // If we are an awakened NPC, we're linking it to another Awakened NPC that's next to the boss
    declare linked_awakened_enemy: Enemy | null;
    // If we have an enemy that we're sharing exclusivity with (Theater of Pain mini bosses)
    declare exclusive_enemy: Enemy | null;
    declare enemyForcesCheckpoint: EnemyForcesCheckpoint | null;
    declare visual: EnemyVisual | null;
    declare isPopupEnabled: boolean;
    declare selectNpcs: {id: number, name: string}[];
    declare selectable: boolean;
    declare enemy_forces: number;
    declare enemy_forces_teeming: number | null;

    // Attribute values
    declare floor_id: number;
    declare enemy_pack_id: number | null;
    declare enemy_patrol_id: number | null;
    // The mapper-defined checkpoint (e.g. a corridor) this enemy belongs to
    declare enemy_forces_checkpoint_id: number | null;
    declare enemy_forces_override: number | null;
    declare enemy_forces_override_teeming: number | null;
    declare dungeon_difficulty: number | null;
    declare npc_id: number | null;
    // The floor the enemy really lives on when floor_id holds the facade floor
    declare source_floor_id: number | null;
    declare is_mdt: boolean;
    declare enemy_id: number;
    declare mdt_id: number | null;
    declare mdt_npc_id: number | null;
    declare exclusive_enemy_id: number | null;
    declare required: boolean;
    declare skippable: boolean;
    declare hyper_respawn: boolean;
    declare lat: number;
    declare lng: number;
    declare raid_marker_key: string;
    declare dangerous: boolean;
    declare kill_priority: number | null;

    constructor(map: DungeonMap, layer: L.Marker | null, options: MapObjectOptions = {name: 'enemy', has_route_model_binding: true}) {
        super(map, layer, options);

        this.label = 'Enemy';
        this.tooltipText = '';
        this.kill_zone = null;
        this.npc = null;
        this.enemyPatrol = null;
        this.linked_awakened_enemy = null;
        this.exclusive_enemy = null;

        // MDT
        this.mdt_id = null;
        this.mdt_npc_id = null;
        this.is_mdt = false;

        // The visual display of this enemy
        this.visual = null;
        this.isPopupEnabled = false;
        this.selectNpcs = [];
        this.selectable = false;

        let self = this;
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, this._onMapStateChanged.bind(this));

        // Make sure all tooltips are closed to prevent having tooltips remain open after having zoomed (bug)
        // getState().register(StateManager.SIGNALS.MAPZOOMLEVEL_CHANGED, this, function () {
        //     self.bindTooltip();
        // });

        // When we're synced, construct the popup.  We don't know the ID before that so we cannot properly bind the popup.
        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this._onObjectChanged.bind(this));
        this.register(MapObject.SIGNALS.OBJECT_INITIALIZED, this, function () {
            self.bindTooltip();
        });

        // If we added or removed NPCs, we clear the cache
        getState().getMapContext().register([MapContext.SIGNALS.NPC_ADDED, MapContext.SIGNALS.NPC_REMOVED], this, function () {
            self.selectNpcs = [];
        });
    }

    /**
     * Called when the map state changes. Subclasses extend this rather than registering for the signal again.
     * @param {object} mapStateChangedEvent
     * @protected
     */
    _onMapStateChanged(mapStateChangedEvent: {data: {newMapState: MapState | null}}): void {
        // Remove/enable the popup
        this.setPopupEnabled(!(mapStateChangedEvent.data.newMapState instanceof MapState));
        // Tooltip suppression while disablesTooltips() is active is handled by DungeonMap
        // toggling a CSS class - see setMapState(). Toggling Leaflet's own bindTooltip/
        // unbindTooltip here instead leaks a raw DOM 'focus' listener on every unbind that
        // Leaflet never cleans up (Tooltip.js _addFocusListenersOnLayer has no null-guard),
        // which crashes on the next click once _tooltip is null.
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'enemy_pack_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: null
            }),
            new Attribute({
                name: 'enemy_patrol_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: null
            }),
            new Attribute({
                name: 'enemy_forces_checkpoint_id',
                type: 'int',
                edit: false, // Assigned by selecting enemies on the checkpoint itself
                default: null
            }),
            new Attribute({
                name: 'enemy_forces_override',
                type: 'int',
                admin: true,
                category: 'legacy',
            }),
            new Attribute({
                name: 'enemy_forces_override_teeming',
                type: 'int',
                admin: true,
                category: 'legacy',
            }),
            new Attribute({
                name: 'dungeon_difficulty',
                type: 'select',
                admin: true,
                values: DUNGEON_DIFFICULTIES.map((dungeonDifficulty: number) => ({
                    id: dungeonDifficulty,
                    name: lang.get(`dungeons.difficulty.${dungeonDifficulty}`)
                })),
                default: null,
                getter: function () {
                    return self.dungeon_difficulty === null || self.dungeon_difficulty <= 0 ? null : self.dungeon_difficulty;
                },
                category: 'advanced',
            }),
            // new Attribute({
            //     name: 'npc',
            //     type: 'object',
            //     default: null,
            //     setter: this.setNpc.bind(this),
            //     edit: false,
            //     save: false
            // }),
            new Attribute({
                name: 'npc_id',
                type: 'select',
                admin: true,
                values: this._getSelectNpcs.bind(this),
                default: null,
                live_search: true,
                setter: function (value: number | null) {

                    // Only called when not in admin state
                    let mapContext = getState().getMapContext();

                    let npc = mapContext.findNpcById(value as number);
                    if (npc !== null) {
                        self.setNpc(npc);
                    }

                    self.npc_id = value;
                }
            }),
            new Attribute({
                name: 'floor_id',
                type: 'select',
                admin: true,
                show_default: false,
                values: function () {
                    return getState().getMapContext().getFloorSelectValues();
                },
                default: (getState().getCurrentFloor() as Floor).id
            }),
            new Attribute({
                name: 'source_floor_id',
                type: 'int',
                edit: false, // Only set server side, when the enemy was moved onto the facade floor
                default: null
            }),
            new Attribute({
                name: 'is_mdt',
                type: 'bool',
                edit: false, // Not directly changeable by user
                default: false,
                setter: function (value: boolean) {
                    // Exception for MDT enemies
                    self.is_mdt = value;
                }
            }),
            new Attribute({
                name: 'enemy_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: -1
            }),
            new Attribute({
                name: 'mdt_id',
                type: 'int',
                admin: true,
                // MDT's clone index, unique per enemy
                bulk_edit: false,
                // edit: false, // Not directly changeable by user
            }),
            new Attribute({
                name: 'mdt_npc_id',
                type: 'select',
                admin: true,
                values: this._getSelectNpcs.bind(this),
                default: null,
                live_search: true,
                setter: function (value: string | null) {
                    // Values from a select are always strings, cast this
                    let parsed = parseInt(value as string);
                    self.mdt_npc_id = value === null || parsed === -1 ? null : parsed;
                },
                category: 'legacy'
            }),
            new Attribute({
                name: 'exclusive_enemy_id',
                type: 'int',
                default: null,
                setter: function (value: number | null) {
                    let enemyMapObjectGroup = self.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

                    self.exclusive_enemy_id = value;
                    self.setExclusiveEnemy(enemyMapObjectGroup.findMapObjectById(value as number) as Enemy | null);
                },
            }),
            new Attribute({
                name: 'seasonal_type',
                type: 'select',
                admin: true,
                default: null,
                values: [
                    {id: ENEMY_SEASONAL_TYPE_BEGUILING, name: lang.get('enemies.seasonal_type.beguiling')},
                    {id: ENEMY_SEASONAL_TYPE_AWAKENED, name: lang.get('enemies.seasonal_type.awakened')},
                    {id: ENEMY_SEASONAL_TYPE_INSPIRING, name: lang.get('enemies.seasonal_type.inspiring')},
                    {id: ENEMY_SEASONAL_TYPE_TORMENTED, name: lang.get('enemies.seasonal_type.tormented')},
                    {id: ENEMY_SEASONAL_TYPE_ENCRYPTED, name: lang.get('enemies.seasonal_type.encrypted')},
                    {id: ENEMY_SEASONAL_TYPE_MDT_PLACEHOLDER, name: lang.get('enemies.seasonal_type.mdt_placeholder')},
                    {
                        id: ENEMY_SEASONAL_TYPE_REQUIRES_ACTIVATION,
                        name: lang.get('enemies.seasonal_type.requires_activation')
                    },
                    {id: ENEMY_SEASONAL_TYPE_SHROUDED, name: lang.get('enemies.seasonal_type.shrouded')},
                    {
                        id: ENEMY_SEASONAL_TYPE_SHROUDED_ZUL_GAMUX,
                        name: lang.get('enemies.seasonal_type.shrouded_zul_gamux')
                    },
                    {id: ENEMY_SEASONAL_TYPE_NO_SHROUDED, name: lang.get('enemies.seasonal_type.no_shrouded')}
                ],
                setter: function (value: any) {
                    self.seasonal_type = value <= 0 ? null : value;
                },
                category: 'advanced',
            }),
            new Attribute({
                name: 'seasonal_index',
                type: 'select',
                admin: true,
                default: null,
                values: [
                    {id: 0, name: 'Week 1'},
                    {id: 1, name: 'Week 2'},
                    {id: 2, name: 'Week 3'},
                    {id: 3, name: 'Week 4'},
                    {id: 4, name: 'Week 5'}
                ],
                setter: function (value: any) {
                    // NaN check
                    if (value === -1 || value === '' || value !== value) {
                        value = null;
                    }
                    self.seasonal_index = value;
                },
                category: 'advanced',
            }),
            new Attribute({
                name: 'required',
                type: 'bool',
                admin: true,
                default: false,
                category: 'advanced',
            }),
            new Attribute({
                name: 'skippable',
                type: 'bool',
                admin: true,
                default: false,
                category: 'advanced',
            }),
            new Attribute({
                name: 'hyper_respawn',
                type: 'bool',
                admin: true,
                default: false,
                category: 'advanced',
            }),
            new Attribute({
                name: 'lat',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer!.getLatLng().lat;
                },
                default: 0
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer!.getLatLng().lng;
                },
                default: 0
            }),
            new Attribute({
                name: 'raid_marker_key',
                type: 'string',
                edit: false,
                save: false,
                setter: this.setRaidMarkerKey.bind(this),
                default: ''
            }),
            new Attribute({
                name: 'dangerous',
                type: 'bool',
                edit: false,
                save: false,
                default: false
            }),
            new Attribute({
                name: 'kill_priority',
                type: 'select',
                admin: true,
                default: null,
                values: [
                    {id: -19, name: 'Very low'},
                    {id: -10, name: 'Low'},
                    {id: 0, name: 'Normal'},
                    {id: 10, name: 'High'},
                    {id: 19, name: 'Very high'},
                ],
                category: 'advanced',
            })
        ]);
    }

    /**
     *
     * @private
     */
    _getSelectNpcs(): {id: number, name: string}[] {
        // Return cache if we have it
        if (this.selectNpcs.length > 0) {
            return this.selectNpcs;
        }

        let npcs: Npc[] = getState().getMapContext().getNpcs();
        for (let index in npcs) {
            if (npcs.hasOwnProperty(index)) {
                let npc = npcs[index];
                this.selectNpcs.push({
                    id: npc.id,
                    name: `${npc.name} (${npc.id})`
                });
            }
        }

        return this.selectNpcs;
    }

    _getPercentageString(enemyForces: number): string {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        // Do some fuckery to round to two decimal places
        return '(' + (Math.round((enemyForces / this.map.enemyForcesManager.getEnemyForcesRequired()) * 10000) / 100) + '%)';
    }

    _onObjectChanged(): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        // Only if we should display this enemy
        if (this.layer !== null) {
            // Recreate the tooltip
            this.bindTooltip();
        }
    }

    /**
     * @inheritDoc
     **/
    loadRemoteMapObject(remoteMapObject: Partial<EnemyPayload & {is_mdt: boolean, enemy_id: number}> | null, parentAttribute: Attribute | null = null): void {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        if (remoteMapObject!.hasOwnProperty('is_mdt')) {
            // Exception for MDT enemies
            this.is_mdt = remoteMapObject!.is_mdt!;
            // Whatever enemy this MDT enemy is linked to
            this.enemy_id = remoteMapObject!.enemy_id!;

            // Link the mdt_npc_id on load so that the visual knows to display it differently
            let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
            let linkedEnemy = enemyMapObjectGroup.findMapObjectById(this.enemy_id);
            if (linkedEnemy instanceof Enemy) {
                this.mdt_npc_id = linkedEnemy.mdt_npc_id;
            }
            // Hide this enemy by default
            this.setDefaultVisible(false);
            // MDT's enemies do not exist on the server, so they can never be saved or deleted
            this.setIsLocal(this.is_mdt);
        }

        // When in admin mode, show all enemies
        if (!getState().isMapAdmin()) {
            // Hide this enemy by default
            this.setDefaultVisible(this.shouldBeVisible());
        }

        if (this.shouldBeIgnored()) {
            this.setVisible(false);
        }

        this.visual = new EnemyVisual(this.map, this, this.layer!);
    }

    /**
     * Get data that may be displayed to the user in the front-end.
     */
    getVisualData(): EnemyVisualData | null {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        let result: EnemyVisualData | null = null;

        if (this.npc !== null) {
            let mapContext = getState().getMapContext();
            let scaledHealth = mapContext.getNpcHealth(this.npc);

            let keyLevelLabel = '';
            let affixes: string[] = [];

            if (mapContext instanceof MapContextDungeonRoute && mapContext.getMappingVersion().game_version.key === GAME_VERSION_RETAIL) {
                // noinspection JSAssignmentUsedAsCondition
                if ((mapContext.hasAffix(AFFIX_FORTIFIED) && [NPC_CLASSIFICATION_ID_NORMAL, NPC_CLASSIFICATION_ID_ELITE].includes(this.npc.classification_id))) {
                    affixes.push(AFFIX_FORTIFIED);
                }
                // noinspection JSAssignmentUsedAsCondition
                if ((mapContext.hasAffix(AFFIX_TYRANNICAL) && [NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS].includes(this.npc.classification_id))) {
                    affixes.push(AFFIX_BOLSTERING);
                }
                if (mapContext.hasAffix(AFFIX_XALATATHS_GUILE)) {
                    affixes.push(AFFIX_XALATATHS_GUILE);
                }

                scaledHealth = c.map.enemy.calculateHealthForKey(scaledHealth, mapContext.getLevelMin(), affixes);
                keyLevelLabel = ` (+${mapContext.getLevelMin()})`;
            } else {
                scaledHealth = Math.round(scaledHealth);
            }

            let healthPercentage = mapContext.getNpcHealthPercentage(this.npc);
            let percentageString = healthPercentage !== 100 ? ` (${healthPercentage}%)` : ``;

            result = {info: [], custom: []};
            // @formatter:off
            let group = this.getPackGroup();
            if (group !== null) {
                result.info.push({
                    key: lang.get('js.sidebar_enemy_group_label'),
                    value: this.getPackGroup()
                });
            }

            result.info.push({
                key: lang.get('js.sidebar_enemy_health_label') + keyLevelLabel,
                value: scaledHealth.toLocaleString() + percentageString,
                info: affixes.length === 0 ? false : lang.get('js.sidebar_enemy_health_affixes_label', {
                    affixes: affixes.join(', '),
                    baseHealth: mapContext.getNpcHealth(this.npc).toLocaleString(),
                    factor: Math.round(c.map.enemy.getKeyScalingFactor((mapContext as MapContextDungeonRoute).getLevelMin(), affixes) * 100) as unknown as string
                })
            });

            let worthScore = mapContext.getNpcWorthScore(
                this.npc.id,
                mapContext instanceof MapContextDungeonRoute ? mapContext.getLevelMin() : null
            );
            if (worthScore !== null) {
                result.info.push(this._getWorthScoreInfo(worthScore));
            }

            // Defined in sitescripts
            // noinspection JSUnresolvedReference
            if (isUserAdmin) {
                result.info.push({
                    key: lang.get('js.sidebar_enemy_id_label'),
                    value: this.id
                });
                result.info.push({
                    key: lang.get('js.sidebar_enemy_npc_id_label'),
                    value: `<a href="/admin/npc/${this.npc.id}">${this.npc.id}</a>`
                });
            }

            if (mapContext.getMappingVersion().game_version.key === GAME_VERSION_RETAIL) {
                // These affixes have been removed
                // result.info.push({key: lang.get('js.sidebar_enemy_bursting_label'), value: this.npc.bursting});
                // result.info.push({key: lang.get('js.sidebar_enemy_bolstering_label'), value: this.npc.bolstering});
                // result.info.push({key: lang.get('js.sidebar_enemy_sanguine_label'), value: this.npc.sanguine});


                // Required means that you MUST kill this enemy, otherwise you cannot complete the dungeon
                // result.info.push({
                //     key: lang.get('js.sidebar_enemy_skippable_label'),
                //     value: this.required ? 0 : 1
                // });
                // Skippable means that you CAN walk past this enemy without shroud - in theory, and may be excluded by the overpull feature
                result.info.push({
                    key: lang.get('js.sidebar_enemy_skippable_label'),
                    value: this.skippable ? 1 : 0,
                    info: lang.get('js.sidebar_enemy_skippable_info_label')
                });
            } else {
                result.info.push({key: lang.get('js.sidebar_enemy_runs_away_in_fear_label'), value: this.npc.runs_away_in_fear});
                result.info.push({key: lang.get('js.sidebar_hyper_respawns_label'), value: this.hyper_respawn ? 1 : 0});
            }
            // @formatter:on

            if (typeof this.npc.npc_bolstering_whitelists !== 'undefined' && this.npc.npc_bolstering_whitelists.length > 0) {
                let npcBolsteringWhitelistHtml = '';
                let count = 0;
                for (let index in this.npc.npc_bolstering_whitelists) {
                    if (this.npc.npc_bolstering_whitelists.hasOwnProperty(index)) {
                        let whitelistedNpc = this.npc.npc_bolstering_whitelists[index];
                        npcBolsteringWhitelistHtml += lang.get(whitelistedNpc.whitelist_npc.name);
                        // Stop before the end
                        if (count < this.npc.npc_bolstering_whitelists.length - 1) {
                            npcBolsteringWhitelistHtml += '<br>';
                        }
                    }
                    count++;
                }


                let customTemplate = Handlebars.templates['map_sidebar_enemy_info_custom_template'];

                result.custom.push({
                    html: customTemplate({html: `<span class="fw-bold">${lang.get('js.sidebar_enemy_bolstering_whitelist_npcs_label')}:</span>`}) +
                        customTemplate({html: npcBolsteringWhitelistHtml})
                });
            }

            if (typeof this.npc.spell_ids !== 'undefined' && this.npc.spell_ids.length > 0) {
                let gameVersion = mapContext.getMappingVersion().game_version;

                let spells: object[] = [];
                for (let index in this.npc.spell_ids) {
                    let spell: Spell | null = mapContext.findSpellById(this.npc.spell_ids[index]);
                    if (spell !== null) {
                        // Create a copy so we don't taint the original spells
                        spells.push($.extend({}, spell, {
                            wowhead_url: this.getWowheadLinkForGameVersion(gameVersion, spell),
                            schools: spell.getSchools().join(', '),
                            miss_types: spell.getMissTypes().join(', '),
                            dispel_type: spell.getDispelType(),
                            mechanic: spell.getMechanic(),
                            cast_time: spell.cast_time ? spell.cast_time / 1000 : '',
                            duration: spell.duration ? spell.duration / 1000 : '',
                        }));
                    }
                }

                let spellTableTemplate = Handlebars.templates['spell_table_template'];

                result.custom.push({
                    html: `<div class="mt-3"><span class="fw-bold">${lang.get('js.sidebar_enemy_spell_label')}:</span></div>` +
                        spellTableTemplate({
                            spells: spells,
                            spell_header_name: lang.get('js.npc_name_label'),
                            spell_header_schools: lang.get('js.spell_schools_label'),
                            spell_header_miss_types: lang.get('js.spell_miss_types_label'),
                            spell_header_dispel_type: lang.get('js.spell_dispel_type_label'),
                            spell_header_mechanic: lang.get('js.spell_mechanic_label'),
                            spell_header_cast_time: lang.get('js.spell_cast_time_label'),
                            spell_header_duration: lang.get('js.spell_duration_label'),
                        })
                });
            }
        }

        return result;
    }

    getWowheadLinkForGameVersion(gameVersion: {key: string}, spell: Spell): string {
        let wowheadBaseUrl = 'https://www.wowhead.com';

        switch (gameVersion.key) {
            case GAME_VERSION_WOTLK:
                wowheadBaseUrl += '/wrath';
                break;
            case GAME_VERSION_CLASSIC_ERA:
            case GAME_VERSION_SOD:
                wowheadBaseUrl += '/classic';
                break;
            case GAME_VERSION_TBC:
                wowheadBaseUrl += '/tbc';
                break;
        }

        const wowheadLocalePath = (WOWHEAD_LOCALE_PATHS as Record<string, string>)[lang.getLocale().replace(/_ai$/, '')];
        if (wowheadLocalePath) {
            wowheadBaseUrl += `/${wowheadLocalePath}`;
        }

        const slug = (spell.name ?? 'missing spell name')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')   // Replace non-alphanumeric with dashes
            .replace(/^-+|-+$/g, '');      // Trim leading/trailing dashes

        return slug === '' ? `${wowheadBaseUrl}/spell=${spell.id}` : `${wowheadBaseUrl}/spell=${spell.id}/${slug}`;
    }

    /**
     * Checks if this enemy is the last boss or not.
     */
    isLastBoss(): boolean {
        return this.npc !== null && this.npc.classification_id === NPC_CLASSIFICATION_ID_FINAL_BOSS;
    }

    /**
     * Checks if this enemy is linked to the last boss or not.
     */
    isLinkedToLastBoss(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        let result = false;

        let packBuddies = this.getPackBuddies();
        for (let i = 0; i < packBuddies.length; i++) {
            let packBuddy = packBuddies[i];

            if (packBuddy.isLastBoss()) {
                result = true;
                break;
            }
        }

        return result;
    }

    /**
     * Get all enemies that share the same pack as this enemy
     */
    getPackBuddies(): Enemy[] {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        let result: Enemy[] = [];

        // Only if we're part of a pack
        if (this.enemy_pack_id !== null) {
            // Add all the enemies in said pack to the toggle display
            let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

            for (let key in enemyMapObjectGroup.objects) {
                let enemy: Enemy = enemyMapObjectGroup.objects[key];
                // Visible check for possible hidden Awakened Enemies on the last boss
                if (enemy.enemy_pack_id === this.enemy_pack_id && enemy.id !== this.id && enemy.isVisible()) {
                    result.push(enemy);
                }
            }
        }

        return result;
    }

    getPackGroup(): number | null {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        let result: number | null = null;

        // Only if we're part of a pack
        if (this.enemy_pack_id !== null) {
            // Add all the enemies in said pack to the toggle display
            let enemyPackMapObjectGroup = this.map.mapObjectGroupManager.getEnemyPackMapObjectGroup();

            // May be null in certain view modes
            if (enemyPackMapObjectGroup !== null) {
                let enemyPack = enemyPackMapObjectGroup.findMapObjectById(this.enemy_pack_id) as EnemyPack | null;
                if (enemyPack !== null) {
                    result = enemyPack.group;
                }
            }
        }

        return result;
    }

    /**
     * Sets the click popup to be enabled or not.
     * @param enabled True to enable, false to disable.
     */
    setPopupEnabled(enabled: boolean): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        if (this.layer !== null) {
            if (enabled && !this.isPopupEnabled) {
                this._assignPopup();
            } else if (!enabled) {
                // Disabling is deliberately NOT guarded on isPopupEnabled (it used to be). That flag
                // records what was last asked for, not what is actually bound: save()/setSynced()
                // bind a popup by calling _assignPopup() straight through and never touch it. A
                // freshly loaded enemy is therefore sitting there with a bound popup while the flag
                // still reads false - so this unbind was skipped, and the enemy's edit popup opened
                // on the very first click of an enemy selection, closed again by the save's
                // closePopup(): the flash that was reported.
                for (let layer of this._getPointerLayers()) {
                    layer.off('popupopen');
                    layer.unbindPopup();
                }
            }
        }

        this.isPopupEnabled = enabled;
    }

    /**
     * An enemy's popup must stay unbound for as long as any map state is active - see the
     * `map:mapstatechanged` handler in the constructor, which is what disables it in the first place.
     *
     * The base implementation is also reached from save() and setSynced(), which bypass
     * setPopupEnabled() entirely. That matters during an EnemySelection that outlives a single click
     * (the enemy forces checkpoint flow): every click saves the clicked enemy AND each of its pack
     * buddies, so their popups got silently bound again mid-selection. The next click on any of them
     * then opened the enemy's edit popup on top of the selection, which the closePopup() in that
     * click's own save-success closed again.
     *
     * The isPopupEnabled flag is deliberately left alone here. It tracks what was last asked for and
     * stays owned by setPopupEnabled(), which assigns it after calling us anyway; the save()/
     * setSynced() callers never assign it at all, and shouldn't - they are not the ones deciding
     * whether an enemy is supposed to have a popup.
     *
     * @inheritDoc
     */
    _assignPopup(layer: L.Layer | null = null): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        let canvasPath = layer === null ? this.getCanvasPath() : null;
        if (canvasPath !== null) {
            this._assignPopup(canvasPath);
        }

        if (this.map.getMapState() instanceof MapState) {
            let targetLayer = layer === null ? this.layer : layer;

            if (targetLayer !== null) {
                targetLayer.off('popupopen');
                targetLayer.unbindPopup();
            }

            return;
        }

        super._assignPopup(layer);
    }

    /**
     * Get the amount of enemy forces that this enemy gives when killed.
     */
    getEnemyForces(): number {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        let result = 0;

        if (this.npc !== null && this.npc.enemy_forces !== null) {
            result = this.npc.enemy_forces.enemy_forces;

            let mapContext = getState().getMapContext();

            // Override first
            if (this.isShrouded()) {
                result = mapContext.getEnemyForcesShrouded();
            } else if (this.isShroudedZulGamux()) {
                result = mapContext.getEnemyForcesShroudedZulGamux();
            } else if (mapContext.getTeeming()) {
                if (this.enemy_forces_override_teeming !== null) {
                    result = this.enemy_forces_override_teeming;
                } else if (this.enemy_forces_override !== null) {
                    result = this.enemy_forces_override;
                } else if (this.npc.enemy_forces.enemy_forces_teeming !== null) {
                    result = this.npc.enemy_forces.enemy_forces_teeming;
                }
            } else if (this.enemy_forces_override !== null) {
                result = this.enemy_forces_override;
            }
        }

        return result;
    }

    /**
     * The tooltip row of the NPC's combat-log worth score, with its kill rate (or a boss's wipe rate) next to it.
     */
    _getWorthScoreInfo(worthScore: NpcWorthScore): EnemyVisualDataEntry {
        let range = worthScore.key_level_max === null ?
            lang.get('js.sidebar_enemy_worth_score_key_level_open', {min: String(worthScore.key_level_min)}) :
            lang.get('js.sidebar_enemy_worth_score_key_level_range', {min: String(worthScore.key_level_min), max: String(worthScore.key_level_max)});

        let parts: string[] = [];
        if (worthScore.score === null) {
            parts.push('-');
        } else {
            let scoreClass = worthScore.score >= 0.5 ? 'text-success' : (worthScore.score <= -0.5 ? 'text-danger' : '');
            let sign = worthScore.score > 0 ? '+' : '';
            parts.push(`<span class="fw-bold ${scoreClass}">${sign}${worthScore.score.toFixed(1)}</span>`);
        }

        if (worthScore.wipe_rate !== null) {
            parts.push(lang.get('js.sidebar_enemy_worth_score_wipes_label', {percentage: String(Math.round(worthScore.wipe_rate * 100))}));
        } else if (worthScore.kill_rate !== null) {
            parts.push(lang.get('js.sidebar_enemy_worth_score_killed_label', {percentage: String(Math.round(worthScore.kill_rate * 100))}));
        }

        return {
            key: lang.get('js.sidebar_enemy_worth_score_label', {range: range}),
            value: parts.join(' &middot; '),
        };
    }

    bindTooltip(): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        if (this.layer !== null) {
            let text: string;
            if (this.npc !== null) {
                let visualData = this.getVisualData();
                let template = Handlebars.templates['enemy_tooltip_template'];

                text = template($.extend({}, getHandlebarsDefaultVariables(), visualData, {
                    name: lang.get(this.npc.name),
                    // Deliberately the state-independent variant, not canOpenRaidMarkerMenu(): the
                    // text is cached below, so baking a map-state-dependent value into it strips the
                    // hint for good on any rebind that happens while a map state is active - e.g. a
                    // floor switch during a selection, which runs MapObjectGroup#setLayerToMapObject()
                    // -> unbind -> rebind (#3703). The flipside is that the hint also renders during a
                    // map state that keeps tooltips visible (pull-building), where shift+right-click
                    // does nothing until the selection ends - that is the deliberate trade.
                    show_raid_marker_shortcut: this.supportsRaidMarkerMenu(),
                    click_hint: this.getClickHint(),
                }));
            } else {
                text = lang.get('js.no_npc_found_label');
            }

            // Only rebind if the text has changed - or if nothing is bound right now (#3670).
            // Anything that unbinds the tooltip without also resetting tooltipText (a layer swap in
            // MapObjectGroup#setLayerToMapObject) would otherwise leave this enemy without a tooltip
            // permanently: the recomputed text is identical, so the guard short-circuits and the
            // rebind never happens.
            // Leaflet's getTooltip() is undefined before the first bind and null after unbindTooltip().
            let canvasPath = this.getCanvasPath();
            if (this.tooltipText !== text || !this.layer.getTooltip() || (canvasPath !== null && !canvasPath.getTooltip())) {
                this.tooltipText = text;

                // Remove any previous tooltip
                this.unbindTooltip();
                let tooltipOptions: L.TooltipOptions = {
                    direction: 'top',
                    // Lets DungeonMap suppress just enemy tooltips via CSS (see setMapState())
                    // without ever touching Leaflet's own tooltip bind state.
                    className: 'map_enemy_tooltip',
                };
                this.layer.bindTooltip(text, tooltipOptions);
                if (canvasPath !== null) {
                    canvasPath.bindTooltip(text, tooltipOptions);
                }
            }
        }
    }

    /**
     * @inheritDoc
     */
    unbindTooltip(): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        super.unbindTooltip();

        let canvasPath = this.getCanvasPath();
        if (canvasPath !== null) {
            canvasPath.unbindTooltip();
        }
    }

    /**
     * @returns The marker, and the canvas path when there is one: every layer the mouse can reach this enemy through.
     * @private
     */
    _getPointerLayers(): L.Layer[] {
        let canvasPath = this.getCanvasPath();

        return canvasPath === null ? [this.layer!] : [this.layer!, canvasPath];
    }

    /**
     * The path that draws this enemy on the enemy canvas instead of its marker; it takes the mouse
     * events the marker would get.
     * @returns Null when enemies are DOM markers, or this enemy has no layer yet.
     */
    getCanvasPath(): L.CircleMarker | null {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        if (this.layer === null || !enemyMapObjectGroup.isCanvasRendered()) {
            return null;
        }

        return enemyMapObjectGroup.getCanvasPath(this.layer);
    }

    /**
     * Sets the NPC for this enemy based on a remote NPC object.
     */
    setNpc(npc: Npc | null): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        this.npc = npc;

        // May be null if not set at all (yet)
        if (npc !== null) {
            this.npc_id = npc.id;
            if (npc.enemy_forces === null || typeof npc.enemy_forces === 'undefined') {
                this.enemy_forces = 0;
                this.enemy_forces_teeming = null;
            } else {
                this.enemy_forces = npc.enemy_forces.enemy_forces;
                this.enemy_forces_teeming = npc.enemy_forces.enemy_forces_teeming;
            }

        } else {
            // Not set :(
            this.npc_id = null;
        }

        this.signal(Enemy.SIGNALS.ENEMY_SET_NPC, {npc: npc});
    }

    /**
     * Assigns this enemy to a mapper-defined enemy forces checkpoint (or removes it from one).
     */
    setEnemyForcesCheckpoint(enemyForcesCheckpoint: EnemyForcesCheckpoint | null): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        this.enemyForcesCheckpoint = enemyForcesCheckpoint;
        this.enemy_forces_checkpoint_id = enemyForcesCheckpoint === null ? null : enemyForcesCheckpoint.id;
    }

    setEnemyPatrol(enemyPatrol: EnemyPatrol | null): void {
        if (this.enemyPatrol !== null) {
            this.enemyPatrol.removeEnemy(this);
        }

        this.enemyPatrol = enemyPatrol;
        this.enemy_patrol_id = null;

        if (this.enemyPatrol !== null) {
            this.enemyPatrol.addEnemy(this);
            this.enemy_patrol_id = enemyPatrol!.id;
        }
    }

    /**
     * Sets the key of the raid marker and changes the icon on the map to that of the raid marker (allowing).
     */
    setRaidMarkerKey(key: string): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        this.raid_marker_key = key;
        // Trigger a raid marker change event
        this.signal(Enemy.SIGNALS.ENEMY_SET_RAID_MARKER, {key: key});
    }

    /**
     * Gets the kill zone for this enemy.
     */
    getKillZone(): KillZone | null {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.kill_zone;
    }

    /**
     * Sets the kill zone for this enemy.
     */
    setKillZone(killZone: KillZone | null, ignorePackBuddies: boolean = false): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        let oldKillZone = this.kill_zone;
        this.kill_zone = killZone;

        if (this.kill_zone instanceof KillZone) {
            this.signal(Enemy.SIGNALS.KILLZONE_ATTACHED, {previous: oldKillZone, ignorePackBuddies: ignorePackBuddies});
        }

        // We should notify it that we have detached from it
        if (oldKillZone !== null && (this.kill_zone === null || oldKillZone.id !== this.kill_zone.id)) {
            this.signal(Enemy.SIGNALS.KILLZONE_DETACHED, {previous: oldKillZone, ignorePackBuddies: ignorePackBuddies});
        }
    }

    shouldBeIgnored(): boolean {
        if (!getState().isMapAdmin()) {
            // If our linked awakened enemy has a killzone, we cannot display ourselves. But don't hide those on the map
            if (this.isAwakenedNpc() && this.isLinkedToLastBoss() && this.getKillZone() === null) {
                // console.warn(`Hiding awakened enemy linked to last boss since it's already killed in the map ${this.id}`);
                return true;
            }
        }

        let mapContext = getState().getMapContext();
        if (!(mapContext instanceof MapContextMappingVersionEdit)) {
            // If we are tormented, but the route has no tormented enemies..
            if (this.hasOwnProperty('seasonal_type')) {
                let hasShroudedAffix = mapContext.hasAffix(AFFIX_SHROUDED);

                if ((this.seasonal_type === ENEMY_SEASONAL_TYPE_BEGUILING && !mapContext.hasAffix(AFFIX_BEGUILING)) ||
                    (this.seasonal_type === ENEMY_SEASONAL_TYPE_AWAKENED && !mapContext.hasAffix(AFFIX_AWAKENED)) ||
                    (this.seasonal_type === ENEMY_SEASONAL_TYPE_TORMENTED && !mapContext.hasAffix(AFFIX_TORMENTED)) ||
                    (this.seasonal_type === ENEMY_SEASONAL_TYPE_ENCRYPTED && !mapContext.hasAffix(AFFIX_ENCRYPTED)) ||
                    // Special case for enemies marked as non-shrouded which replace the enemies that are marked as shrouded
                    (this.seasonal_type === ENEMY_SEASONAL_TYPE_NO_SHROUDED && hasShroudedAffix) ||
                    // MDT placeholders are only to suppress warnings when importing - don't show these on the map
                    this.seasonal_type === ENEMY_SEASONAL_TYPE_MDT_PLACEHOLDER) {
                    // console.warn(`Hiding enemy due to enemy being tormented but our route does not supported tormented units ${this.id}`);
                    return true;
                }

                /**
                 * Shrouded gets a bit tricky here. The way it used to work on KSG side is that I'd put the Nathrezim Infiltrator
                 * in the mapping and tag it as shrouded. When the route had shrouded enabled, the enemy would show up. Then,
                 * the enemy that was replaced by the Infiltrator (e.g. a normal trash mob) would be tagged as "no shrouded".
                 * The no shrouded enemies would be removed when Shrouded was not active, and the Shrouded enemies would only show
                 * up when Shrouded was active.
                 *
                 * Now - later when we started using the MDT mapping, they simply marked the original enemy as shrouded, and
                 * never mentioned the Nathrezim Infiltrator at all. This means that when we would import the MDT mapping,
                 * the regular mob was now marked with Shrouded, and when the Shrouded affix was not active
                 * (recyling Tazavesh in TWW S3 for example), the mob would disappear, leaving no enemy at all.
                 *
                 * To resolve this, check if the enemy is the Nathrezim Infiltrator specifically, and if so, only show it when
                 * Shrouded is active, regardless of whether the replaced enemy is marked as shrouded or not.
                 */
                if (this.seasonal_type === ENEMY_SEASONAL_TYPE_SHROUDED) {
                    if (this.npc !== null) {
                        if (this.npc.id === NPC_ID_NATHREZIM_INFILTRATOR || this.npc.id === NPC_ID_ZUL_GAMUX) {
                            if (!hasShroudedAffix) {
                                // Hide the Nathrezim Infiltrator/Zul'Gamux when Shrouded is not active
                                return true;
                            }
                        }
                        // Otherwise, this is a regular enemy marked as shrouded - we should always show it
                    }
                }
            }

            if (this.hasOwnProperty('dungeon_difficulty') && this.dungeon_difficulty !== null) {
                // If our dungeon difficulty is null, always show it. Otherwise, only show it when our difficulty matches
                // console.warn(`Hiding enemy since the dungeon difficulty does not match ${this.id}`);
                return mapContext.getDungeonDifficulty() !== this.dungeon_difficulty;
            }

            // Hide critters (Freehold)
            if (this.npc !== null && this.npc.npc_type_id === NPC_TYPE_CRITTER) {
                // console.warn(`Hiding enemy since it is a critter ${this.id}`);
                return true;
            }
        }

        // Hide MDT enemies
        // noinspection RedundantIfStatementJS
        if (this.hasOwnProperty('is_mdt') && this.is_mdt && !getState().getMdtMappingModeEnabled()) {
            // console.warn(`Hiding MDT enemy since MDT mapping mode is disabled ${this.id}`);
            return true;
        }

        return false;
    }

    /**
     * @inheritDoc
     */
    shouldBeVisible(): boolean {
        if (this.shouldBeIgnored()) {
            return false;
        }

        return super.shouldBeVisible();
    }

    // To be overridden by any implementing classes
    onLayerInit(): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        super.onLayerInit();

        let self = this;

        let onClick = function (clickEvent: L.LeafletMouseEvent) {
            if (self.map.getMapState() instanceof EnemySelection && self.selectable && !clickEvent.originalEvent.shiftKey) {
                self.signal(Enemy.SIGNALS.ENEMY_SELECTED, {clickEvent: clickEvent});
            } else {
                self.signal(Enemy.SIGNALS.ENEMY_CLICKED, {clickEvent: clickEvent});
            }
        };

        let onContextMenu = function (contextMenuEvent: L.LeafletMouseEvent) {
            L.DomEvent.preventDefault(contextMenuEvent as unknown as Event);

            // Shift+right-click is reserved for the raid marker circle menu (see EnemyVisual).
            // Signalled from this layer-level Leaflet event - rather than a DOM binding on a
            // specific visual sub-element - so it fires no matter which part of the enemy's icon
            // (including an already-assigned marker overlay rendered on top of it) was clicked.
            if (contextMenuEvent.originalEvent.shiftKey && self.canOpenRaidMarkerMenu()) {
                self.signal(Enemy.SIGNALS.ENEMY_RAIDMARKER_CONTEXTMENU, {contextMenuEvent: contextMenuEvent});
                return;
            }

            self.signal(Enemy.SIGNALS.ENEMY_CONTEXTMENU, {contextMenuEvent: contextMenuEvent});
        };

        for (let layer of this._getPointerLayers()) {
            layer.on('click', onClick);
            layer.on('contextmenu', onContextMenu);
        }
    }

    /**
     * Whether this enemy supports the raid marker circle menu at all. Independent of the current map
     * state on purpose, unlike canOpenRaidMarkerMenu() - this is what the tooltip's shortcut hint is
     * built from, and that text is cached.
     */
    supportsRaidMarkerMenu(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        return this.map.options.edit && !(this instanceof AdminEnemy);
    }

    /**
     * Whether the raid marker circle menu may be opened for this enemy right now.
     */
    canOpenRaidMarkerMenu(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);

        return this.supportsRaidMarkerMenu() && this.map.getMapState() === null;
    }

    /**
     * @inheritDoc
     */
    isVisibleOnScreen(bounds: L.LatLngBounds | null = null): boolean {
        return this.visual !== null && super.isVisibleOnScreen(bounds);
    }

    isDeletable(): boolean {
        return false;
    }

    isEditable(): boolean {
        return false;
    }

    /**
     * Checks if this enemy is possibly selectable when selecting enemies.
     */
    isSelectable(): boolean {
        return this.selectable && this.visual !== null;
    }

    /**
     * Set this enemy to be selectable whenever the user wants to select enemies.
     * @param value True or false
     */
    setSelectable(value: boolean): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        this.selectable = value;
    }

    /**
     * Safe default — subclasses (LiveSessionEnemy, SearchEnemy) override.
     */
    isKilled(): boolean {
        return false;
    }

    /**
     * Safe default — subclasses override.
     */
    isObsolete(): boolean {
        return false;
    }

    /**
     * Safe default — subclasses override.
     */
    getOverpulledKillZoneId(): number | null {
        return null;
    }

    /**
     * Safe default — subclasses (LiveSessionEnemy) override.
     */
    isInCombat(): boolean {
        return false;
    }

    /**
     * Returns an overlay descriptor for the visual layer, or null if no overlay should be shown.
     * Subclasses override this to provide their own state (killed, obsolete, kept, overpulled, included, excluded).
     */
    getStateOverlay(): EnemyStateOverlay | null {
        return null;
    }

    /**
     * The overlay for this enemy in the list of what a pull kills. The same as on the map, unless a subclass has a
     * state that says nothing about the kill.
     */
    getPullStateOverlay(): EnemyStateOverlay | null {
        return this.getStateOverlay();
    }

    /**
     * What a click on this enemy does, for its tooltip, or null when there is nothing to tell. Safe default,
     * subclasses (LiveSessionEnemy) override.
     */
    getClickHint(): string | null {
        return null;
    }

    /**
     * Safe default — subclasses (LiveSessionEnemy) override.
     */
    getOverpulledKillZone(): KillZone | null {
        return null;
    }

    isRareNpc(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.npc !== null && this.npc.classification_id === NPC_CLASSIFICATION_ID_RARE;
    }

    isBossNpc(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.npc !== null && [NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS].includes(this.npc.classification_id);
    }

    isAwakenedNpc(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.npc !== null && [161124, 161241, 161244, 161243].includes(this.npc.id);
    }

    isEncryptedNpc(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.npc !== null && [185680, 185683, 185685].includes(this.npc.id);
    }

    isInspiring(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_INSPIRING && getState().getMapContext().hasAffix(AFFIX_INSPIRING);
    }

    isTormented(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_TORMENTED;
    }

    isEncrypted(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_ENCRYPTED;
    }

    isShrouded(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_SHROUDED && getState().getMapContext().hasAffix(AFFIX_SHROUDED);
    }

    isShroudedZulGamux(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_SHROUDED_ZUL_GAMUX && getState().getMapContext().hasAffix(AFFIX_SHROUDED);
    }

    isNotShrouded(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_NO_SHROUDED;
    }

    isRequiresActivation(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.seasonal_type === ENEMY_SEASONAL_TYPE_REQUIRES_ACTIVATION;
    }

    isImportant(): boolean {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.isBossNpc() ||
            this.isInspiring() ||
            this.isShrouded() ||
            this.isShroudedZulGamux() ||
            this.isTormented() ||
            this.isAwakenedNpc();
    }

    /**
     * Get the Awakened NPC that is linked to this enemy (if any).
     */
    getLinkedAwakenedEnemy(): Enemy | null {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.linked_awakened_enemy;
    }

    /**
     * Sets this Awakened Enemy to be linked to another Awakened Enemy.
     */
    setLinkedAwakenedEnemy(awakenedEnemy: Enemy): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        console.assert(this.isAwakenedNpc(), 'this must be an Awakened NPC!', this);
        console.assert(awakenedEnemy.isAwakenedNpc(), 'awakenedEnemy must be an Awakened NPC!', awakenedEnemy);
        console.assert(awakenedEnemy.id !== this.id, 'awakenedEnemy must have a different id as ourselves!', awakenedEnemy, this);
        console.assert(awakenedEnemy.npc!.id === this.npc!.id, 'awakenedEnemy must have the same NPC id as ourselves!', awakenedEnemy.npc, this.npc);

        // console.warn('Setting linked awakened enemy', this.id, awakenedEnemy.id);

        this.linked_awakened_enemy = awakenedEnemy;
    }

    /**
     * Get the exclusive enemy that is linked to this enemy (if any).
     */
    getExclusiveEnemy(): Enemy | null {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        return this.exclusive_enemy;
    }

    /**
     * Sets this Enemy to be exclusive with another Enemy.
     */
    setExclusiveEnemy(exclusiveEnemy: Enemy | null): void {
        console.assert(this instanceof Enemy, 'this is not an Enemy', this);
        console.assert(exclusiveEnemy?.id !== this.id, 'exclusiveEnemy must have a different id as ourselves!', exclusiveEnemy, this);

        // console.warn('Setting linked awakened enemy', this.id, awakenedEnemy.id);

        this.exclusive_enemy = exclusiveEnemy;
    }

    getMdtNpcId(): number | null {
        return this.mdt_npc_id !== null ? this.mdt_npc_id : this.npc_id;
    }

    /**
     * Assigns a raid marker to this enemy.
     * @param raidMarkerKey The key of the marker, or empty to unset it
     */
    assignRaidMarker(raidMarkerKey: string): void {
        console.assert(this instanceof Enemy, 'this was not an Enemy', this);
        let self = this;

        ajaxRequest({
            type: 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/raidmarker/${self.id}`,
            dataType: 'json',
            data: {
                raid_marker_key: raidMarkerKey
            },
            success: function () {
                self.map.leafletMap.closePopup();
                self.setRaidMarkerKey(raidMarkerKey);
            },
        });
    }

    toString(): string {
        return 'Enemy-' + this.id;
    }

    cleanup(): void {
        console.assert(this instanceof Enemy, 'this was not an Enemy', this);
        super.cleanup();

        // If we added or removed NPCs, we clear the cache
        getState().getMapContext().unregister([MapContext.SIGNALS.NPC_ADDED, MapContext.SIGNALS.NPC_REMOVED], this);

        this.unregister(MapObject.SIGNALS.OBJECT_INITIALIZED, this);
        this.unregister(MapObject.SIGNALS.OBJECT_CHANGED, this);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);

        if (this.visual !== null) {
            this.visual.cleanup();
            this.visual = null;
        }
    }
}
