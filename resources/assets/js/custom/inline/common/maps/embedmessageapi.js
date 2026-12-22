import {METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED} from '../../../constants.ts';
import {RouteOverlayManager} from '../../../routeoverlay/routeoverlaymanager.ts';
import {InlineCode} from '../../inlinecode.js';

/**
 * @typedef {Object} CommonMapsEmbedMessageApiOptions
 * @property {boolean} mdtStringCopyEnabled
 * @property {boolean} [compareEnabled] Whether the embed shows several routes, through the map's RouteOverlayManager
 */

/**
 * @typedef {Object} EmbedMessageApiRoute
 * @property {string} publicKey
 * @property {string} title
 * @property {string|null} author
 * @property {string} color
 * @property {boolean} visible
 * @property {number} pulls
 * @property {number} enemyForces
 */

/**
 * @callback EmbedMessageApiReply
 * @param {string} functionName
 * @param {Object} data
 * @returns {void}
 */

/**
 * The postMessage API through which the page embedding us drives the embed. Documented in
 * docs/developer/embed.md and docs/developer/embed_heatmap.md.
 *
 * @property {CommonMapsEmbedMessageApiOptions} options
 */
export class CommonMapsEmbedMessageApi extends InlineCode {

    constructor(id, bladePath, options) {
        super(id, bladePath, options);

        this.validMessageHostnames = [
            'localhost',
            'keystone.guru',
            'raider.io',
            'raiderio.dev',
        ];
        /** @type {Object<string, (data: Object, reply: EmbedMessageApiReply) => void>} */
        this.handlers = {
            getMdtString: this._getMdtString.bind(this),
            setFilters: this._setFilters.bind(this),
        };
        if (this.options.compareEnabled === true) {
            Object.assign(this.handlers, {
                getRoutes: this._getRoutes.bind(this),
                setRouteVisibility: this._setRouteVisibility.bind(this),
                setRouteEmphasis: this._setRouteEmphasis.bind(this),
                setDifferences: this._setDifferences.bind(this),
            });
        }
        this._onMessageListener = this._onMessage.bind(this);

        /** @type {RouteOverlayManager|null} */
        this.routeOverlayManager = null;
        /** @type {string|null} The origin of the last valid message, where routeVisibilityChanged goes */
        this._parentOrigin = null;
        /** @type {boolean} True while a message from the embedding page is being handled */
        this._handlingMessage = false;
    }

    activate() {
        super.activate();

        window.removeEventListener('message', this._onMessageListener);
        window.addEventListener('message', this._onMessageListener);

        if (this.options.compareEnabled === true) {
            this.routeOverlayManager = getState().getDungeonMap().routeOverlayManager ?? null;
            this.routeOverlayManager?.register(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this, this._onRouteOverlaysChanged.bind(this));
        }
    }

    cleanup() {
        super.cleanup();

        window.removeEventListener('message', this._onMessageListener);
        this.routeOverlayManager?.unregister(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this);
    }

    /**
     * Dispatches { function, requestId, ... } from the embedding page to its handler. A reply is
     * { function, requestId, ... } sent back to the embedding page's origin.
     *
     * @param {MessageEvent} event
     * @returns {boolean}
     * @private
     */
    _onMessage(event) {
        if (event.data === null || typeof event.data !== 'object' || typeof event.data.function !== 'string') {
            return false;
        }

        if (!this._isValidMessageOrigin(event.origin)) {
            console.warn('Invalid hostname - not processing message!');
            return false;
        }

        this._parentOrigin = event.origin;

        let requestId = event.data.requestId;
        let reply = function (functionName, data) {
            /** @type {Window} */ (event.source).postMessage({function: functionName, requestId: requestId, ...data}, event.origin);
        };

        if (!this.handlers.hasOwnProperty(event.data.function)) {
            reply('error', {error: 'Unknown function'});
            return true;
        }

        this._handlingMessage = true;
        try {
            this.handlers[event.data.function](event.data, reply);
        } finally {
            this._handlingMessage = false;
        }

        return true;
    }

    /**
     * @param {string} origin
     * @returns {boolean}
     * @private
     */
    _isValidMessageOrigin(origin) {
        let hostname;
        try {
            hostname = (new URL(origin)).hostname;
        } catch (e) {
            return false;
        }

        return this.validMessageHostnames.some(
            validHostname => hostname === validHostname || hostname.endsWith(`.${validHostname}`)
        );
    }

    /**
     * Replies { mdtString }, or { mdtString: null, error } when no string could be made.
     *
     * @param {Object} data
     * @param {EmbedMessageApiReply} reply
     * @private
     */
    _getMdtString(data, reply) {
        let replyError = function (error) {
            reply('mdtString', {mdtString: null, error: error});
        };

        let publicKey = null;
        let mdtExportUrl = null;
        if (this.options.compareEnabled === true) {
            let dungeonRoute = typeof data.publicKey === 'string' ? this._findDungeonRoute(data.publicKey) : null;
            if (dungeonRoute === null) {
                reply('error', {error: 'Unknown route'});
                return;
            }

            publicKey = dungeonRoute.publicKey;
            mdtExportUrl = this.options.mdtStringCopyEnabled ? dungeonRoute.mdtExportUrl : null;
        } else if (this.options.mdtStringCopyEnabled) {
            // The explore and heatmap embeds have a map context without a dungeon route, hence no signed export url
            mdtExportUrl = /** @type {Partial<MapContextDungeonRoute>} */ (getState().getMapContext()).getMdtExportUrl?.();
        }

        if (!mdtExportUrl) {
            replyError('MDT export is not available for this route');
            return;
        }

        $.ajax({
            type: 'GET',
            url: mdtExportUrl,
            dataType: 'json',
            success: function (json) {
                reply('mdtString', publicKey === null ? {mdtString: json.mdt_string} : {
                    publicKey: publicKey,
                    mdtString: json.mdt_string,
                });

                if (publicKey === null) {
                    getState().sendMetricForDungeonRoute(METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED);
                } else {
                    getState().sendMetricForPublicKey(publicKey, METRIC_CATEGORY_DUNGEON_ROUTE_MDT_COPY, METRIC_TAG_MDT_COPY_EMBED);
                }
            },
            error: function (xhr) {
                replyError(xhr.status === 403 ? 'MDT export url expired' : 'MDT export failed');
            },
        });
    }

    /**
     * Replies {routes, differences, emphasis}: every route on the map with its state.
     *
     * @param {Object} data
     * @param {EmbedMessageApiReply} reply
     * @private
     */
    _getRoutes(data, reply) {
        this._replyRoutes(reply);
    }

    /**
     * Switches the route {publicKey} on or off as {visible} says, then replies as getRoutes does.
     *
     * @param {Object} data
     * @param {EmbedMessageApiReply} reply
     * @private
     */
    _setRouteVisibility(data, reply) {
        if (typeof data.visible !== 'boolean') {
            reply('error', {error: 'visible must be a boolean'});
            return;
        }

        if (!this._hasRoute(data.publicKey)) {
            reply('error', {error: 'Unknown route'});
            return;
        }

        this.routeOverlayManager.setVisible(data.publicKey, data.visible);
        this._replyRoutes(reply);
    }

    /**
     * Emphasises the route {publicKey}, or none when it is null, then replies as getRoutes does.
     *
     * @param {Object} data
     * @param {EmbedMessageApiReply} reply
     * @private
     */
    _setRouteEmphasis(data, reply) {
        let publicKey = data.publicKey ?? null;
        if (publicKey !== null && !this._hasRoute(publicKey)) {
            reply('error', {error: 'Unknown route'});
            return;
        }

        this.routeOverlayManager?.setEmphasis(publicKey);
        this._replyRoutes(reply);
    }

    /**
     * Shows the differences between the routes or not, as {enabled} says, then replies as getRoutes does.
     *
     * @param {Object} data
     * @param {EmbedMessageApiReply} reply
     * @private
     */
    _setDifferences(data, reply) {
        if (typeof data.enabled !== 'boolean') {
            reply('error', {error: 'enabled must be a boolean'});
            return;
        }

        this.routeOverlayManager?.setDifferences(data.enabled);
        this._replyRoutes(reply);
    }

    /**
     * @param {EmbedMessageApiReply} reply
     * @private
     */
    _replyRoutes(reply) {
        reply('routes', {
            routes: this._getRouteStates(),
            differences: this.routeOverlayManager?.isDifferences() ?? false,
            emphasis: this.routeOverlayManager?.getEmphasis() ?? null,
        });
    }

    /**
     * @returns {EmbedMessageApiRoute[]} In the order of the legend
     * @private
     */
    _getRouteStates() {
        if (this.routeOverlayManager === null) {
            return [];
        }

        return this.routeOverlayManager.getLegendEntries().map(entry => ({
            publicKey: entry.publicKey,
            title: entry.title,
            author: entry.authorName,
            color: entry.color,
            visible: entry.visible,
            pulls: entry.pullCount,
            enemyForces: entry.enemyForces,
        }));
    }

    /**
     * @param {*} publicKey
     * @returns {boolean}
     * @private
     */
    _hasRoute(publicKey) {
        return typeof publicKey === 'string' && this.routeOverlayManager !== null && this.routeOverlayManager.has(publicKey);
    }

    /**
     * @param {string} publicKey
     * @returns {Object|null} The route's map context
     * @private
     */
    _findDungeonRoute(publicKey) {
        let dungeonRoutes = /** @type {Partial<MapContextDungeonRouteCompare>} */ (getState().getMapContext()).getDungeonRoutes?.() ?? [];

        return dungeonRoutes.find(dungeonRoute => dungeonRoute.publicKey === publicKey) ?? null;
    }

    /**
     * Posts {function: 'routeVisibilityChanged', publicKey, visible} to the embedding page when a route is switched on
     * or off inside the embed. Goes to the origin of the last valid message, else to the embedding page's own origin
     * when the browser names it and it is a valid one; nowhere otherwise.
     *
     * @param {Object} routeOverlayManagerChangedEvent
     * @private
     */
    _onRouteOverlaysChanged(routeOverlayManagerChangedEvent) {
        let data = routeOverlayManagerChangedEvent.data;
        if (data.change !== 'visibility' || data.overlay === null || this._handlingMessage || window.parent === window) {
            return;
        }

        let targetOrigin = this._getParentOrigin();
        if (targetOrigin === null) {
            return;
        }

        window.parent.postMessage({
            function: 'routeVisibilityChanged',
            publicKey: data.overlay.getPublicKey(),
            visible: data.overlay.isVisible(),
        }, targetOrigin);
    }

    /**
     * @returns {string|null}
     * @private
     */
    _getParentOrigin() {
        if (this._parentOrigin !== null) {
            return this._parentOrigin;
        }

        let referrerOrigin;
        try {
            referrerOrigin = (new URL(document.referrer)).origin;
        } catch (e) {
            return null;
        }

        return this._isValidMessageOrigin(referrerOrigin) ? referrerOrigin : null;
    }

    /**
     * Applies the filters to the heatmap search and searches. Does not reply.
     *
     * @param {Object} data
     * @private
     */
    _setFilters(data) {
        let heatmapSearchSidebar = /** @type {CommonMapsHeatmapSearchSidebar|InlineCode[]} */ (_inlineManager.getInlineCode('common/maps/heatmapsearchsidebar'));
        if (!(heatmapSearchSidebar instanceof InlineCode)) {
            console.error('Unable to find sidebar!');
            return;
        }

        let {function: functionName, requestId, ...filters} = data;

        console.log('Applying filters', filters);
        heatmapSearchSidebar.searchWithFilters(filters);
    }
}
