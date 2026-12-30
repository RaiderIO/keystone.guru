/**
 * What the server sends in the cached parts of the map context: every key of every object, also the ones the
 * front-end does not read. MapContextPayloadTypesTest.php reads this file and compares it with the real payload, so
 * keep to what it understands: one `key: type;` per line, where a type is number, string, boolean, null, an interface
 * of this file, a list of one of those (`X[]`), or a union of them.
 *
 * `key?` is left out of some objects, `| null` is always sent but may be empty.
 */

/** MapContextDungeonData.php: `dungeonNpcs` and `dungeonSpells` of the map context */
export interface MapContextDungeonDataPayload {
    dungeonNpcs: NpcPayload[];
    dungeonSpells: SpellPayload[];
}

/** MapContextMappingVersionData.php */
export interface MapContextMappingVersionDataPayload {
    mappingVersion: MappingVersionPayload;
    dungeon: DungeonPayload;
    npcEnemyForces: NpcWithEnemyForcesPayload[];
    minEnemySizeDefault: number;
    maxEnemySizeDefault: number;
    npcsMinHealth: number;
    npcsMaxHealth: number;
}

export interface NpcAttributesPayload {
    id: number;
    game_version_id: number;
    classification_id: number;
    npc_type_id: number;
    npc_class_id: number;
    name: string;
    aggressiveness: string;
    dangerous: number;
    truesight: number;
    bursting: number;
    bolstering: number;
    sanguine: number;
    runs_away_in_fear: number;
    enemy_portrait_url: string;
}

export interface NpcPayload extends NpcAttributesPayload {
    type: NpcTypePayload;
    class: NpcClassPayload;
    spell_ids: number[];
    npc_healths: NpcHealthPayload[];
    npc_bolstering_whitelists: NpcBolsteringWhitelistPayload[];
}

export interface NpcTypePayload {
    id: number;
    type: string;
}

export interface NpcClassPayload {
    name: string;
    key: string;
}

export interface NpcHealthPayload {
    id: number;
    npc_id: number;
    game_version_id: number;
    health: number;
    percentage: number | null;
}

export interface NpcBolsteringWhitelistPayload {
    id: number;
    npc_id: number;
    whitelist_npc_id: number;
    whitelist_npc: WhitelistNpcPayload;
}

export interface WhitelistNpcPayload extends NpcAttributesPayload {
    display_id: number | null;
    encounter_id: number | null;
    level: number | null;
    mdt_scale: number | null;
    wowhead_url: string;
}

export interface SpellPayload {
    id: number;
    game_version_id: number;
    category: string | null;
    cooldown_group: string | null;
    dispel_type: string;
    mechanic: string | null;
    icon_name: string;
    name: string;
    damage_multiplier: number | null;
    healing_multiplier: number | null;
    schools_mask: number;
    miss_types_mask: number;
    counters_mask: number;
    bypasses_immunities_mask: number;
    aura: boolean;
    cast_time: number | null;
    duration: number | null;
    cooldown_ms: number | null;
    charges: number | null;
    charge_cooldown_ms: number | null;
    cooldown_source: string | null;
    hidden_on_map: boolean;
    visibility_set_by_admin_at: string | null;
    duplicate_of_spell_id: number | null;
    characteristic_id: number | null;
    is_pvp_talent: boolean;
    icon_url: string;
    wowhead_url: string;
    wowhead_tooltip_data: string | null;
}

export interface NpcWithEnemyForcesPayload {
    id: number;
    enemy_forces: NpcEnemyForcesPayload | null;
}

export interface NpcEnemyForcesPayload {
    id: number;
    npc_id: number;
    mapping_version_id: number;
    enemy_forces: number;
    enemy_forces_teeming: number | null;
}

export interface LatestMappingVersionPayload {
    id: number;
    game_version_id: number;
    dungeon_id: number;
    version: number;
    enemy_forces_required: number;
    enemy_forces_required_teeming: number | null;
    enemy_forces_shrouded: number | null;
    enemy_forces_shrouded_zul_gamux: number | null;
    timer_max_seconds: number;
    facade_enabled: number;
    mdt_mapping_hash: string | null;
    mdt_addon_version: number | null;
    mdt_changes_pending: boolean;
}

export interface MappingVersionPayload extends LatestMappingVersionPayload {
    game_version: GameVersionPayload;
}

export interface GameVersionPayload {
    id: number;
    expansion_id: number;
    retired_into_game_version_id: number | null;
    parent_game_version_id: number | null;
    key: string;
    display_order: number;
    name: string;
    description: string;
    has_seasons: number;
    has_compendium: boolean;
    expansion: ExpansionPayload;
}

export interface ExpansionPayload {
    key: string;
    name: string;
    color: string;
    released_at: string | null;
    active: number;
}

export interface DungeonPayload {
    id: number;
    expansion_id: number;
    zone_id: number;
    map_id: number | null;
    instance_id: number | null;
    challenge_mode_id: number | null;
    mdt_id: number;
    raid: number;
    key: string;
    name: string;
    abbreviation: string | null;
    slug: string;
    heatmap_enabled: number;
    speedrun_enabled: number;
    views: number;
    active: number;
    has_wallpaper: number;
    min_suggested_level: number | null;
    max_suggested_level: number | null;
    floor_count: number;
    mdt_supported: boolean;
    expansion: ExpansionPayload;
    dungeon_speedrun_required_npcs: DungeonSpeedrunRequiredNpcPayload[];
    latestMappingVersion: LatestMappingVersionPayload;
    enemies: EnemyPayload[];
    enemyPacks: EnemyPackPayload[];
    enemyPatrols: EnemyPatrolPayload[];
    mapIcons: MapIconPayload[];
    dungeonFloorSwitchMarkers: DungeonFloorSwitchMarkerPayload[];
    dungeonStarts: DungeonStartPayload[];
    dungeonTransports: DungeonTransportPayload[];
    mountableAreas: MountableAreaPayload[];
    enemyForcesCheckpoints: EnemyForcesCheckpointPayload[];
    floorUnions: FloorUnionPayload[];
    floorUnionAreas: FloorUnionAreaPayload[];
}

export interface DungeonSpeedrunRequiredNpcPayload {
    id: number;
    floor_id: number;
    difficulty: number;
    count: number;
    dungeon_speedrun_required_npc_npcs: DungeonSpeedrunRequiredNpcNpcPayload[];
}

export interface DungeonSpeedrunRequiredNpcNpcPayload {
    npc_id: number;
}

export interface EnemyPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    /** The floor the enemy lives on, when the payload is converted to the facade floor */
    source_floor_id?: number;
    enemy_pack_id: number | null;
    enemy_patrol_id: number | null;
    enemy_forces_checkpoint_id: number | null;
    npc_id: number | null;
    mdt_id: number | null;
    mdt_npc_id: number | null;
    exclusive_enemy_id: number | null;
    seasonal_type: string | null;
    seasonal_index: number | null;
    teeming: string | null;
    faction: string;
    required: number;
    skippable: number;
    hyper_respawn: number;
    enemy_forces_override: number | null;
    enemy_forces_override_teeming: number | null;
    dungeon_difficulty: number | null;
    kill_priority: number | null;
    lat: number;
    lng: number;
}

export interface EnemyPackPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    group: number | null;
    teeming: string | null;
    faction: string;
    label: string;
    polyline: PolylinePayload | null;
    enemies: EnemyPackEnemyPayload[];
}

export interface EnemyPackEnemyPayload {
    id: number;
    enemy_pack_id: number;
    npc: null;
}

export interface EnemyPatrolPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    teeming: string | null;
    faction: string;
    polyline: PolylinePayload | null;
}

export interface PolylinePayload {
    color: string;
    color_animated: string | null;
    weight: number;
    vertices_json: string;
}

export interface MapIconPayload {
    id: number;
    mapping_version_id: number | null;
    floor_id: number;
    dungeon_route_id: number | null;
    team_id: number | null;
    map_icon_type_id: number | null;
    linked_awakened_obelisk_id: number | null;
    is_admin: boolean;
    lat: number;
    lng: number;
    comment: string | null;
    permanent_tooltip: number;
    seasonal_index: number | null;
}

export interface DungeonFloorSwitchMarkerPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    /** The floor the marker lives on, when the payload is converted to the facade floor */
    source_floor_id: number | null;
    target_floor_id: number | null;
    linked_dungeon_floor_switch_marker_id: number | null;
    direction: string | null;
    hidden_in_facade: boolean;
    floorCouplingDirection: string;
    lat: number;
    lng: number;
}

export interface DungeonStartPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    target_dungeon_id: number | null;
    lat: number;
    lng: number;
    comment: string | null;
    raid: boolean;
    min_suggested_level: number | null;
    max_suggested_level: number | null;
}

export interface DungeonTransportPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    map_icon_type_id: number;
    linked_dungeon_transport_id: number | null;
    target_dungeon_id: number | null;
    link_key: string | null;
    faction: string;
    path_vertices_json: string | null;
    /** Sent when the mapping version has a facade that this payload is not converted to */
    facade_path_vertices_json?: string | null;
    lat: number;
    lng: number;
    comment: string | null;
}

export interface MountableAreaPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    speed: number | null;
    polyline: PolylinePayload | null;
}

export interface EnemyForcesCheckpointPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    name: string | null;
    lat: number;
    lng: number;
}

export interface FloorUnionPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    target_floor_id: number | null;
    lat: number;
    lng: number;
    size: number;
    rotation: number;
    target_floor: FloorPayload | null;
    floor_union_areas: FloorUnionAreaPayload[];
}

export interface FloorUnionAreaPayload {
    id: number;
    mapping_version_id: number;
    floor_id: number;
    floor_union_id: number;
    vertices_json: string;
}

export interface FloorPayload {
    id: number;
    index: number;
    display_order: number;
    name: string;
    default: number;
    facade: number;
    facade_navigation: number;
    active: number;
    min_enemy_size: number | null;
    max_enemy_size: number | null;
    enemy_pack_margin: number | null;
    percentage_display_zoom: number | null;
    zoom_max: number | null;
    ingame_min_x: number;
    ingame_min_y: number;
    ingame_max_x: number;
    ingame_max_y: number;
}
