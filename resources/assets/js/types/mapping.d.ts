/**
 * Shapes of the mapping rows the map context payload carries (see MapContextService.php), as far as
 * the typed custom/ modules read them.
 */

export interface Floor {
    id: number;
    name?: string;
    facade?: boolean;
    facade_navigation?: boolean;
    ingame_min_x: number;
    ingame_max_x: number;
    ingame_min_y: number;
    ingame_max_y: number;
    enemy_pack_margin?: number | null;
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
}

export interface GameVersion {
    id: number;
    key: string;
}

export interface MappingVersion {
    id: number;
    dungeon_id: number;
    version: number;
    facade_enabled: boolean;
    game_version: GameVersion;
}
