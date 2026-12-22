import {MAP_MAX_LAT, MAP_MAX_LNG} from '../constants.ts';
import {CoordinatesService} from '../coordinates/coordinatesservice.ts';
import {MapControl} from '../mapcontrols/mapcontrol.ts';
import {LatLng} from '../structs/latlng.ts';
import {getHandlebarsDefaultVariables, roundHalfAwayFromZero} from '../util.ts';
import type {DungeonMap} from '../dungeonmap.js';
import type {MapControlOptions} from '../mapcontrols/mapcontrol.ts';
import type {MapObject} from '../models/mapobject.ts';
import type {Floor} from '../../types/mapping.d.ts';

/**
 * Decimals shown for every coordinate in the readout.
 */
export const PRECISION = 3;

export class AdminPanelControls extends MapControl {
    declare domElement: HTMLElement | null;
    declare mapControlOptions: MapControlOptions;
    declare mappingRotationsDone: number;
    declare mappingXScaleCorrection: number;
    declare mappingYScaleCorrection: number;
    declare mappingXCorrection: number;
    declare mappingYCorrection: number;
    declare scaleStep: number;
    declare moveStep: number;
    declare _coordinatesService: CoordinatesService | null;
    declare _$mouseCoordinates: JQuery | null;

    constructor(map: DungeonMap) {
        super(map);

        let self = this;

        this.map = map;
        this.domElement = null;

        this.mapControlOptions = {
            onAdd: function (leafletMap) {
                let template = Handlebars.templates['map_admin_panel_template'];

                // Build the status bar from the template
                self.domElement = $(template($.extend({}, getHandlebarsDefaultVariables())))[0];

                return self.domElement;
            }
        };

        this.mappingRotationsDone = 0;

        this.mappingXScaleCorrection = 1;
        this.mappingYScaleCorrection = 1;

        this.mappingXCorrection = 0;
        this.mappingYCorrection = 0;

        this.scaleStep = 0.01;
        this.moveStep = 2;

        this._onMouseMove = this._onMouseMove.bind(this);
        this._coordinatesService = null;
        this._$mouseCoordinates = null;
    }

    /**
     * @private
     */
    _onMouseMove(mouseMoveEvent: L.LeafletMouseEvent): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        // When switching between normal mode and mobile mode, the latlng may be undefined
        // probably because mobile does not have a mouse
        if (mouseMoveEvent.latlng === undefined) {
            return;
        }

        // The state has no floor while the map is still switching floors
        let currentFloor = getState().getCurrentFloor() as Floor | false;
        if (currentFloor === false) {
            return;
        }

        this._coordinatesService ??= new CoordinatesService(getState().getMapContext());

        let currentLatLng = new LatLng(mouseMoveEvent.latlng.lat, mouseMoveEvent.latlng.lng, currentFloor);

        let facadeLatLng: LatLng;
        let floorLatLng: LatLng | null;
        if (currentFloor.facade) {
            facadeLatLng = currentLatLng;
            floorLatLng = this._coordinatesService.convertFacadeMapLocationToMapLocation(currentLatLng);

            // The cursor is in facade dead space - no floor union area covers it, so there is no
            // floor to speak of and any ingame coordinate we'd derive would be nonsense
            if (floorLatLng.getFloor() === currentFloor) {
                floorLatLng = null;
            }
        } else {
            floorLatLng = currentLatLng;
            // MDT coordinates are always facade coordinates, so they must come off the facade plane
            // even when we're looking at a single floor
            facadeLatLng = this._coordinatesService.convertMapLocationToFacadeMapLocation(currentLatLng);
        }

        this._$mouseCoordinates!.html(this._renderRows([
            ['facade lat/lng', this._formatLatLng(facadeLatLng)],
            this._getFloorRow(floorLatLng),
            ['x/y', this._formatIngameXY(floorLatLng)],
            ['MDT x/y', this._formatMDT(facadeLatLng)]
        ]));
    }

    /**
     * @private
     */
    _renderRows(rows: [string, string][]): string {
        let cells = rows.map(([description, coordinate]) =>
            `<tr><td class="pe-2">${description}</td><td>${coordinate}</td></tr>`
        ).join('');

        return `<table style="font-size: 16px">${cells}</table>`;
    }

    /**
     * @private
     */
    _formatLatLng(latLng: LatLng): string {
        return `${latLng.getLat(PRECISION)}/${latLng.getLng(PRECISION)}`;
    }

    /**
     * @private
     */
    _getFloorRow(floorLatLng: LatLng | null): [string, string] {
        if (floorLatLng === null) {
            return ['floor lat/lng', '-'];
        }

        return [`${lang.get(floorLatLng.getFloor()!.name)} lat/lng`, this._formatLatLng(floorLatLng)];
    }

    /**
     * @private
     */
    _formatIngameXY(floorLatLng: LatLng | null): string {
        if (floorLatLng === null) {
            return '-';
        }

        let floor = floorLatLng.getFloor()!;
        if (floor.ingame_max_x - floor.ingame_min_x === 0 || floor.ingame_max_y - floor.ingame_min_y === 0) {
            return '(floor has no ingame bounds)';
        }

        let ingameXY = this._coordinatesService!.calculateIngameLocationForMapLocation(floorLatLng);

        return `${ingameXY.getX(PRECISION)}/${ingameXY.getY(PRECISION)}`;
    }

    /**
     * @private
     */
    _formatMDT(facadeLatLng: LatLng): string {
        // Conversion::convertLatLngToMDTCoordinate() rounds to 1 decimal; this is a debugging
        // readout, so it keeps the same precision as the other rows instead
        return `${roundHalfAwayFromZero(facadeLatLng.getLng() * 2.185, PRECISION)}/${roundHalfAwayFromZero(facadeLatLng.getLat() * 2.185, PRECISION)}`;
    }

    /**
     * Adds the Control to the current LeafletMap
     */
    addControl(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        // Code for the domElement
        L.Control.domElement = L.Control.extend(this.mapControlOptions) as typeof L.Control.domElement;

        L.control.domElement = function (opts) {
            return new L.Control.domElement(opts);
        };

        this._mapControl = L.control.domElement({position: 'bottomright'}).addTo(this.map.leafletMap);

        // The handler fires at pointer rate - resolve the target element once
        this._$mouseCoordinates = $('#admin_panel_mouse_coordinates');

        this.map.leafletMap.on('mousemove', this._onMouseMove);

        // $('#mapping_manipulation_tools_rotate_btn').bind('click', this._mappingRotate.bind(this));
        //
        // $('#mapping_manipulation_tools_scale_x_minus_btn').bind('click', this._mappingScaleXMinus.bind(this));
        // $('#mapping_manipulation_tools_scale_x_plus_btn').bind('click', this._mappingScaleXPlus.bind(this));
        //
        // $('#mapping_manipulation_tools_scale_y_minus_btn').bind('click', this._mappingScaleYMinus.bind(this));
        // $('#mapping_manipulation_tools_scale_y_plus_btn').bind('click', this._mappingScaleYPlus.bind(this));
        //
        // $('#mapping_manipulation_tools_move_x_minus_btn').bind('click', this._mappingMoveXMinus.bind(this));
        // $('#mapping_manipulation_tools_move_x_plus_btn').bind('click', this._mappingMoveXPlus.bind(this));
        //
        // $('#mapping_manipulation_tools_move_y_minus_btn').bind('click', this._mappingMoveYMinus.bind(this));
        // $('#mapping_manipulation_tools_move_y_plus_btn').bind('click', this._mappingMoveYPlus.bind(this));
        //
        // let ids = [
        //     'mapping_manipulation_tools_rotate_btn',
        //
        //     'mapping_manipulation_tools_scale_x_minus_btn',
        //     'mapping_manipulation_tools_scale_x_plus_btn',
        //
        //     'mapping_manipulation_tools_scale_y_minus_btn',
        //     'mapping_manipulation_tools_scale_y_plus_btn',
        //
        //     'mapping_manipulation_tools_move_x_minus_btn',
        //     'mapping_manipulation_tools_move_x_plus_btn',
        //
        //     'mapping_manipulation_tools_move_y_minus_btn',
        //     'mapping_manipulation_tools_move_y_plus_btn',
        // ];
        //
        // for (let index in ids) {
        //     L.DomEvent.disableClickPropagation(L.DomUtil.get(ids[index]));
        // }
    }

    cleanup(): void {
        super.cleanup();

        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        // DungeonMap._addMapControls() rebuilds every control on each refresh; without this the
        // listeners stack up and each one writes into the same element
        this.map.leafletMap.off('mousemove', this._onMouseMove);
    }

    _getIngameXForLng(): number {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        let floor = getState().getCurrentFloor() as Floor
        let ingameMapSizeX = floor.ingame_max_x - floor.ingame_min_x;

        return ingameMapSizeX / MAP_MAX_LNG;
    }

    _getIngameYForLat(): number {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        let floor = getState().getCurrentFloor() as Floor
        let ingameMapSizeY = floor.ingame_max_y - floor.ingame_min_y;

        return ingameMapSizeY / MAP_MAX_LAT;
    }

    _getAllMapObjects(): MapObject[] {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        let allMapObjects: Record<string, MapObject> = {};

        for (let index in this.map.mapObjectGroupManager.mapObjectGroups) {
            let mapObjectGroup = this.map.mapObjectGroupManager.mapObjectGroups[index];

            allMapObjects = $.extend(allMapObjects, mapObjectGroup.objects);
        }

        return Object.values(allMapObjects);
    }

    _forEachMapObject(fn: (latLng: L.LatLng, mapObject: MapObject) => L.LatLng): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        $.each(this._getAllMapObjects(), function (key, mapObject) {
            if (typeof mapObject.layer !== 'undefined' && mapObject.layer !== null) {
                let latLng = (mapObject.layer as L.Marker).getLatLng();
                (mapObject.layer as L.Marker).setLatLng(
                    fn(latLng, mapObject)
                );
            }
        });
    }

    _mappingRotate(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);

        this.mappingRotationsDone++;

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lng, latLng.lat * -1);
        });

        this._logCorrectedBounds();
    }

    _mappingScaleXMinus(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        this.mappingXScaleCorrection *= (1 - self.scaleStep);

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat, latLng.lng *= (1 - self.scaleStep));
        });

        this._logCorrectedBounds();
    }

    _mappingScaleXPlus(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        this.mappingXScaleCorrection *= (1 + self.scaleStep);

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat, latLng.lng *= (1 + self.scaleStep));
        });

        this._logCorrectedBounds();
    }

    _mappingScaleYMinus(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        this.mappingYScaleCorrection *= (1 - self.scaleStep);

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat *= (1 - self.scaleStep), latLng.lng);
        });

        this._logCorrectedBounds();
    }

    _mappingScaleYPlus(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        this.mappingYScaleCorrection *= (1 + self.scaleStep);

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat *= (1 + self.scaleStep), latLng.lng);
        });

        this._logCorrectedBounds();
    }

    _mappingMoveXMinus(event: JQuery.TriggeredEvent): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        var div = L.DomUtil.get(event.currentTarget.id)!;
        L.DomEvent.disableClickPropagation(div);

        let correctedStep = self.moveStep * self.mappingXScaleCorrection;
        this.mappingXCorrection -= correctedStep;

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat, latLng.lng - correctedStep);
        });

        this._logCorrectedBounds();
    }

    _mappingMoveXPlus(event: JQuery.TriggeredEvent): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        let correctedStep = self.moveStep * self.mappingXScaleCorrection;
        this.mappingXCorrection += correctedStep;

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat, latLng.lng + correctedStep);
        });

        this._logCorrectedBounds();
    }

    _mappingMoveYMinus(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        let correctedStep = self.moveStep * self.mappingYScaleCorrection;
        this.mappingYCorrection -= correctedStep;

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat - correctedStep, latLng.lng);
        });

        this._logCorrectedBounds();
    }

    _mappingMoveYPlus(): void {
        console.assert(this instanceof AdminPanelControls, 'this is not AdminPanelControls', this);
        let self = this;

        let correctedStep = self.moveStep * self.mappingYScaleCorrection;
        this.mappingYCorrection += correctedStep;

        this._forEachMapObject(function (latLng, mapObject) {
            return L.latLng(latLng.lat + correctedStep, latLng.lng);
        });

        this._logCorrectedBounds();
    }

    _logCorrectedBounds(): void {
        let currentFloor = getState().getCurrentFloor() as Floor;

        let correctedIngameMinX = currentFloor.ingame_min_x;
        let correctedIngameMaxX = currentFloor.ingame_max_x;
        let correctedIngameMinY = currentFloor.ingame_min_y;
        let correctedIngameMaxY = currentFloor.ingame_max_y;

        // for (let i = 0; i < this.mappingRotationsDone; i++) {
        //     let previousMinY = correctedIngameMinY;
        //     correctedIngameMinY = correctedIngameMinX * -1;
        //     correctedIngameMinX = previousMinY;
        //
        //     let previousMaxY = correctedIngameMaxY;
        //     correctedIngameMaxY = correctedIngameMaxX * -1;
        //     correctedIngameMaxX = previousMaxY;
        // }

        console.log(
            'ingame_min_x: ' + ((correctedIngameMinX * 0.6754587979816992) + (401.153094836317 * this._getIngameXForLng())),
            'ingame_max_x: ' + ((correctedIngameMaxX * 0.6754587979816992) + (401.153094836317 * this._getIngameXForLng())),
            'ingame_min_y: ' + ((correctedIngameMinY * 1.503752370924104) + (-273.0004745717513 * this._getIngameYForLat())),
            'ingame_max_y: ' + ((correctedIngameMaxY * 1.503752370924104) + (-273.0004745717513 * this._getIngameYForLat())),
        );
    }
}
