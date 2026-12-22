import {Signalable} from '../signalable.ts';
import {sanitizeHexColor} from '../colorutil.ts';

/** @typedef {import('../../types/echo.d.ts').EchoMember} EchoMember */
/** @typedef {import('../../types/mapping.d.ts').Floor} Floor */

export class EchoUser extends Signalable {

    /**
     *
     * @param {DungeonMap} map
     * @param {EchoMember} user
     */
    constructor(map, user) {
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
        /** @type UserMousePositionMapObjectGroup */
        let userMousePositionMapObjectGroup = this.map.mapObjectGroupManager.getUserMousePositionMapObjectGroup();
        this.mapobject = userMousePositionMapObjectGroup.createNewUserMousePosition(this);
    }

    /**
     * Adjust the viewport of the current map to whatever this user is viewing.
     */
    adjustViewportToThisUser() {
        // Only if their last center and zoom are known
        if (this.getCenter() !== null && this.getZoom() !== null) {
            /** @type {L.LatLngTuple} */
            let center = [this.getCenter().lat, this.getCenter().lng];

            // If we need to change floors, do so, otherwise change immediately
            if (this.getFloorId() !== null && this.getFloorId() !== /** @type {Floor} */ (getState().getCurrentFloor()).id) {
                getState().setFloorId(this.getFloorId(), center, this.getZoom());
            } else {
                this.map.leafletMap.setView(center, this.getZoom());
            }
        }
    }

    /**
     * @returns {string}
     */
    getPublicKey() {
        return this.public_key;
    }

    /**
     * @returns {string}
     */
    getName() {
        return this.name;
    }

    /**
     * @returns {string}
     */
    getInitials() {
        return this.initials;
    }

    /**
     * @returns {string}
     */
    getColor() {
        return this.color;
    }

    /**
     *
     * @param {string} color
     */
    setColor(color) {
        this.color = sanitizeHexColor(color);
    }

    /**
     * @returns {string}
     */
    getAvatarUrl() {
        return this.avatar_url;
    }

    /**
     * @returns {boolean}
     */
    getAnonymous() {
        return this.anonymous;
    }

    /**
     * @returns {string}
     */
    getUrl() {
        return this.url;
    }

    /**
     *
     * @returns {L.LatLng|null}
     */
    getCenter() {
        return this.center;
    }

    /**
     *
     * @param center
     */
    setCenter(center) {
        this.center = center;
    }

    /**
     *
     * @returns {Number|null}
     */
    getZoom() {
        return this.zoom;
    }

    /**
     *
     * @param {Number} zoom
     */
    setZoom(zoom) {
        this.zoom = zoom;
    }

    /**
     *
     * @returns {Number|null}
     */
    getFloorId() {
        return this.floor_id;
    }

    /**
     *
     * @param {Number} floorId
     */
    setFloorId(floorId) {
        this.floor_id = floorId;
    }

    /**
     *
     * @param {Boolean} following
     */
    setFollowing(following) {
        this.following = following;
    }

    /**
     * @returns {Boolean}
     */
    getFollowing() {
        return this.following;
    }


    cleanup() {
        super.cleanup();

        this.mapobject.localDelete();
        this.mapobject.cleanup();
    }
}
