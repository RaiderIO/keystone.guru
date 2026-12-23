/**
 * Shapes of the mapping rows the map context payload carries (see MapContextService.php), as far as
 * the typed custom/ modules read them.
 */

export interface Dungeon {
    id: number;
    key: string;
    expansion?: {key: string};
    mdt_supported?: boolean;
}

export interface Floor {
    id: number;
    index?: number;
    zoom_max?: number | null;
    name: string;
    facade?: boolean;
    facade_navigation?: boolean;
    default?: boolean | number;
    ingame_min_x: number;
    ingame_max_x: number;
    ingame_min_y: number;
    ingame_max_y: number;
    enemy_pack_margin?: number | null;
    min_enemy_size?: number | null;
    max_enemy_size?: number | null;
    percentage_display_zoom?: number | null;
}

export interface Vertex {
    lat: number;
    lng: number;
}

export interface FloorUnion {
    id: number;
    floor_id: number;
    target_floor_id: number;
    lat: number;
    lng: number;
    size: number;
    rotation: number;
    target_floor?: Floor | null;
    floor_union_areas?: FloorUnionArea[];
}

/**
 * Either a payload row, which carries its polygon as vertices_json, or a live mapping editor
 * object, which reports its current polygon through getVertices().
 */
export interface FloorUnionArea {
    id?: number;
    floor_union_id: number;
    vertices_json?: string;
    getVertices?: () => Vertex[];
    _cachedVertices?: Vertex[];
}

export interface NpcEnemyForces {
    enemy_forces: number;
    enemy_forces_teeming: number | null;
}

export interface NpcHealth {
    game_version_id: number;
    health: number;
    percentage: number | null;
}

export interface Npc {
    id: number;
    name: string;
    dungeon_id: number;
    classification_id: number;
    npc_type_id: number;
    aggressiveness: string;
    dangerous: boolean;
    class: {key: string} | null;
    type: {type: string};
    runs_away_in_fear: number;
    enemy_forces: NpcEnemyForces | null;
    npc_bolstering_whitelists?: {whitelist_npc: {name: string}}[];
    spell_ids?: number[];
    truesight: boolean;
    enemy_portrait_url: string;
    npc_healths?: NpcHealth[];
    /** Set on a copy of the row for an NPC that has only part of its health */
    percentage?: number;
}

export interface DungeonSpeedrunRequiredNpc {
    id: number;
    floor_id: number;
    difficulty: number;
    count: number;
    dungeon_speedrun_required_npc_npcs: {npc_id: number}[];
}

export interface Faction {
    id: number;
    key: string;
    name: string;
    color: string;
    icon_url: string;
}

export interface CharacterClass {
    id: number;
    class_id: number;
    key: string;
    name: string;
    color: string;
    icon_url: string;
}

export interface CharacterClassSpecialization {
    id: number;
    character_class_id: number;
    specialization_id: number;
    key: string;
    name: string;
    icon_url: string;
}

export interface RaidMarker {
    id: number;
    key: string;
    name: string;
}

export interface GameVersion {
    id: number;
    key: string;
    name?: string;
}

export interface MappingVersion {
    id: number;
    dungeon_id: number;
    version: number;
    facade_enabled: boolean;
    timer_max_seconds: number;
    enemy_forces_required: number;
    enemy_forces_required_teeming: number;
    enemy_forces_shrouded: number;
    enemy_forces_shrouded_zul_gamux: number;
    game_version: GameVersion;
}

export interface AffixGroup {
    id: number;
    seasonal_index?: number | null;
}

export interface Season {
    id: number;
    expansion: {key: string};
    key_level_min: number;
    key_level_max: number;
    dungeons: {id: number}[];
    season_dungeons: {dungeon_id: number}[];
    affix_groups: AffixGroup[];
}
