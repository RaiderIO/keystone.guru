import {Signalable} from '../signalable.ts';
import {sanitizeHexColor} from '../colorutil.ts';
import type {LatLngLiteral} from 'leaflet';
import type {EchoMember} from '../../types/echo.d.ts';
import type {Floor} from '../../types/mapping.d.ts';

export class EchoUser extends Signalable {

    declare map: DungeonMap;
    declare self: boolean;
    declare public_key: string;
    declare name: string;
    declare initials: string;
    declare color: string;
    declare avatar_url: string | null;
    declare anonymous: boolean;
    declare url: string | undefined;
    declare following: boolean;
    declare center: LatLngLiteral | null;
    declare zoom: number | null;
    declare floor_id: number | null;
    declare mapobject: UserMousePosition;

    constructor(map: DungeonMap, user: EchoMember) {
        super();

        this.map = map;

        // May be unset when not our own user, but this confuses handlebars
        this.self = user.public_key === getState().getUser().public_key;

        this.public_key = user.public_key;
        this.name = user.name;
        this.initials = user.initials;
        this.color = sanitizeHexColor(user.color);
        this.avatar_url = user.avatar_url; // May be null if not set
        this.anonymous = user.anonymous;
        this.url = user.url;

        // May be set if we're following this user
        this.following = false;

        // May be received from this user when available
        this.center = null;
        this.zoom = null;
        this.floor_id = null;

        // Create a map object for this echo user
        let userMousePositionMapObjectGroup = this.map.mapObjectGroupManager.getUserMousePositionMapObjectGroup()!;
        this.mapobject = userMousePositionMapObjectGroup.createNewUserMousePosition(this);
    }

    /**
     * Adjust the viewport of the current map to whatever this user is viewing.
     */
    adjustViewportToThisUser() {
        // Only if their last center and zoom are known
        if (this.getCenter() !== null && this.getZoom() !== null) {
            let center: L.LatLngTuple = [this.getCenter()!.lat, this.getCenter()!.lng];

            // If we need to change floors, do so, otherwise change immediately
            if (this.getFloorId() !== null && this.getFloorId() !== (getState().getCurrentFloor() as Floor).id) {
                getState().setFloorId(this.getFloorId()!, center, this.getZoom()!);
            } else {
                this.map.leafletMap.setView(center, this.getZoom()!);
            }
        }
    }

    getPublicKey(): string {
        return this.public_key;
    }

    getName(): string {
        return this.name;
    }

    getInitials(): string {
        return this.initials;
    }

    getColor(): string {
        return this.color;
    }

    setColor(color: string) {
        this.color = sanitizeHexColor(color);
    }

    getAvatarUrl(): string | null {
        return this.avatar_url;
    }

    getAnonymous(): boolean {
        return this.anonymous;
    }

    getUrl(): string | undefined {
        return this.url;
    }

    getCenter(): LatLngLiteral | null {
        return this.center;
    }

    setCenter(center: LatLngLiteral) {
        this.center = center;
    }

    getZoom(): number | null {
        return this.zoom;
    }

    setZoom(zoom: number) {
        this.zoom = zoom;
    }

    getFloorId(): number | null {
        return this.floor_id;
    }

    setFloorId(floorId: number) {
        this.floor_id = floorId;
    }

    setFollowing(following: boolean) {
        this.following = following;
    }

    getFollowing(): boolean {
        return this.following;
    }


    cleanup() {
        super.cleanup();

        this.mapobject.localDelete();
        this.mapobject.cleanup();
    }
}
