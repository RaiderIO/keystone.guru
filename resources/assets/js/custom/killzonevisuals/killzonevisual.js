import {isColorDark} from '../colorutil.ts';
import {c} from '../constants.ts';
import {MapContextLiveSession} from '../mapcontext/mapcontextlivesession.js';
import {getHandlebarsDefaultVariables} from '../util.ts';
import {KillZoneGeometry} from './killzonegeometry.js';

/**
 * What a {@see KillZoneVisual} asks of the pull it draws.
 *
 * @typedef {Object} KillZoneVisualOwner
 * @property {Number|String} id Matched against the map object of the current {@see EnemySelection} to tell whether the pull
 * is selected, and handed to the map state a click starts
 * @property {() => L.LayerGroup} getVisualLayerGroup The layer group the outline is added to
 * @property {() => {latLngs: Array, labelDirection: String}} getVisualPoints See {@see KillZoneGeometry.getPoints}
 * @property {() => Number} getVisualMargin How far the outline lies outside its points
 * @property {() => Object} getVisualPolygonOptions Leaflet path options of the outline
 * @property {() => {text: String, color: String, spells: (Spell|null)[]}} getVisualLabel The pull's label
 */

/**
 * @typedef {Object} KillZoneVisualOptions
 * @property {Boolean} [selectable] False to draw the pull without the click that selects it, and never as selected
 * @property {String} [labelTemplate] The Handlebars template of the label
 * @property {Object|null} [labelTooltipOptions] Leaflet tooltip options that replace those of the label
 */

/**
 * Draws a pull: the outline around its enemies, the outline's selected (ant path) variant, the label with the pull
 * number, and the click on the outline that selects the pull.
 */
export class KillZoneVisual {
    /**
     * @param {DungeonMap} map
     * @param {KillZoneVisualOwner} owner
     * @param {KillZoneVisualOptions} options
     */
    constructor(map, owner, options = {}) {
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {KillZoneVisualOwner} */
        this.owner = owner;
        /** @type {L.LayerGroup|null} Holds the outline, and anything the owner draws along with it */
        this.enemyConnectionsLayerGroup = null;
        /** @type {L.Polygon|import('leaflet').AntPath|null} The outline the user can click on to select the pull */
        this.enemiesLayer = null;
        /** @type {L.LayerGroup|null} */
        this._parentLayerGroup = null;
        this._labelDirection = 'center';
        this._selectable = options.selectable ?? true;
        this._labelTemplate = options.labelTemplate ?? 'map_killzone_tooltip';
        this._labelTooltipOptions = options.labelTooltipOptions ?? null;
    }

    /**
     * @returns {boolean} True when the user is currently selecting enemies for the pull
     */
    isSelected() {
        if (!this._selectable) {
            return false;
        }

        let mapState = this.map.getMapState();
        return mapState instanceof EnemySelection && mapState.getMapObject()?.id === this.owner.id;
    }

    /**
     * Throws away the current outline and label, and draws them anew.
     */
    redraw() {
        this.remove();

        this.enemyConnectionsLayerGroup = new L.LayerGroup();
        this._parentLayerGroup = this.owner.getVisualLayerGroup();
        this._parentLayerGroup.addLayer(this.enemyConnectionsLayerGroup);

        let points = this.owner.getVisualPoints();
        this._labelDirection = points.labelDirection;

        let outline = KillZoneGeometry.getOutline(points.latLngs, this.owner.getVisualMargin());
        if (outline === null) {
            return;
        }

        let opts = this.owner.getVisualPolygonOptions();
        if (this.isSelected()) {
            opts = {...opts, ...c.map.killzone.polygonOptionsSelected};
            // Change the pulse color to be dark or light depending on the pull color
            opts.pulseColor = isColorDark(opts.color) ? opts.pulseColorLight : opts.pulseColorDark;
            this.enemiesLayer = L.polyline.antPath(outline, opts);
            /** @type {any} */ (this.enemiesLayer)._map = this.map;
        } else {
            this.enemiesLayer = L.polygon(outline, opts);
        }

        // do not prevent clicking on anything else
        this.enemyConnectionsLayerGroup.setZIndex(-1000);

        this.enemyConnectionsLayerGroup.addLayer(this.enemiesLayer);

        this.bindTooltip();

        if (this._selectable) {
            this.enemiesLayer.on('click', this._onClick.bind(this));
        }
    }

    /**
     * Removes the outline and label from the map.
     */
    remove() {
        if (this.enemyConnectionsLayerGroup === null) {
            return;
        }

        if (this.enemiesLayer !== null) {
            this.enemyConnectionsLayerGroup.removeLayer(this.enemiesLayer);
            this.enemiesLayer = null;
        }

        this._parentLayerGroup.removeLayer(this.enemyConnectionsLayerGroup);
        this._parentLayerGroup = null;
        this.enemyConnectionsLayerGroup = null;
    }

    /**
     * Binds the label with the pull number to the outline, if there is one. Not while the pull is selected, and
     * not on a map without UI.
     */
    bindTooltip() {
        if (this.map.options.noUI || this.enemiesLayer === null) {
            return;
        }

        this.enemiesLayer.unbindTooltip();

        if (this.isSelected()) {
            return;
        }

        let label = this.owner.getVisualLabel();

        try {
            let template = Handlebars.templates[this._labelTemplate];

            let data = $.extend({}, getHandlebarsDefaultVariables(), {
                tooltipText: label.text,
                pull_color: label.color,
                spells: label.spells,
            });

            this.enemiesLayer.bindTooltip(template(data), {
                direction: this._labelDirection,
                className: 'leaflet-tooltip-killzone-index',
                permanent: true,
                ...this._labelTooltipOptions,
            });
        } catch (error) {
            console.warn('Too fast adding new pulls - couldn\'t add tooltip to killzone because previous was not actually added to map yet!');
        }
    }

    /**
     * Selects the pull, or deselects it when it already was.
     * @private
     */
    _onClick() {
        let currentMapState = this.map.getMapState();
        let newMapState = currentMapState;
        let mapContext = getState().getMapContext();

        if (!(currentMapState instanceof EditMapState) &&
            !(currentMapState instanceof DeleteMapState) &&
            !(currentMapState instanceof RaidMarkerSelectMapState)) {
            if (this.isSelected()) {
                newMapState = null;
            } else if (mapContext instanceof MapContextLiveSession && mapContext.mayMarkOverpulls()) {
                newMapState = new SelectKillZoneEnemySelectionOverpull(this.map, this.owner);
            } else if (this.map.options.edit) {
                newMapState = new EditKillZoneEnemySelection(this.map, this.owner);
            } else {
                newMapState = new ViewKillZoneEnemySelection(this.map, this.owner);
            }
        }

        if (newMapState !== currentMapState) {
            this.map.setMapState(newMapState);
        }
    }
}
