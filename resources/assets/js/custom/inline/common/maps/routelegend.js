import {RouteOverlayManager} from '../../../routeoverlay/routeoverlaymanager.ts';
import {InlineCode} from '../../inlinecode.js';

/** @typedef {import('../../../routeoverlay/routeoverlaymanager.ts').RouteOverlayLegendEntry} RouteOverlayLegendEntry */

/**
 * @typedef {Object} CommonMapsRouteLegendOptions
 * @property {String} legendSelector The legend, which stays hidden while its manager draws no routes
 * @property {String} rowsSelector The list that gets one row per route
 * @property {String} differencesSelector The differences switch; absent in the compact legend
 * @property {Boolean} compact A strip of chips instead of rows: a swatch and a title each, without the switch
 */

/**
 * The legend of the routes a {@see RouteOverlayManager} draws over the map: one row per route, in slot order, whose
 * swatch switches the route on and off, and whose hover or keyboard focus emphasises it. Everything it shows comes
 * from the manager, which it follows through its signals.
 *
 * Picks up the manager the page set on the map before the legend activated; a page that makes its manager later
 * hands it over with {@see setRouteOverlayManager}.
 *
 * @property {CommonMapsRouteLegendOptions} options
 */
export class CommonMapsRouteLegend extends InlineCode {
    constructor(id, bladePath, options) {
        super(id, bladePath, options);

        /** @type {RouteOverlayManager|null} */
        this.routeOverlayManager = null;
        /** @type {String[]} The routes the rows were built for, in order */
        this._rowPublicKeys = [];
        /** @type {String|null} */
        this._hoveredPublicKey = null;
        /** @type {String|null} */
        this._focusedPublicKey = null;
    }

    activate() {
        super.activate();

        let self = this;
        $(this.options.differencesSelector).on('change', function () {
            self.routeOverlayManager?.setDifferences($(this).is(':checked'));
        });

        let routeOverlayManager = getState().getDungeonMap().routeOverlayManager ?? null;
        if (routeOverlayManager !== null) {
            this.setRouteOverlayManager(routeOverlayManager);
        }
    }

    /**
     * @param {RouteOverlayManager|null} routeOverlayManager
     */
    setRouteOverlayManager(routeOverlayManager) {
        this.routeOverlayManager?.unregister(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this);

        this.routeOverlayManager = routeOverlayManager;
        this.routeOverlayManager?.register(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this, this.refresh.bind(this));

        this.refresh();
    }

    /**
     * Brings the legend in line with its manager. Rows are only rebuilt when the routes change, so that the row
     * under the pointer or holding the focus survives a switch or an emphasis.
     */
    refresh() {
        let manager = this.routeOverlayManager;
        let entries = manager === null || !manager.isEnabled() ? [] : manager.getLegendEntries();

        $(this.options.legendSelector).prop('hidden', entries.length === 0);

        let publicKeys = entries.map(entry => entry.publicKey);
        if (publicKeys.join() !== this._rowPublicKeys.join()) {
            this._buildRows(entries);
        }

        for (let i = 0; i < entries.length; i++) {
            this._refreshRow(entries[i]);
        }

        $(this.options.differencesSelector)
            .prop('disabled', manager === null || !manager.canShowDifferences())
            .prop('checked', manager !== null && manager.isShowingDifferences());
    }

    cleanup() {
        this.routeOverlayManager?.unregister(RouteOverlayManager.SIGNALS.ROUTEOVERLAYMANAGER_CHANGED, this);
    }

    /**
     * @param {RouteOverlayLegendEntry[]} entries
     * @private
     */
    _buildRows(entries) {
        let self = this;
        let $rows = $(this.options.rowsSelector);
        let focused = document.activeElement;
        let focusedPublicKey = $rows[0]?.contains(focused) ? $(focused).closest('[data-public-key]').attr('data-public-key') : null;
        let focusedLink = focused?.classList?.contains('route_legend_link') ?? false;

        let template = Handlebars.templates[this.options.compact ? 'map_route_legend_chip' : 'map_route_legend_row'];
        $rows.html(entries.map(entry => template(this._getRowTemplateData(entry))).join(''));
        this._rowPublicKeys = entries.map(entry => entry.publicKey);

        if (!this._rowPublicKeys.includes(this._hoveredPublicKey)) {
            this._hoveredPublicKey = null;
        }
        if (!this._rowPublicKeys.includes(this._focusedPublicKey)) {
            this._focusedPublicKey = null;
        }

        $rows.find('.route_legend_row').each(function () {
            let publicKey = $(this).attr('data-public-key');

            $(this).on('mouseenter', () => self._setHovered(publicKey))
                .on('mouseleave', () => self._setHovered(null))
                .on('focusin', (event) => {
                    if (CommonMapsRouteLegend._isKeyboardFocus(event.target)) {
                        self._setFocused(publicKey);
                    }
                })
                .on('focusout', (event) => {
                    if (!this.contains(/** @type {Node|null} */ (event.relatedTarget))) {
                        self._setFocused(null);
                    }
                });

            $(this).find('.route_legend_swatch').on('click', () => {
                let overlay = self.routeOverlayManager?.getOverlay(publicKey) ?? null;
                if (overlay !== null) {
                    self.routeOverlayManager.setVisible(publicKey, !overlay.isVisible());
                }
            });
        });

        if (focusedPublicKey !== null) {
            $rows.find(`[data-public-key="${focusedPublicKey}"]`)
                .find(focusedLink ? '.route_legend_link' : '.route_legend_swatch')
                .trigger('focus');
        }
    }

    /**
     * @param {RouteOverlayLegendEntry} entry
     * @returns {Object} The variables of the row template
     * @private
     */
    _getRowTemplateData(entry) {
        let enemyForcesRequired = getState().getMapContext().getEnemyForcesRequired();

        return {
            public_key: entry.publicKey,
            title: entry.title,
            swatch: Handlebars.templates['map_route_legend_swatch']({color: entry.color, dash_array: entry.dashArray}),
            author: entry.authorName === null ? null : lang.get('js.route_legend_author', {name: entry.authorName}),
            pulls: entry.pullCount === 1 ?
                lang.get('js.dungeonroute_picker_pulls_one') :
                lang.get('js.dungeonroute_picker_pulls_many', {count: String(entry.pullCount)}),
            forces: enemyForcesRequired > 0 ?
                `${(entry.enemyForces / enemyForcesRequired * 100).toFixed(1)}%` :
                `${entry.enemyForces}`,
            forces_title: enemyForcesRequired > 0 ?
                lang.get('js.dungeonroute_picker_enemy_forces', {count: String(entry.enemyForces), required: String(enemyForcesRequired)}) :
                null,
            only_here_title: lang.get('js.route_legend_only_here_title'),
            url: entry.url,
            open_label: lang.get('js.route_legend_open_route', {title: entry.title}),
        };
    }

    /**
     * @param {RouteOverlayLegendEntry} entry
     * @private
     */
    _refreshRow(entry) {
        let $row = $(this.options.rowsSelector).find(`[data-public-key="${entry.publicKey}"]`);

        $row.toggleClass('route_legend_row_hidden', !entry.visible)
            .toggleClass('route_legend_row_emphasised', entry.emphasised);

        $row.find('.route_legend_swatch')
            .attr('aria-pressed', entry.visible ? 'true' : 'false')
            .attr('aria-label', lang.get(entry.visible ? 'js.route_legend_hide_route' : 'js.route_legend_show_route', {title: entry.title}));

        let $onlyHere = $row.find('.route_legend_only_here');
        $onlyHere.prop('hidden', entry.onlyHereCount === null)
            .toggleClass('route_legend_only_here_some', entry.onlyHereCount > 0);
        if (entry.onlyHereCount !== null) {
            $onlyHere.text(lang.get('js.route_legend_only_here', {count: String(entry.onlyHereCount)}));
        }
    }

    /**
     * @param {String|null} publicKey
     * @private
     */
    _setHovered(publicKey) {
        this._hoveredPublicKey = publicKey;
        this._applyEmphasis();
    }

    /**
     * @param {String|null} publicKey
     * @private
     */
    _setFocused(publicKey) {
        this._focusedPublicKey = publicKey;
        this._applyEmphasis();
    }

    /**
     * The pointer wins over the keyboard focus while both are on a row.
     *
     * @private
     */
    _applyEmphasis() {
        this.routeOverlayManager?.setEmphasis(this._hoveredPublicKey ?? this._focusedPublicKey);
    }

    /**
     * A clicked swatch keeps the focus, and would otherwise keep its route emphasised once the pointer has left.
     *
     * @param {Element} element
     * @returns {Boolean}
     * @private
     */
    static _isKeyboardFocus(element) {
        try {
            return element.matches(':focus-visible');
        } catch (error) {
            return true;
        }
    }
}
