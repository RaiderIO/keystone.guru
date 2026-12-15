/**
 * Shapes of the mapping rows the map context payload carries (see MapContextService.php), as far as
 * the typed custom/ modules read them.
 */

export interface Floor {
    id: number;
    name?: string;
    facade?: boolean;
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
