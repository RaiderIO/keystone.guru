import {roundHalfAwayFromZero} from '../util.ts';
import type {Floor} from '../../types/mapping';

/**
 * An in-game world position, together with the floor it lives on.
 *
 * 1:1 port of app/Logic/Structs/IngameXY.php - keep the two in sync.
 */
export class IngameXY {
    x: number;
    y: number;
    floor: Floor | null;

    constructor(x: number = 0, y: number = 0, floor: Floor | null = null) {
        this.x = x;
        this.y = y;
        this.floor = floor;
    }

    getX(precision: number | null = null): number {
        // Stabilize the float value by adding a very small number to it
        return precision === null ? this.x : roundHalfAwayFromZero(this.x + 1e-9, precision);
    }

    setX(x: number): IngameXY {
        this.x = x;

        return this;
    }

    getY(precision: number | null = null): number {
        // Stabilize the float value by adding a very small number to it
        return precision === null ? this.y : roundHalfAwayFromZero(this.y + 1e-9, precision);
    }

    setY(y: number): IngameXY {
        this.y = y;

        return this;
    }

    getFloor(): Floor | null {
        return this.floor;
    }

    setFloor(floor: Floor | null): IngameXY {
        this.floor = floor;

        return this;
    }

    toArray(): {x: number, y: number} {
        return {
            x: this.getX(),
            y: this.getY()
        };
    }

    toArrayWithFloor(): {x: number, y: number, floor_id: number | null} {
        return {
            x: this.x,
            y: this.y,
            floor_id: this.floor?.id ?? null
        };
    }

    clone(): IngameXY {
        return new IngameXY(this.x, this.y, this.floor);
    }

    static fromArray(ingameXY: {x: number, y: number}, floor: Floor | null = null): IngameXY {
        return new IngameXY(ingameXY.x, ingameXY.y, floor);
    }
}
