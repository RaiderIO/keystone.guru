/**
 * Shapes of mapping rows as far as the typed custom/ modules read them, for rows no single payload defines. What the
 * cached parts of the map context send is in map-payload.d.ts.
 */

import type {FloorUnionPayload, NpcEnemyForcesPayload, NpcPayload} from './map-payload.d.ts';

export interface Floor {
    id: number;
    index?: number;
    zoom_max?: number | null;
    name: string;
    facade?: number;
    facade_navigation?: number;
    default?: number;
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

/** Either a payload row or a live mapping editor object, which has no nested rows */
export type FloorUnion = Pick<FloorUnionPayload, 'id' | 'floor_id' | 'target_floor_id' | 'lat' | 'lng' | 'size' | 'rotation'>
    & Partial<Pick<FloorUnionPayload, 'target_floor' | 'floor_union_areas'>>;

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

/** An NPC of the payload, as the map context keeps it */
export interface Npc extends NpcPayload {
    enemy_forces: NpcEnemyForcesPayload | null;
    /** Set on a copy of the row for an NPC that has only part of its health */
    percentage?: number;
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
