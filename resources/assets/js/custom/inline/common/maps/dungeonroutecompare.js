import {RouteOverlayManager} from '../../../routeoverlay/routeoverlaymanager.ts';
import {InlineCode} from '../../inlinecode.js';

/**
 * @typedef {Object} CommonMapsDungeonRouteCompareOptions
 * @property {Number} maxRoutes
 * @property {String[]} hiddenPublicKeys The routes that start switched off
 * @property {String|null} hiddenQueryParameter The query parameter of the page's URL that names the switched off
 * routes, rewritten whenever one is switched; null leaves the URL alone
 * @property {Boolean} [differences] Whether the differences between the routes are shown from the start
 */

/**
 * Draws every route of the page's {@see MapContextDungeonRouteCompare} as an overlay, through a
 * {@see RouteOverlayManager} it sets on the map for the legend to pick up.
 *
 * @property {CommonMapsDungeonRouteCompareOptions} options
 */
export class CommonMapsDungeonRouteCompare extends InlineCode {
    constructor(id, bladePath, options) {
        super(id, bladePath, options);

        /** @type {RouteOverlayManager|null} */
        this.routeOverlayManager = null;
    }

    activate() {
        super.activate();

        let map = getState().getDungeonMap();
        this.routeOverlayManager = this._createRouteOverlayManager(map, this.options.maxRoutes);
        map.routeOverlayManager = this.routeOverlayManager;

        let dungeonRoutes = /** @type {MapContextDungeonRouteCompare} */ (getState().getMapContext()).getDungeonRoutes();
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
     * @param {DungeonMap} map
     * @param {Number} maxRoutes
     * @returns {RouteOverlayManager}
     * @protected
     */
    _createRouteOverlayManager(map, maxRoutes) {
        return new RouteOverlayManager(map, maxRoutes);
    }

    /**
     * @returns {RouteOverlayManager|null}
     */
    getRouteOverlayManager() {
        return this.routeOverlayManager;
    }

    cleanup() {
        this.routeOverlayManager?.unregister(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this);
    }

    /**
     * @param {Object} routeOverlayManagerChangedEvent
     * @private
     */
    _onRouteOverlaysChanged(routeOverlayManagerChangedEvent) {
        if (!['visibility', 'added', 'removed'].includes(routeOverlayManagerChangedEvent.data.change)) {
            return;
        }

        let hiddenPublicKeys = this.routeOverlayManager.getOverlays()
            .filter(overlay => !overlay.isVisible())
            .map(overlay => overlay.getPublicKey());

        history.replaceState(history.state, '', CommonMapsDungeonRouteCompare.getUrlWithHiddenPublicKeys(
            window.location.href,
            this.options.hiddenQueryParameter,
            hiddenPublicKeys,
        ));
    }

    /**
     * @param {String} url
     * @param {String} hiddenQueryParameter
     * @param {String[]} hiddenPublicKeys
     * @returns {String} The url naming the hidden routes in its query, or without the parameter when there are none
     */
    static getUrlWithHiddenPublicKeys(url, hiddenQueryParameter, hiddenPublicKeys) {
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
