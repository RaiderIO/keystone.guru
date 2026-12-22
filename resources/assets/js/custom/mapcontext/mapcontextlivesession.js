import {LiveSessionState} from './livesessionstate.js';
import {MapContextDungeonRoute} from './mapcontextdungeonroute.js';

/** @typedef {import('./livesessionstate.js').LiveSessionStateData} LiveSessionStateData */

export class MapContextLiveSession extends MapContextDungeonRoute {

    constructor(options) {
        super(options);

        /** @type {LiveSessionState} */
        this._liveSessionState = new LiveSessionState(this._options.liveSessionState);
    }

    /**
     *
     * @returns {String}
     */
    getLiveSessionPublicKey() {
        return this._options.liveSessionPublicKey;
    }

    /**
     *
     * @returns {Number|null}
     */
    getExpiresInSeconds() {
        return this._options.expiresInSeconds;
    }

    /**
     *
     * @param {Number} seconds
     */
    setExpiresInSeconds(seconds) {
        this._options.expiresInSeconds = seconds;
    }

    /**
     *
     * @returns {Boolean} Whether this user may mark enemies as overpulled, or take a mark back
     */
    mayMarkOverpulls() {
        return this._options.mayMarkOverpulls === true;
    }

    /**
     * @returns {LiveSessionState}
     */
    getLiveSessionState() {
        return this._liveSessionState;
    }

    /**
     * @param {LiveSessionStateData} data
     */
    setLiveSessionState(data) {
        this._options.liveSessionState = data;
        this._liveSessionState = new LiveSessionState(data);
    }
}
