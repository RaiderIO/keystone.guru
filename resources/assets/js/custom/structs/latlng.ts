import {roundHalfAwayFromZero, rotateLatLng} from '../util.ts';
import {MAP_ASPECT_RATIO} from '../constants.ts';
import type {Floor} from '../../types/mapping';

/**
 * A point on a map plane, together with the floor that plane belongs to.
 *
 * 1:1 port of app/Logic/Structs/LatLng.php - keep the two in sync. Like the PHP version, scale()
 * and rotate() mutate this instance and return it; clone() first if you need the original.
 */
export class LatLng {
    lat: number;
    lng: number;
    floor: Floor | null;

    constructor(lat: number = 0, lng: number = 0, floor: Floor | null = null) {
        this.lat = lat;
        this.lng = lng;
        this.floor = floor;
    }

    getLat(precision: number | null = null): number {
        return precision === null ? this.lat : roundHalfAwayFromZero(this.lat, precision);
    }

    setLat(lat: number): LatLng {
        this.lat = lat;

        return this;
    }

    getLng(precision: number | null = null): number {
        return precision === null ? this.lng : roundHalfAwayFromZero(this.lng, precision);
    }

    setLng(lng: number): LatLng {
        this.lng = lng;

        return this;
    }

    getFloor(): Floor | null {
        return this.floor;
    }

    setFloor(floor: Floor | null): LatLng {
        this.floor = floor;

        return this;
    }

    scale(currentMapCenter: LatLng, currentMapSize: number, targetMapCenter: LatLng, targetMapSize: number): LatLng {
        let currentMapSizeLat = currentMapSize;
        let currentMapSizeLng = currentMapSize * MAP_ASPECT_RATIO;
        // Lat is inverted. The dead center is top left, not bottom left
        let currentMapOffsetLat = currentMapCenter.getLat() + (currentMapSizeLat / 2);
        let currentMapOffsetLng = currentMapCenter.getLng() - (currentMapSizeLng / 2);

        let targetMapSizeLat = targetMapSize;
        let targetMapSizeLng = targetMapSize * MAP_ASPECT_RATIO;
        // Lat is inverted. The dead center is top left, not bottom left
        let targetMapOffsetLat = targetMapCenter.getLat() + (targetMapSizeLat / 2);
        let targetMapOffsetLng = targetMapCenter.getLng() - (targetMapSizeLng / 2);

        // Undo the offset. Then scale by the correct factor, and apply the new offset
        this.lat = ((this.lat - currentMapOffsetLat) * (targetMapSizeLat / currentMapSizeLat)) + targetMapOffsetLat;
        this.lng = ((this.lng - currentMapOffsetLng) * (targetMapSizeLng / currentMapSizeLng)) + targetMapOffsetLng;

        return this;
    }

    rotate(centerLatLng: LatLng, degrees: number): LatLng {
        // rotateLatLng mutates the lat/lng it is given and returns it, which is exactly what
        // LatLng::rotate() does in PHP - so pass ourselves in rather than copying the math
        rotateLatLng(centerLatLng, this, degrees);

        return this;
    }

    toArray(): {lat: number, lng: number} {
        return {
            lat: this.lat,
            lng: this.lng
        };
    }

    toArrayWithFloor(): {lat: number, lng: number, floor_id: number | null} {
        return {
            lat: this.lat,
            lng: this.lng,
            floor_id: this.floor?.id ?? null
        };
    }

    clone(): LatLng {
        return new LatLng(this.lat, this.lng, this.floor);
    }

    static fromArray(latLng: {lat: number, lng: number}, floor: Floor | null = null): LatLng {
        return new LatLng(latLng.lat, latLng.lng, floor);
    }
}
