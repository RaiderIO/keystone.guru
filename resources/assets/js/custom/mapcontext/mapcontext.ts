import {c} from '../constants.ts';
import {Signalable} from '../signalable.ts';
import type {
    CharacterClass,
    CharacterClassSpecialization,
    Dungeon,
    DungeonSpeedrunRequiredNpc,
    Faction,
    Floor,
    FloorUnion,
    FloorUnionArea,
    GameVersion,
    MappingVersion,
    Npc,
    NpcEnemyForces,
    NpcHealth,
    RaidMarker,
} from '../../types/mapping.d.ts';
import type {RemoteMapObject} from '../mapobjectgroups/mapobjectgroup.ts';
import type {NpcWorthScore} from '../models/enemy.ts';
import type {MapIconTypeRemoteObject} from '../models/static/mapicontype.ts';
import type {SpellRemoteObject} from '../models/static/spell.ts';

export interface SelectValue {
    id: number;
    name: string;
}

export interface DungeonStartNavigation {
    backLink: boolean;
    dungeonName: string;
    url: string;
}

export interface DungeonTransportNavigation {
    dungeonName: string;
    url: string;
}

/** A spell whose icon can be put in a text on the map, see MDTMapTextSpells.php */
export interface MapTextSpell {
    id: number;
    name: string;
    /** Only when the name is another in the user's language */
    english_name?: string;
    category: string;
    /** The key of its class, or null when it is of none */
    class: string | null;
    icon_url: string;
}

/** The `static` part of the payload, see MapContextStaticData.php */
export interface MapContextStaticOptions {
    mapIconTypes: MapIconTypeRemoteObject[];
    unknownMapIconType: MapIconTypeRemoteObject;
    awakenedObeliskGatewayMapIconType: MapIconTypeRemoteObject;
    classColors: string[];
    characterClasses: CharacterClass[];
    characterClassSpecializations: CharacterClassSpecialization[];
    raidMarkers: RaidMarker[];
    factions: Faction[];
    publishStates: {id: number, key: string, name: string}[];
    gameVersions: GameVersion[];
    selectableSpells: SpellRemoteObject[];
    mapTextSpells: MapTextSpell[];
    spellSchools: Record<string, string | number>;
    spellMissTypes: Record<string, string | number>;
    spellDispelTypes: string[];
    bloodlustySpellIds: number[];
}

/** The `dungeon` part of the payload, see MapContextMappingVersionData.php */
export interface MapContextDungeonOptions extends Dungeon {
    speedrun_enabled: boolean;
    dungeon_speedrun_required_npcs: DungeonSpeedrunRequiredNpc[];
    latestMappingVersion: {id: number, dungeon_id: number, version: number, facade_enabled: boolean};
    enemies: RemoteMapObject[];
    enemyPacks: RemoteMapObject[];
    enemyPatrols: RemoteMapObject[];
    mapIcons: RemoteMapObject[];
    dungeonFloorSwitchMarkers: RemoteMapObject[];
    dungeonStarts: RemoteMapObject[];
    dungeonTransports?: RemoteMapObject[];
    mountableAreas: RemoteMapObject[];
    enemyForcesCheckpoints?: RemoteMapObject[];
    floorUnions: FloorUnion[];
    floorUnionAreas: FloorUnionArea[];
}

/** What every map context is constructed with; empty values are left out of the payload (see MapContextBase.php) */
export interface MapContextOptions {
    environment: string;
    type: string;
    echoChannelName: string;
    static: MapContextStaticOptions;
    dungeon: MapContextDungeonOptions;
    mappingVersion: MappingVersion;
    visibleFloors: Floor[];
    dungeonNpcs: Npc[];
    dungeonSpells: SpellRemoteObject[];
    npcEnemyForces: {id: number, enemy_forces: NpcEnemyForces | null}[];
    npcWorthScores?: Record<number, NpcWorthScore[]>;
    npcsMinHealth: number;
    npcsMaxHealth: number;
    minEnemySizeDefault: number;
    maxEnemySizeDefault: number;
    faction: string;
    teeming: boolean;
    dungeonStartNavigation?: Record<number, DungeonStartNavigation>;
    dungeonTransportNavigation?: Record<number, DungeonTransportNavigation>;
    focusedDungeonTransportId?: number | null;
    mappingVersionUpgradeUrl: string;
    isUpgradeDraft?: boolean;
    hasUpgradeDraft?: boolean;
    upgradeOfDungeonRouteTitle?: string | null;
    upgradeOfDungeonRouteEditUrl?: string | null;
    mappingVersionUpgradeApplyUrl?: string | null;
    mappingVersionUpgradeDiscardUrl?: string | null;
}

export class MapContext extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        TEEMING_CHANGED: 'teeming:changed',
        DUNGEONDIFFICULTY_CHANGED: 'dungeondifficulty:changed',
        SEASONALINDEX_CHANGED: 'seasonalindex:changed',
        NPC_ADDED: 'npc:added',
        NPC_REMOVED: 'npc:removed',
    });

    declare _options: MapContextOptions;
    declare mapIconTypes: MapIconType[];
    /** Keyed by spell id */
    declare spells: Spell[];
    declare unknownMapIconType: MapIconType;
    declare awakenedObeliskGatewayMapIconType: MapIconType;
    declare floorSelectValues: SelectValue[];

    constructor(options: MapContextOptions) {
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

    getEnvironment(): string {
        return this._options.environment;
    }

    /**
     * Always return false in a context where affixes are not known
     */
    hasAffix(affix: string): boolean {
        return false;
    }

    getStaticMapIconTypes(): MapIconType[] {
        return this.mapIconTypes;
    }

    /**
     * Get the Map Icon Type for an ID in the MAP_ICON_TYPES array.
     */
    getMapIconType(mapIconTypeId: number): MapIconType {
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
     */
    getMapIconTypeByKey(mapIconTypeKey: string): MapIconType {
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
     */
    getUnknownMapIconType(): MapIconType {
        return this.unknownMapIconType;
    }

    /**
     * Gets the map icon when clicking the obelisk to place a gateway.
     */
    getAwakenedObeliskGatewayMapIconType(): MapIconType {
        return this.awakenedObeliskGatewayMapIconType;
    }

    getSpells(): Spell[] {
        return this.spells;
    }

    findSpellById(spellId: number): Spell | null {
        return this.spells[spellId] ?? null;
    }

    getStaticMapTextSpells(): MapTextSpell[] {
        return this._options.static.mapTextSpells;
    }

    findStaticMapTextSpellById(spellId: number): MapTextSpell | null {
        return this._options.static.mapTextSpells.find((spell) => spell.id === spellId) ?? null;
    }

    getDungeonSpells(): SpellRemoteObject[] {
        return this._options.dungeonSpells;
    }

    /**
     * Get all the colors of all current classes.
     */
    getStaticClassColors(): string[] {
        return this._options.static.classColors;
    }

    getStaticCharacterClasses(): CharacterClass[] {
        return this._options.static.characterClasses;
    }

    getStaticCharacterClassSpecializations(): CharacterClassSpecialization[] {
        return this._options.static.characterClassSpecializations;
    }

    getStaticRaidMarkers(): RaidMarker[] {
        return this._options.static.raidMarkers;
    }

    getStaticFactions(): Faction[] {
        return this._options.static.factions;
    }

    getStaticPublishStates(): MapContextStaticOptions['publishStates'] {
        return this._options.static.publishStates;
    }

    getStaticSpellSchools(): Record<string, string | number> {
        return this._options.static.spellSchools;
    }

    getStaticSpellMissTypes(): Record<string, string | number> {
        return this._options.static.spellMissTypes;
    }

    getStaticSpellDispelTypes(): string[] {
        return this._options.static.spellDispelTypes;
    }

    /**
     * The ids of the spells that count as a Bloodlust.
     */
    getStaticBloodlustySpellIds(): number[] {
        return this._options.static.bloodlustySpellIds;
    }

    getType(): string {
        return this._options.type;
    }

    getFaction(): string {
        return this._options.faction;
    }

    setFaction(faction: string) {
        this._options.faction = faction;
    }

    getTeeming(): boolean {
        return this._options.teeming;
    }

    setTeeming(teeming: boolean) {
        this._options.teeming = teeming;

        // Let everyone know it's changed
        this.signal(MapContext.SIGNALS.TEEMING_CHANGED, {teeming: this._options.teeming});
    }

    /**
     * Finds a floor by id.
     */
    getFloorByIndex(index: number): Floor | false {
        console.assert(this instanceof MapContext, 'this is not a MapContext', this);
        let result: Floor | false = false;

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
     */
    getFloorById(floorId: number): Floor | false {
        console.assert(this instanceof MapContext, 'this is not a MapContext', this);
        let result: Floor | false = false;

        for (let i = 0; i < this._options.visibleFloors.length; i++) {
            let floor = this._options.visibleFloors[i];
            if (floor.id === floorId) {
                result = floor;
                break;
            }
        }

        return result;
    }

    getFloorSelectValues(excludeFloorId: number | null = null): SelectValue[] {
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
     */
    getDefaultFloor(): Floor {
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

    getVisibleFloors(): Floor[] {
        return this._options.visibleFloors;
    }

    getDungeon(): MapContextDungeonOptions {
        return this._options.dungeon;
    }

    getGameVersion(): GameVersion {
        return this._options.mappingVersion.game_version;
    }

    getEnemies(): RemoteMapObject[] {
        return this._options.dungeon.enemies;
    }

    getEnemyPacks(): RemoteMapObject[] {
        return this._options.dungeon.enemyPacks;
    }

    getEnemyPatrols(): RemoteMapObject[] {
        return this._options.dungeon.enemyPatrols;
    }

    getMapIcons(): RemoteMapObject[] {
        return this._options.dungeon.mapIcons;
    }

    getDungeonFloorSwitchMarkers(): RemoteMapObject[] {
        return this._options.dungeon.dungeonFloorSwitchMarkers;
    }

    getDungeonStarts(): RemoteMapObject[] {
        return this._options.dungeon.dungeonStarts;
    }

    getDungeonTransports(): RemoteMapObject[] {
        return this._options.dungeon.dungeonTransports ?? [];
    }

    /**
     * The combat-log worth score of an NPC in one key level bracket: the bracket holding the key level when one is
     * given, otherwise the bracket with the most logged runs.
     */
    getNpcWorthScore(npcId: number, keyLevel: number | null = null): NpcWorthScore | null {
        let brackets = (this._options.npcWorthScores ?? {} as Record<number, NpcWorthScore[]>)[npcId] ?? [];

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
     */
    getDungeonStartNavigation(dungeonStartId: number): DungeonStartNavigation | null {
        return this._options.dungeonStartNavigation?.[dungeonStartId] ?? null;
    }

    /**
     * Where clicking the transport leads in another dungeon, or null when it leads nowhere (or this context does not
     * navigate).
     */
    getDungeonTransportNavigation(dungeonTransportId: number): DungeonTransportNavigation | null {
        return this._options.dungeonTransportNavigation?.[dungeonTransportId] ?? null;
    }

    /**
     * The transport the page was opened on, to centre the map on once the transports have loaded.
     */
    getFocusedDungeonTransportId(): number | null {
        return this._options.focusedDungeonTransportId ?? null;
    }

    getMountableAreas(): RemoteMapObject[] {
        return this._options.dungeon.mountableAreas;
    }

    /**
     * The mapper-defined enemy forces checkpoints (e.g. corridors) of this dungeon.
     */
    getEnemyForcesCheckpoints(): RemoteMapObject[] {
        return this._options.dungeon.enemyForcesCheckpoints ?? [];
    }

    getFloorUnions(): FloorUnion[] {
        return this._options.dungeon.floorUnions;
    }

    getFloorUnionAreas(): FloorUnionArea[] {
        return this._options.dungeon.floorUnionAreas;
    }

    getNpcs(): Npc[] {
        return this._options.dungeonNpcs;
    }

    findNpcById(npcId: number): Npc | null {
        let result = null;

        for (let i = 0; i < this._options.dungeonNpcs.length; i++) {
            if (this._options.dungeonNpcs[i].id === npcId) {
                result = this._options.dungeonNpcs[i];
                break;
            }
        }

        return result;
    }

    _getNpcHealthObj(npc: Npc, gameVersionId: number | null = null): NpcHealth | null {
        let mapContext = getState().getMapContext();
        gameVersionId = gameVersionId ?? mapContext.getMappingVersion().game_version.id;

        let result = null;
        for (let index in npc.npc_healths!) {
            let health = npc.npc_healths![index];
            if (health.game_version_id === gameVersionId) {
                result = health;
                break;
            }
        }

        return result;
    }

    getNpcHealth(npc: Npc, usePercentage: boolean = true, gameVersionId: number | null = null): number {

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
     */
    getNpcHealthPercentage(npc: Npc): number {
        let npcHealthObj = this._getNpcHealthObj(npc);

        let result = 100;
        if (npcHealthObj !== null) {
            result = npcHealthObj.percentage ?? 100;
        }

        return result;
    }

    getMinEnemySizeDefault(): number {
        return this._options.minEnemySizeDefault;
    }

    getMaxEnemySizeDefault(): number {
        return this._options.maxEnemySizeDefault;
    }

    getEchoChannelName(): string {
        return this._options.echoChannelName;
    }

    getEnemyForcesRequired(): number {
        return this._options.mappingVersion.enemy_forces_required;
    }

    getEnemyForcesRequiredTeeming(): number {
        return this._options.mappingVersion.enemy_forces_required_teeming;
    }

    getEnemyForcesShrouded(): number {
        return this._options.mappingVersion.enemy_forces_shrouded;
    }

    getEnemyForcesShroudedZulGamux(): number {
        return this._options.mappingVersion.enemy_forces_shrouded_zul_gamux;
    }

    /**
     */
    getDungeonSpeedrunRequiredNpcs(difficulty: number | null): DungeonSpeedrunRequiredNpc[] {
        return this._options.dungeon.dungeon_speedrun_required_npcs
            .filter(requiredNpc => requiredNpc.difficulty === difficulty);
    }

    isDungeonSpeedrunEnabled(): boolean {
        return this._options.dungeon.speedrun_enabled;
    }

    getDungeonLatestMappingVersion(): MapContextDungeonOptions['latestMappingVersion'] {
        return this._options.dungeon.latestMappingVersion;
    }

    getMappingVersion(): MappingVersion {
        return this._options.mappingVersion;
    }

    getMappingVersionUpgradeUrl(): string {
        return this._options.mappingVersionUpgradeUrl;
    }

    /**
     * True if the route being viewed is a mapping version upgrade draft of another route.
     */
    isUpgradeDraft(): boolean {
        return this._options.isUpgradeDraft === true;
    }

    /**
     * True if an upgrade draft was created for the route being viewed.
     */
    hasUpgradeDraft(): boolean {
        return this._options.hasUpgradeDraft === true;
    }

    /**
     * The title of the route this draft upgrades, or null if this route is not a draft.
     */
    getUpgradeOfDungeonRouteTitle(): string | null {
        return this._options.upgradeOfDungeonRouteTitle ?? null;
    }

    /**
     * The edit url of the route this draft upgrades, or null if this route is not a draft.
     */
    getUpgradeOfDungeonRouteEditUrl(): string | null {
        return this._options.upgradeOfDungeonRouteEditUrl ?? null;
    }

    /**
     * Null unless the route being viewed is an upgrade draft.
     */
    getMappingVersionUpgradeApplyUrl(): string | null {
        return this._options.mappingVersionUpgradeApplyUrl ?? null;
    }

    /**
     * Null unless the route being viewed is an upgrade draft.
     */
    getMappingVersionUpgradeDiscardUrl(): string | null {
        return this._options.mappingVersionUpgradeDiscardUrl ?? null;
    }

    getNpcsMinHealth(): number {
        return this._options.npcsMinHealth;
    }

    getNpcsMaxHealth(): number {
        return this._options.npcsMaxHealth;
    }

    getGameVersionById(gameVersionId: number): GameVersion | null {
        let gameVersions = this._options.static.gameVersions;
        for (let i = 0; i < gameVersions.length; i++) {
            if (gameVersions[i].id === gameVersionId) {
                return gameVersions[i];
            }
        }
        return null;
    }
}
