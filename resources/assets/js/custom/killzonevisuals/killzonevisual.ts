import type {AntPath} from 'leaflet';
import {isColorDark} from '../colorutil.ts';
import {c} from '../constants.ts';
import {MapContextLiveSession} from '../mapcontext/mapcontextlivesession.ts';
import {getHandlebarsDefaultVariables} from '../util.ts';
import {getChainedBorderOptions} from './chainedborder.ts';
import {KillZoneGeometry} from './killzonegeometry.ts';

/** What a {@see KillZoneVisual} asks of the pull it draws. */
export interface KillZoneVisualOwner {
    /**
     * Matched against the map object of the current {@see EnemySelection} to tell whether the pull
     * is selected, and handed to the map state a click starts
     */
    id: number | string;
    /** The layer group the outline is added to */
    getVisualLayerGroup: () => L.LayerGroup;
    /** See {@see KillZoneGeometry.getPoints} */
    getVisualPoints: () => {latLngs: [number, number][], labelDirection: L.Direction};
    /** How far the outline lies outside its points */
    getVisualMargin: () => number;
    /** Leaflet path options of the outline */
    getVisualPolygonOptions: () => L.PolylineOptions;
    /** The pull's label */
    getVisualLabel: () => {text: string, color: string, spells: (Spell | null)[]};
}

export interface KillZoneVisualOptions {
    /** False to draw the pull without the click that selects it, and never as selected */
    selectable?: boolean;
    /** The Handlebars template of the label */
    labelTemplate?: string;
    /** Leaflet tooltip options that replace those of the label */
    labelTooltipOptions?: L.TooltipOptions | null;
}

/**
 * Draws a pull: the outline around its enemies, the outline's selected (ant path) variant, the label with the pull
 * number, and the click on the outline that selects the pull.
 */
export class KillZoneVisual {
    declare map: DungeonMap;
    declare owner: KillZoneVisualOwner;
    declare enemyConnectionsLayerGroup: L.LayerGroup | null;
    declare enemiesLayer: L.Polygon | AntPath | null;
    declare _outline: [number, number][] | null;
    declare _chainedBorderLayer: L.Polygon | null;
    declare _isChained: boolean;
    declare _parentLayerGroup: L.LayerGroup | null;
    declare _labelDirection: L.Direction;
    declare _selectable: boolean;
    declare _labelTemplate: string;
    declare _labelTooltipOptions: L.TooltipOptions | null;

    constructor(map: DungeonMap, owner: KillZoneVisualOwner, options: KillZoneVisualOptions = {}) {
        this.map = map;
        this.owner = owner;
        /** Holds the outline, and anything the owner draws along with it */
        this.enemyConnectionsLayerGroup = null;
        /** The outline the user can click on to select the pull */
        this.enemiesLayer = null;
        this._outline = null;
        this._chainedBorderLayer = null;
        this._isChained = false;
        this._parentLayerGroup = null;
        this._labelDirection = 'center';
        this._selectable = options.selectable ?? true;
        this._labelTemplate = options.labelTemplate ?? 'map_killzone_tooltip';
        this._labelTooltipOptions = options.labelTooltipOptions ?? null;
    }

    /**
     * @returns True when the user is currently selecting enemies for the pull
     */
    isSelected(): boolean {
        if (!this._selectable) {
            return false;
        }

        let mapState = this.map.getMapState();
        return mapState instanceof EnemySelection && mapState.getMapObject()?.id === this.owner.id;
    }

    /**
     * Sets whether the pull is part of a chain, which puts a border around its outline.
     */
    setChained(isChained: boolean) {
        if (this._isChained === isChained) {
            return;
        }

        this._isChained = isChained;
        this._removeChainedBorder();
        this._addChainedBorder();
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
        this._outline = outline;

        let opts: L.PolylineOptions & Record<string, any> = this.owner.getVisualPolygonOptions();
        if (this.isSelected()) {
            opts = {...opts, ...c.map.killzone.polygonOptionsSelected};
            // Change the pulse color to be dark or light depending on the pull color
            opts.pulseColor = isColorDark(opts.color!) ? opts.pulseColorLight : opts.pulseColorDark;
            this.enemiesLayer = L.polyline.antPath(outline, opts);
            (this.enemiesLayer as any)._map = this.map;
        } else {
            this.enemiesLayer = L.polygon(outline, opts);
        }

        // do not prevent clicking on anything else
        this.enemyConnectionsLayerGroup.setZIndex(-1000);

        this.enemyConnectionsLayerGroup.addLayer(this.enemiesLayer);
        this._addChainedBorder();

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

        this._removeChainedBorder();
        this._outline = null;

        if (this.enemiesLayer !== null) {
            this.enemyConnectionsLayerGroup.removeLayer(this.enemiesLayer);
            this.enemiesLayer = null;
        }

        this._parentLayerGroup!.removeLayer(this.enemyConnectionsLayerGroup);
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
     * @private
     */
    _addChainedBorder() {
        if (!this._isChained || this._outline === null) {
            return;
        }

        this._chainedBorderLayer = L.polygon(
            this._outline,
            getChainedBorderOptions(this.map, c.map.killzone.polygonOptions.weight),
        );
        this.enemyConnectionsLayerGroup!.addLayer(this._chainedBorderLayer);
    }

    /**
     * @private
     */
    _removeChainedBorder() {
        if (this._chainedBorderLayer !== null) {
            this.enemyConnectionsLayerGroup!.removeLayer(this._chainedBorderLayer);
            this._chainedBorderLayer = null;
        }
    }

    /**
     * Selects the pull, or deselects it when it already was.
     * @private
     */
    _onClick() {
        let currentMapState = this.map.getMapState();
        let newMapState: MapState | null = currentMapState;
        let mapContext = getState().getMapContext();

        if (!(currentMapState instanceof EditMapState) &&
            !(currentMapState instanceof DeleteMapState) &&
            !(currentMapState instanceof RaidMarkerSelectMapState)) {
            if (this.isSelected()) {
                newMapState = null;
            } else if (mapContext instanceof MapContextLiveSession && mapContext.mayMarkOverpulls()) {
                newMapState = new SelectKillZoneEnemySelectionOverpull(this.map, this.owner as KillZone);
            } else if (this.map.options.edit) {
                newMapState = new EditKillZoneEnemySelection(this.map, this.owner as KillZone);
            } else {
                newMapState = new ViewKillZoneEnemySelection(this.map, this.owner as KillZone);
            }
        }

        if (newMapState !== currentMapState) {
            this.map.setMapState(newMapState);
        }
    }
}
