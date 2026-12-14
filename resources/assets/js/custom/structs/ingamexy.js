/**
 * An in-game world position, together with the floor it lives on.
 *
 * 1:1 port of app/Logic/Structs/IngameXY.php - keep the two in sync.
 */
class IngameXY {
    /**
     * @param {Number} x
     * @param {Number} y
     * @param {Object|null} floor
     */
    constructor(x = 0, y = 0, floor = null) {
        this.x = x;
        this.y = y;
        this.floor = floor;
    }

    /**
     * @param {Number|null} precision
     * @returns {Number}
     */
    getX(precision = null) {
        // Stabilize the float value by adding a very small number to it
        return precision === null ? this.x : roundHalfAwayFromZero(this.x + 1e-9, precision);
    }

    /**
     * @param {Number} x
     * @returns {IngameXY}
     */
    setX(x) {
        this.x = x;

        return this;
    }

    /**
     * @param {Number|null} precision
     * @returns {Number}
     */
    getY(precision = null) {
        // Stabilize the float value by adding a very small number to it
        return precision === null ? this.y : roundHalfAwayFromZero(this.y + 1e-9, precision);
    }

    /**
     * @param {Number} y
     * @returns {IngameXY}
     */
    setY(y) {
        this.y = y;

        return this;
    }

    /**
     * @returns {Object|null}
     */
    getFloor() {
        return this.floor;
    }

    /**
     * @param {Object|null} floor
     * @returns {IngameXY}
     */
    setFloor(floor) {
        this.floor = floor;

        return this;
    }

    /**
     * @returns {{x: Number, y: Number}}
     */
    toArray() {
        return {
            x: this.getX(),
            y: this.getY()
        };
    }

    /**
     * @returns {{x: Number, y: Number, floor_id: Number|null}}
     */
    toArrayWithFloor() {
        return {
            x: this.x,
            y: this.y,
            floor_id: this.floor?.id ?? null
        };
    }

    /**
     * @returns {IngameXY}
     */
    clone() {
        return new IngameXY(this.x, this.y, this.floor);
    }

    /**
     * @param {{x: Number, y: Number}} ingameXY
     * @param {Object|null} floor
     * @returns {IngameXY}
     */
    static fromArray(ingameXY, floor = null) {
        return new IngameXY(ingameXY.x, ingameXY.y, floor);
    }
}

if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module, {exports: IngameXY});
}
