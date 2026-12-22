import {LiveSessionState} from './livesessionstate.ts';
import {MapContextDungeonRoute} from './mapcontextdungeonroute.ts';
import type {LiveSessionStateData} from './livesessionstate.ts';
import type {MapContextDungeonRouteOptions} from './mapcontextdungeonroute.ts';

export interface MapContextLiveSessionOptions extends MapContextDungeonRouteOptions {
    liveSessionPublicKey: string;
    expiresInSeconds: number | null;
    mayMarkOverpulls: boolean;
    liveSessionState: LiveSessionStateData;
}

export class MapContextLiveSession extends MapContextDungeonRoute {

    declare _options: MapContextLiveSessionOptions;
    declare _liveSessionState: LiveSessionState;

    constructor(options: MapContextLiveSessionOptions) {
        super(options);

        this._liveSessionState = new LiveSessionState(this._options.liveSessionState);
    }

    getLiveSessionPublicKey(): string {
        return this._options.liveSessionPublicKey;
    }

    getExpiresInSeconds(): number | null {
        return this._options.expiresInSeconds;
    }

    setExpiresInSeconds(seconds: number) {
        this._options.expiresInSeconds = seconds;
    }

    /**
     *
     * @returns Whether this user may mark enemies as overpulled, or take a mark back
     */
    mayMarkOverpulls(): boolean {
        return this._options.mayMarkOverpulls === true;
    }

    getLiveSessionState(): LiveSessionState {
        return this._liveSessionState;
    }

    setLiveSessionState(data: LiveSessionStateData) {
        this._options.liveSessionState = data;
        this._liveSessionState = new LiveSessionState(data);
    }
}
