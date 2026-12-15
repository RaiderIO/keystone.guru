export interface MapIconTypeRemoteObject {
    id: number;
    key: string;
    name: string;
    width: number;
    height: number;
    admin_only: number;
    icon_url: string;
}

export class MapIconType {
    id: number;
    key: string;
    name: string;
    width: number;
    height: number;
    admin_only: boolean;
    icon_url: string;
    // Rendered by Icon the first time an editable type is listed in its select
    declare html?: string;

    constructor(remoteObject: MapIconTypeRemoteObject) {
        console.assert(remoteObject instanceof Object, 'Passed remoteObject is not an Object!', remoteObject);

        this.id = remoteObject.id;
        this.key = remoteObject.key;
        this.name = remoteObject.name;
        this.width = remoteObject.width;
        this.height = remoteObject.height;
        this.admin_only = remoteObject.admin_only === 1;
        this.icon_url = remoteObject.icon_url;
    }

    /**
     * Checks if this map icon type is an awakened obelisk or not.
     */
    isAwakenedObelisk(): boolean {
        return this.id >= 17 && this.id <= 20;
    }

    isEditable(): boolean {
        return (getState().isMapAdmin()) || !this.admin_only;
    }

    isDeletable(): boolean {
        return this.isEditable();
    }
}
