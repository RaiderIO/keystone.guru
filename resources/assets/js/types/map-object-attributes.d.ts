/**
 * Fields a map object gets from its Attribute list: MapObject assigns them by name at runtime, so
 * checkJs cannot see them on the class.
 */

export {};

declare module '../custom/models/path.js' {
    interface Path {
        linked_awakened_obelisk_id: number | null;
    }
}

declare module '../custom/models/icon.js' {
    interface Icon {
        lat: number;
        lng: number;
    }
}

declare module '../custom/admin/adminfloorunion.js' {
    interface FloorUnion {
        target_floor_id: number;
        size: number;
        rotation: number;
    }
}
