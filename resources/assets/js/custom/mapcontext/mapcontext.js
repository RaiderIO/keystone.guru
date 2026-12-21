import {c} from '../constants.ts';
import {Signalable} from '../signalable.ts';

export class MapContext extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        TEEMING_CHANGED: 'teeming:changed',
        DUNGEONDIFFICULTY_CHANGED: 'dungeondifficulty:changed',
        SEASONALINDEX_CHANGED: 'seasonalindex:changed',
        NPC_ADDED: 'npc:added',
        NPC_REMOVED: 'npc:removed',
    });

    constructor(options) {
        super();

        this._options = options;

        // Init npcs (ensure the enemy forces are inserted properly)
        for (let i = 0; i < this._options.dungeonNpcs.length; i++) {
            for (let j = 0; j < this._options.npcEnemyForces.length; j++) {
                if (this._options.dungeonNpcs[i].id === this._options.npcEnemyForces[j].id) {
                    this._options.dungeonNpcs[i].enemy_forces = this._options.npcEnemyForces[j].enemy_forces;
                }
            }
        }

        // Init class colors
        c.map.colorPickerDefaultOptions.swatches = this.getStaticClassColors();

        // Init map icon types
        let mapIconTypes = this._options.static.mapIconTypes;
        this.mapIconTypes = [];
        for (let i = 0; i < mapIconTypes.length; i++) {
            this.mapIconTypes.push(
                new MapIconType(mapIconTypes[i])
            )
        }

        // Init spells
        let spells = this._options.static.selectableSpells.concat(this._options.dungeonSpells);
        this.spells = [];
        for (let i = 0; i < spells.length; i++) {
            this.spells[spells[i].id] = new Spell(spells[i]);
        }

        this.unknownMapIconType = this.getMapIconType(this._options.static.unknownMapIconType.id);
        this.awakenedObeliskGatewayMapIconType = this.getMapIconType(this._options.static.awakenedObeliskGatewayMapIconType.id);

        this.floorSelectValues = this.getFloorSelectValues();
    }

    /**
     * @returns {String}
     */
    getEnvironment() {
        return this._options.environment;
    }

    /**
     * Always return false in a context where affixes are not known
     * @param {String} affix
     * @returns {boolean}
     */
    hasAffix(affix) {
        return false;
    }

    /**
     *
     * @returns {MapIconType[]}
     */
    getStaticMapIconTypes() {
        return this.mapIconTypes;
    }

    /**
     * Get the Map Icon Type for an ID in the MAP_ICON_TYPES array.
     * @param {Number} mapIconTypeId
     * @returns {MapIconType}
     */
    getMapIconType(mapIconTypeId) {
        let mapIconType = this.getUnknownMapIconType();
        for (let i = 0; i < this.mapIconTypes.length; i++) {
            if (this.mapIconTypes[i].id === mapIconTypeId) {
                mapIconType = this.mapIconTypes[i];
                break;
            }
        }
        return mapIconType;
    }

    /**
     * Get the Map Icon Type for an ID in the MAP_ICON_TYPES array.
     * @param {String} mapIconTypeKey
     * @returns {MapIconType}
     */
    getMapIconTypeByKey(mapIconTypeKey) {
        let mapIconType = this.getUnknownMapIconType();
        for (let i = 0; i < this.mapIconTypes.length; i++) {
            if (this.mapIconTypes[i].key === mapIconTypeKey) {
                mapIconType = this.mapIconTypes[i];
                break;
            }
        }
        return mapIconType;
    }

    /**
     * Gets the default map icon for initializing; when the map icon is unknown.
     * @returns {MapIconType}
     */
    getUnknownMapIconType() {
        return this.unknownMapIconType;
    }

    /**
     * Gets the map icon when clicking the obelisk to place a gateway.
     * @returns {MapIconType}
     */
    getAwakenedObeliskGatewayMapIconType() {
        return this.awakenedObeliskGatewayMapIconType;
    }

    /**
     *
     * @returns {*}
     */
    getSpells() {
        return this.spells;
    }

    /**
     * @param {Number} spellId
     * @returns {Spell}
     */
    findSpellById(spellId) {
        return this.spells[spellId] ?? null;
    }

    /**
     * Get all the colors of all current classes.
     * @returns {[]}
     */
    getStaticClassColors() {
        return this._options.static.classColors;
    }

    /**
     *
     * @returns {[]}
     */
    getStaticCharacterClasses() {
        return this._options.static.characterClasses;
    }

    /**
     *
     * @returns {[]}
     */
    getStaticCharacterClassSpecializations() {
        return this._options.static.characterClassSpecializations;
    }

    /**
     *
     * @returns {import('../../types/mapping.d.ts').RaidMarker[]}
     */
    getStaticRaidMarkers() {
        return this._options.static.raidMarkers;
    }

    /**
     *
     * @returns {[]}
     */
    getStaticFactions() {
        return this._options.static.factions;
    }

    /**
     *
     * @returns {[]}
     */
    getStaticPublishStates() {
        return this._options.static.publishStates;
    }

    /**
     * @returns {Record<string, string|number>}
     */
    getStaticSpellSchools() {
        return this._options.static.spellSchools;
    }

    /**
     * @returns {Record<string, string|number>}
     */
    getStaticSpellMissTypes() {
        return this._options.static.spellMissTypes;
    }

    /**
     * @returns {Object}
     */
    getStaticSpellDispelTypes() {
        return this._options.static.spellDispelTypes;
    }

    /**
     * The ids of the spells that count as a Bloodlust.
     * @returns {Number[]}
     */
    getStaticBloodlustySpellIds() {
        return this._options.static.bloodlustySpellIds;
    }

    /**
     *
     * @returns {string}
     */
    getType() {
        return this._options.type;
    }

    /**
     *
     * @returns {string}
     */
    getFaction() {
        return this._options.faction;
    }

    /**
     *
     * @param {Number} faction
     */
    setFaction(faction) {
        this._options.faction = faction;
    }

    /**
     *
     * @returns {Boolean}
     */
    getTeeming() {
        return this._options.teeming;
    }

    /**
     *
     * @param {Boolean} teeming
     */
    setTeeming(teeming) {
        this._options.teeming = teeming;

        // Let everyone know it's changed
        this.signal(MapContext.SIGNALS.TEEMING_CHANGED, {teeming: this._options.teeming});
    }

    /**
     * Finds a floor by id.
     * @param {Number} index
     * @returns {*}|bool
     */
    getFloorByIndex(index) {
        console.assert(this instanceof MapContext, 'this is not a MapContext', this);
        let result = false;

        for (let i = 0; i < this._options.visibleFloors.length; i++) {
            let floor = this._options.visibleFloors[i];
            if (floor.index === index) {
                result = floor;
                break;
            }
        }

        return result;
    }

    /**
     * Finds a floor by id.
     * @param {Number} floorId
     * @returns {*}|bool
     */
    getFloorById(floorId) {
        console.assert(this instanceof MapContext, 'this is not a MapContext', this);
        let result = false;

        for (let i = 0; i < this._options.visibleFloors.length; i++) {
            let floor = this._options.visibleFloors[i];
            if (floor.id === floorId) {
                result = floor;
                break;
            }
        }

        return result;
    }

    /**
     * @param {Number} excludeFloorId
     * @returns {*[]}
     */
    getFloorSelectValues(excludeFloorId = null) {
        if (excludeFloorId === null && typeof this.floorSelectValues !== 'undefined') {
            return this.floorSelectValues;
        }

        // Fill it with all floors except our current floor, we can't switch to our own floor, that'd be silly
        let selectFloors = [];
        let visibleFloors = this.getVisibleFloors();

        for (let i in visibleFloors) {
            if (visibleFloors.hasOwnProperty(i)) {
                let floor = visibleFloors[i];
                if (floor.id !== excludeFloorId) {
                    selectFloors.push({
                        id: floor.id,
                        name: lang.get(floor.name),
                    });
                }
            }
        }

        return selectFloors;
    }

    /**
     * Get the default floor
     * @returns {*}|bool
     */
    getDefaultFloor() {
        let result = this._options.visibleFloors[0];

        for (let i = 0; i < this._options.visibleFloors.length; i++) {
            let floor = this._options.visibleFloors[i];
            if (floor.default) {
                result = floor;
                break;
            }
        }

        return result;
    }

    /**
     *
     * @returns {*}
     */
    getVisibleFloors() {
        return this._options.visibleFloors;
    }

    /**
     *
     * @returns {import('../../types/mapping.d.ts').Dungeon}
     */
    getDungeon() {
        return this._options.dungeon;
    }

    /**
     *
     * @returns {{}}
     */
    getGameVersion() {
        return this._options.mappingVersion.game_version;
    }

    /**
     *
     * @returns {[]}
     */
    getEnemies() {
        return this._options.dungeon.enemies;
    }

    /**
     *
     * @returns {[]}
     */
    getEnemyPacks() {
        return this._options.dungeon.enemyPacks;
    }

    /**
     *
     * @returns {[]}
     */
    getEnemyPatrols() {
        return this._options.dungeon.enemyPatrols;
    }

    /**
     *
     * @returns {Object[]}
     */
    getMapIcons() {
        return this._options.dungeon.mapIcons;
    }

    /**
     *
     * @returns {[]}
     */
    getDungeonFloorSwitchMarkers() {
        return this._options.dungeon.dungeonFloorSwitchMarkers;
    }

    /**
     *
     * @returns {[]}
     */
    getDungeonStarts() {
        return this._options.dungeon.dungeonStarts;
    }

    /**
     *
     * @returns {[]}
     */
    getDungeonTransports() {
        return this._options.dungeon.dungeonTransports ?? [];
    }

    /**
     * The combat-log worth score of an NPC in one key level bracket: the bracket holding the key level when one is
     * given, otherwise the bracket with the most logged runs.
     *
     * @param {Number} npcId
     * @param {Number|null} keyLevel
     * @returns {{key_level_min: Number, key_level_max: Number|null, run_count: Number, score: Number|null, kill_rate: Number|null, wipe_rate: Number|null}|null}
     */
    getNpcWorthScore(npcId, keyLevel = null) {
        let brackets = (this._options.npcWorthScores ?? {})[npcId] ?? [];

        let result = null;
        for (let bracket of brackets) {
            if (keyLevel !== null) {
                if (bracket.key_level_min <= keyLevel && (bracket.key_level_max === null || keyLevel <= bracket.key_level_max)) {
                    result = bracket;
                    break;
                }
            } else if (result === null || bracket.run_count > result.run_count) {
                result = bracket;
            }
        }

        return result;
    }

    /**
     * Where clicking the dungeon start leads, or null when it leads nowhere (or this context does not navigate).
     *
     * @param {Number} dungeonStartId
     * @returns {{backLink: Boolean, dungeonName: String, url: String}|null}
     */
    getDungeonStartNavigation(dungeonStartId) {
        return this._options.dungeonStartNavigation?.[dungeonStartId] ?? null;
    }

    /**
     * Where clicking the transport leads in another dungeon, or null when it leads nowhere (or this context does not
     * navigate).
     *
     * @param {Number} dungeonTransportId
     * @returns {{dungeonName: String, url: String}|null}
     */
    getDungeonTransportNavigation(dungeonTransportId) {
        return this._options.dungeonTransportNavigation?.[dungeonTransportId] ?? null;
    }

    /**
     * The transport the page was opened on, to centre the map on once the transports have loaded.
     *
     * @returns {Number|null}
     */
    getFocusedDungeonTransportId() {
        return this._options.focusedDungeonTransportId ?? null;
    }

    /**
     *
     * @returns {[]}
     */
    getMountableAreas() {
        return this._options.dungeon.mountableAreas;
    }

    /**
     * The mapper-defined enemy forces checkpoints (e.g. corridors) of this dungeon.
     * @returns {[]}
     */
    getEnemyForcesCheckpoints() {
        return this._options.dungeon.enemyForcesCheckpoints ?? [];
    }

    /**
     *
     * @returns {[]}
     */
    getFloorUnions() {
        return this._options.dungeon.floorUnions;
    }

    /**
     *
     * @returns {[]}
     */
    getFloorUnionAreas() {
        return this._options.dungeon.floorUnionAreas;
    }

    /**
     *
     * @returns {[]}
     */
    getNpcs() {
        return this._options.dungeonNpcs;
    }

    /**
     * @param {Number} npcId
     * @returns {import('../../types/mapping.d.ts').Npc|null}
     */
    findNpcById(npcId) {
        let result = null;

        for (let i = 0; i < this._options.dungeonNpcs.length; i++) {
            if (this._options.dungeonNpcs[i].id === npcId) {
                result = this._options.dungeonNpcs[i];
                break;
            }
        }

        return result;
    }

    /**
     *
     * @param {Object} npc
     * @param {Number} gameVersionId
     * @returns {Object}
     */
    _getNpcHealthObj(npc, gameVersionId = null) {
        let mapContext = getState().getMapContext();
        gameVersionId = gameVersionId ?? mapContext.getMappingVersion().game_version.id;

        let result = null;
        for (let index in npc.npc_healths) {
            let health = npc.npc_healths[index];
            if (health.game_version_id === gameVersionId) {
                result = health;
                break;
            }
        }

        return result;
    }

    /**
     *
     * @param {Object} npc
     * @param {Boolean} usePercentage
     * @param {Number} gameVersionId
     * @returns {Number}
     */
    getNpcHealth(npc, usePercentage = true, gameVersionId = null) {

        let npcHealthObj = this._getNpcHealthObj(npc, gameVersionId);

        let result = -1;
        if (npcHealthObj !== null) {
            let healthValue = npcHealthObj.health;
            if (usePercentage && typeof npc.percentage !== 'undefined') {
                healthValue = (healthValue * npc.percentage) / 100;
            }

            result = healthValue;
        }

        return result;
    }

    /**
     * Get the health percentage of an NPC. Some NPCs start with low health, this allows you to account for that.
     * @param {Object} npc
     * @returns {Number}
     */
    getNpcHealthPercentage(npc) {
        let npcHealthObj = this._getNpcHealthObj(npc);

        let result = 100;
        if (npcHealthObj !== null) {
            result = npcHealthObj.percentage ?? 100;
        }

        return result;
    }

    /**
     *
     * @returns {Number}
     */
    getMinEnemySizeDefault() {
        return this._options.minEnemySizeDefault;
    }

    /**
     *
     * @returns {Number}
     */
    getMaxEnemySizeDefault() {
        return this._options.maxEnemySizeDefault;
    }

    /**
     *
     * @returns {*}
     */
    getEchoChannelName() {
        return this._options.echoChannelName;
    }

    /**
     *
     * @returns {Number}
     */
    getEnemyForcesRequired() {
        return this._options.mappingVersion.enemy_forces_required;
    }

    /**
     *
     * @returns {Number}
     */
    getEnemyForcesRequiredTeeming() {
        return this._options.mappingVersion.enemy_forces_required_teeming;
    }

    /**
     *
     * @returns {Number}
     */
    getEnemyForcesShrouded() {
        return this._options.mappingVersion.enemy_forces_shrouded;
    }

    /**
     *
     * @returns {Number}
     */
    getEnemyForcesShroudedZulGamux() {
        return this._options.mappingVersion.enemy_forces_shrouded_zul_gamux;
    }

    /**
     *
     * @param {Number} difficulty
     * @returns [{npc_id: Number, count: Number}]
     */
    getDungeonSpeedrunRequiredNpcs(difficulty) {
        return this._options.dungeon.dungeon_speedrun_required_npcs
            .filter(requiredNpc => requiredNpc.difficulty === difficulty);
    }

    /**
     *
     * @returns {Boolean}
     */
    isDungeonSpeedrunEnabled() {
        return this._options.dungeon.speedrun_enabled;
    }

    /**
     *
     * @returns {{id: Number, dungeon_id: Number, version: Number, facade_enabled: Boolean}}
     */
    getDungeonLatestMappingVersion() {
        return this._options.dungeon.latestMappingVersion;
    }

    /**
     *
     * @returns {import('../../types/mapping.d.ts').MappingVersion}
     */
    getMappingVersion() {
        return this._options.mappingVersion;
    }

    /**
     *
     * @returns {String}
     */
    getMappingVersionUpgradeUrl() {
        return this._options.mappingVersionUpgradeUrl;
    }

    /**
     * True if the route being viewed is a mapping version upgrade draft of another route.
     * @returns {Boolean}
     */
    isUpgradeDraft() {
        return this._options.isUpgradeDraft === true;
    }

    /**
     * True if an upgrade draft was created for the route being viewed.
     * @returns {Boolean}
     */
    hasUpgradeDraft() {
        return this._options.hasUpgradeDraft === true;
    }

    /**
     * The title of the route this draft upgrades, or null if this route is not a draft.
     * @returns {?String}
     */
    getUpgradeOfDungeonRouteTitle() {
        return this._options.upgradeOfDungeonRouteTitle ?? null;
    }

    /**
     * The edit url of the route this draft upgrades, or null if this route is not a draft.
     * @returns {?String}
     */
    getUpgradeOfDungeonRouteEditUrl() {
        return this._options.upgradeOfDungeonRouteEditUrl ?? null;
    }

    /**
     * Null unless the route being viewed is an upgrade draft.
     * @returns {?String}
     */
    getMappingVersionUpgradeApplyUrl() {
        return this._options.mappingVersionUpgradeApplyUrl ?? null;
    }

    /**
     * Null unless the route being viewed is an upgrade draft.
     * @returns {?String}
     */
    getMappingVersionUpgradeDiscardUrl() {
        return this._options.mappingVersionUpgradeDiscardUrl ?? null;
    }

    /**
     *
     * @returns {Number}
     */
    getNpcsMinHealth() {
        return this._options.npcsMinHealth;
    }

    /**
     *
     * @returns {Number}
     */
    getNpcsMaxHealth() {
        return this._options.npcsMaxHealth;
    }

    /**
     *
     * @param {Number} gameVersionId
     * @returns {Object|null}
     */
    getGameVersionById(gameVersionId) {
        let gameVersions = this._options.static.gameVersions;
        for (let i = 0; i < gameVersions.length; i++) {
            if (gameVersions[i].id === gameVersionId) {
                return gameVersions[i];
            }
        }
        return null;
    }
}
