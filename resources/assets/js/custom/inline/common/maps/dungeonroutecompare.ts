import {RouteOverlayManager} from '../../../routeoverlay/routeoverlaymanager.ts';
import {InlineCode} from '../../inlinecode.ts';
import type {SignalEvent} from '../../../signalable.ts';

export interface CommonMapsDungeonRouteCompareOptions {
    maxRoutes: number;
    /** The routes that start switched off */
    hiddenPublicKeys: string[];
    /**
     * The query parameter of the page's URL that names the switched off routes, rewritten whenever one is switched;
     * null leaves the URL alone
     */
    hiddenQueryParameter: string | null;
    /** Whether the differences between the routes are shown from the start */
    differences?: boolean;
}

/**
 * Draws every route of the page's {@see MapContextDungeonRouteCompare} as an overlay, through a
 * {@see RouteOverlayManager} it sets on the map for the legend to pick up.
 */
export class CommonMapsDungeonRouteCompare extends InlineCode {
    declare options: CommonMapsDungeonRouteCompareOptions;
    declare routeOverlayManager: RouteOverlayManager | null;

    constructor(id: string, bladePath: string, options: CommonMapsDungeonRouteCompareOptions) {
        super(id, bladePath, options);

        this.routeOverlayManager = null;
    }

    activate() {
        super.activate();

        let map = getState().getDungeonMap();
        this.routeOverlayManager = this._createRouteOverlayManager(map, this.options.maxRoutes);
        map.routeOverlayManager = this.routeOverlayManager;

        let dungeonRoutes = (getState().getMapContext() as MapContextDungeonRouteCompare).getDungeonRoutes();
        for (let i = 0; i < dungeonRoutes.length; i++) {
            this.routeOverlayManager.add(dungeonRoutes[i]);
        }

        let hiddenPublicKeys = this.options.hiddenPublicKeys ?? [];
        for (let i = 0; i < hiddenPublicKeys.length; i++) {
            this.routeOverlayManager.setVisible(hiddenPublicKeys[i], false);
        }

        if (this.options.differences === true) {
            this.routeOverlayManager.setDifferences(true);
        }

        if (this.options.hiddenQueryParameter !== null) {
            this.routeOverlayManager.register(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this, this._onRouteOverlaysChanged.bind(this));
        }
    }

    /**
     * @protected
     */
    _createRouteOverlayManager(map: DungeonMap, maxRoutes: number): RouteOverlayManager {
        return new RouteOverlayManager(map, maxRoutes);
    }

    getRouteOverlayManager(): RouteOverlayManager | null {
        return this.routeOverlayManager;
    }

    cleanup() {
        this.routeOverlayManager?.unregister(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this);
    }

    /**
     * @private
     */
    _onRouteOverlaysChanged(routeOverlayManagerChangedEvent: SignalEvent) {
        if (!['visibility', 'added', 'removed'].includes(routeOverlayManagerChangedEvent.data.change)) {
            return;
        }

        let hiddenPublicKeys = this.routeOverlayManager!.getOverlays()
            .filter(overlay => !overlay.isVisible())
            .map(overlay => overlay.getPublicKey());

        history.replaceState(history.state, '', CommonMapsDungeonRouteCompare.getUrlWithHiddenPublicKeys(
            window.location.href,
            this.options.hiddenQueryParameter!,
            hiddenPublicKeys,
        ));
    }

    /**
     * @returns The url naming the hidden routes in its query, or without the parameter when there are none
     */
    static getUrlWithHiddenPublicKeys(url: string, hiddenQueryParameter: string, hiddenPublicKeys: string[]): string {
        let result = new URL(url, window.location.origin);

        if (hiddenPublicKeys.length === 0) {
            result.searchParams.delete(hiddenQueryParameter);
        } else {
            result.searchParams.set(hiddenQueryParameter, hiddenPublicKeys.join(','));
        }

        // Public keys hold no commas of their own, so the separator can stay readable in a shared link
        result.search = result.searchParams.toString().replace(/%2C/g, ',');

        return result.toString();
    }
}
