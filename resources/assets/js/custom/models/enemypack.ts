import {c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.ts';
import {EnemyPackVisual} from '../polylinevisuals/enemypackvisual.ts';
import {StateManager} from '../statemanager.ts';
import {getFormattedPercentage} from '../util.ts';
import {Attribute} from './attribute.ts';
import {HullPolyline} from './hullpolyline.ts';
import {MapObject} from './mapobject.ts';
import type {Enemy} from './enemy.ts';
import type {EnemyPackPayload} from '../../types/map-payload.d.ts';
import type {Floor} from '../../types/mapping.d.ts';

// $(function () {
L.Draw.EnemyPack = L.Draw.Polygon.extend({
    statics: {
        TYPE: 'enemypack'
    },
    options: {},
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: object) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.EnemyPack.TYPE;

        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// });
export class EnemyPack extends HullPolyline {
    static SIGNALS = Object.freeze({
        ...HullPolyline.SIGNALS,
        ENEMYPACK_CLICKED: 'enemypack:clicked',
    });

    declare visual: EnemyPackVisual;
    declare floor_id: number;
    declare group: number | null;
    declare rawEnemies: {id: number}[];

    constructor(map: DungeonMap, layer: L.Polyline | null) {
        super(map, layer, {name: 'enemypack', has_route_model_binding: true});

        this.group = null;
        this.label = 'Enemy pack';

        this.rawEnemies = [];

        getState().register(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED, this, this.rebindTooltip.bind(this));
    }

    /**
     *
     * @returns {string}
     * @protected
     */
    _getPolylineColorDefault(): string {
        return c.map.enemypack.defaultColor();
    }

    /**
     * @inheritDoc
     */
    _getPolylineWeightDefault(): number {
        return c.map.enemypack.polygonOptions.weight;
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force?: boolean): Attribute[] {
        console.assert(this instanceof EnemyPack, 'this was not an EnemyPack', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'group',
                type: 'int',
                default: null
            }),
            new Attribute({
                name: 'label',
                type: 'text',
                edit: false, // Not directly changeable by user
                default: 'Enemy pack'
            }),
            new Attribute({
                name: 'mark_as_skippable',
                type: 'button',
                buttonType: 'info',
                buttonText: lang.get('js.enemypack_mark_as_skippable_button_text_label'),
                clicked: function (e) {
                    self.map.leafletMap.closePopup();

                    let enemyMapObjectGroup = self.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

                    for (let key in enemyMapObjectGroup.objects) {
                        let enemy = enemyMapObjectGroup.objects[key] as Enemy;

                        // Detach all enemies from this pack if it's deleted
                        if (enemy.enemy_pack_id === self.id) {
                            enemy.skippable = !enemy.skippable;
                            enemy.save();
                        }
                    }
                }
            })
        ]);
    }

    /**
     *
     * @param triggeredEvent
     * @private
     */
    _onEnemyVisibilityToggled(triggeredEvent: unknown): void {
        console.assert(this instanceof EnemyPack, 'this is not an EnemyPack', this);

        this._updateHullLayer();
    }

    /**
     * @inheritDoc
     **/
    loadRemoteMapObject(remoteMapObject: Partial<EnemyPackPayload> | null, parentAttribute: Attribute | null = null): void {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        // The nested polyline is loaded through this same method; only the pack itself carries its enemies
        if (parentAttribute === null && !(getState().getMapContext() instanceof MapContextMappingVersionEdit)) {
            // Re-set the layer now that we know of the raw enemies
            this.setRawEnemies(remoteMapObject!.enemies!);
            this._updateHullLayer();
        }
    }

    isEditableByPopup(): boolean {
        return false;
    }

    /**
     * Sets the raw enemies.
     * @param rawEnemies
     */
    setRawEnemies(rawEnemies: {id: number}[]): void {
        console.assert(this instanceof EnemyPack, 'this is not an EnemyPack', this);
        this.rawEnemies = rawEnemies;
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let i = 0; i < this.rawEnemies.length; i++) {
            let rawEnemy = this.rawEnemies[i];
            let enemy = enemyMapObjectGroup.findMapObjectById(rawEnemy.id) as Enemy | null;

            if (enemy !== null) {
                // We're not unregging this since this will never change when in view/edit mode, only in admin mode when this code isn't triggered
                enemy.register([MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN], this, this._onEnemyVisibilityToggled.bind(this));
                // Ensure that the tooltip now shows the group number
                enemy.bindTooltip();
            } else {
                console.warn(`Unable to find enemy with id ${rawEnemy.id} for enemy pack ${this.id}`);
            }
        }
    }

    /**
     * The positions of the pack's visible enemies.
     * @inheritDoc
     */
    _getHullPoints(): [number, number][] {
        console.assert(this instanceof EnemyPack, 'this is not an EnemyPack', this);

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        let latLngs: [number, number][] = [];
        for (let i = 0; i < this.rawEnemies.length; i++) {
            let rawEnemy = this.rawEnemies[i];
            let enemy = enemyMapObjectGroup.findMapObjectById(rawEnemy.id) as Enemy | null;

            if (enemy !== null && enemy.layer !== null && enemy.shouldBeVisible()) {
                let enemyLatLng = (enemy.layer as L.Marker).getLatLng();
                latLngs.push([enemyLatLng.lat, enemyLatLng.lng]);
            }
        }

        return latLngs;
    }

    /**
     * The pack's floor may override the global margin.
     * @inheritDoc
     */
    _getHullMargin(): number {
        let floor = getState().getMapContext().getFloorById(this.floor_id) as Floor | false;

        return (floor !== false && floor.enemy_pack_margin !== null && floor.enemy_pack_margin !== undefined) ?
            floor.enemy_pack_margin : c.map.enemypack.margin;
    }

    /**
     * @inheritDoc
     */
    _getHullArcSegments(): (hullPointCount: number) => number {
        return c.map.enemypack.arcSegments;
    }

    /**
     * @inheritDoc
     */
    _getHullPolygonOptions(): L.PolylineOptions {
        return c.map.enemypack.polygonOptions;
    }

    /**
     * @inheritDoc
     */
    _getHullMapObjectGroup(): MapObjectGroup | null {
        return this.map.mapObjectGroupManager.getEnemyPackMapObjectGroup();
    }

    /**
     * @inheritDoc
     */
    _createVisual(map: DungeonMap): EnemyPackVisual {
        return new EnemyPackVisual(map, this);
    }

    /**
     * Rebuild the decorators for this route (directional arrows etc).
     * @private
     */
    // _getDecorator() {
    //     console.assert(this instanceof EnemyPack, 'this is not an EnemyPack', this);

    // Not sure if this really adds anything but I'll keep it here in case I want to do something with it
    // this._cleanDecorator();
    //
    // this.decorator = L.polylineDecorator(this.layer, {
    //     patterns: [
    //         {
    //             offset: 12,
    //             repeat: 25,
    //             symbol: L.Symbol.dash({
    //                 pixelSize: 10,
    //                 pathOptions: {color: 'darkred', weight: 2}
    //             })
    //         }
    //     ]
    // });
    // this.decorator.addTo(this.map.leafletMap);
    // }

    bindTooltip(): void {
        super.bindTooltip();

        if (this.layer !== null) {
            let displayText = '';

            if (typeof this.group !== 'undefined' && this.group !== null) {
                displayText += `G${this.group}: `;
            }

            displayText += `+${this.getEnemyForces()} / +${getFormattedPercentage(this.getEnemyForces(), this.map.enemyForcesManager.getEnemyForcesRequired())}%`;

            this.visual.bindLabel(displayText.trim());
        }
    }

    /**
     *
     * @returns {number}
     */
    getEnemyForces(): number {
        let result = 0;

        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;
        for (let i = 0; i < this.rawEnemies.length; i++) {
            let rawEnemy = this.rawEnemies[i];
            let enemy = enemyMapObjectGroup.findMapObjectById(rawEnemy.id) as Enemy | null;

            if (enemy !== null) {
                result += enemy.getEnemyForces();
            }
        }

        return result;
    }

    toString(): string {
        console.assert(this instanceof EnemyPack, 'this is not an EnemyPack', this);

        return 'Enemy pack-' + this.id;
    }

    cleanup(): void {
        console.assert(this instanceof EnemyPack, 'this is not an EnemyPack', this);

        super.cleanup();
        getState().unregister(StateManager.SIGNALS.KILLZONESNUMBERSTYLE_CHANGED, this);
    }
}
