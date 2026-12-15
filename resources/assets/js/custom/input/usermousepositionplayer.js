import {Signalable} from '../signalable.js';

/**
 * The animation for this class is done using CSS - there's no smoothing going on here. See .user_mouse_position css class definition
 * We just apply the position at specific times and the css animation handles the rest
 */
export class UserMousePositionPlayer extends Signalable {
    /**
     *
     * @param {UserMousePosition} mapobject
     * @param {MousePositionMessage} message
     * @param {UserMousePositionPlayer|null} previousPlayer
     */
    constructor(mapobject, message, previousPlayer) {
        super();

        this.mapobject = mapobject;
        this.message = /** @type {MousePositionMessage & {points: {lat: number, lng: number, time: number}[]}} */ (message);

        this.handles = [];
    }

    /**
     *
     * @param point
     * @private
     */
    _setPosition(point) {
        this.mapobject.setPosition(point.lat, point.lng);
    }

    /**
     * Starts applying the received mouse positions over time.
     */
    start() {
        // There should always be a first point
        let firstPoint = this.message.points[0];

        for (let i = 0; i < this.message.points.length; i++) {
            let point = this.message.points[i];

            // We subtract the first point's time from all found points times so that we're a bit more responsive
            this.handles.push(setTimeout(this._setPosition.bind(this, point), point.time - firstPoint.time));
        }
    }

    /**
     * Stops parsing any mouse positions.
     */
    stop() {
        for (let i = 0; i < this.handles.length; i++) {
            // Clear all timeouts (even if they were already handled)
            clearTimeout(this.handles[i]);
        }

        this.handles = [];
    }
}