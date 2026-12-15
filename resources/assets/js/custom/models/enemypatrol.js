// @ts-nocheck
import {c} from '../constants.js';
import {MapContextMappingVersionEdit} from '../mapcontext/mapcontextmappingversionedit.js';
import {EnemyMapObjectGroup} from '../mapobjectgroups/enemymapobjectgroup.js';
import {EnemyPatrolVisual} from '../polylinevisuals/enemypatrolvisual.js';
import {getEnemyMapObjectGroup} from '../util.js';
import {Attribute} from './attribute.js';
import {MapObject} from './mapobject.js';
import {Polyline} from './polyline.js';

// $(function () {
L.Draw.EnemyPatrol = L.Draw.Polyline.extend({
    statics: {
        TYPE: 'enemypatrol'
    },
    initialize: function (map, options) {
        // Save the type so super can fire, need to do this as cannot do this.TYPE :(
        this.type = L.Draw.EnemyPatrol.TYPE;
        L.Draw.Feature.prototype.initialize.call(this, map, options);
    }
});

// });

export class EnemyPatrol extends Polyline {
    constructor(map, layer) {
        super(map, layer, {name: 'enemypatrol', has_route_model_binding: true});

        let self = this;

        this.weight = c.map.enemypatrol.defaultWeight;

        this.label = 'EnemyPatrol';
        this.highlighted = false;

        // The assigned enemies to this enemy patrol
        this.enemies = [];
        getEnemyMapObjectGroup().register(EnemyMapObjectGroup.SIGNALS.FOCUSEDENEMY_CHANGED, this, function (focusedEnemyChangedEvent) {
            let enemy = focusedEnemyChangedEvent.data.focusedenemy;
            if (enemy !== null && self.map.getMapState() instanceof EditMapState) {
                return;
            }
            // console.log('focusedenemy:changed', enemy, self.enemies, self.enemies.includes(enemy));
            if (enemy === null && self.highlighted) {
                self._onAttachedEnemyMouseOut();
            } else if (self.enemies.includes(enemy)) {
                self._onAttachedEnemyMouseOver();
            }
        });
    }

    /**
     * @inheritDoc
     */
    _onMapStateChanged(mapStateChangedEvent) {
        super._onMapStateChanged(mapStateChangedEvent);

        if (mapStateChangedEvent.data.newMapState instanceof EditMapState && this.highlighted) {
            this._onAttachedEnemyMouseOut();
        }
    }

    _getAttributes(force) {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPack', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'couple_enemies',
                type: 'button',
                buttonType: 'info',
                buttonText: lang.get('js.enemypatrol_couple_enemies_button_text_label'),
                clicked: function (e) {
                    self.map.leafletMap.closePopup();

                    if (self.map.getMapState() instanceof EnemyPatrolEnemySelection) {
                        self.map.setMapState(null);
                    } else {
                        self.map.setMapState(
                            new EnemyPatrolEnemySelection(self.map, self)
                        );
                    }
                }
            })
        ]);
    }

    /**
     *
     * @returns {function}
     * @protected
     */
    _getPolylineColorDefault() {
        return c.map.enemypatrol.defaultColor;
    }

    /**
     * Smoothes out the patrol a bit so the edges aren't that sharp
     */
    _updateOffsetLayer() {
        console.assert(this instanceof EnemyPatrol, 'this is not an EnemyPatrol', this);

        if (this.visual.updateOffsetLayer(this.getVertices())) {
            this.rebindTooltip();
        }
    }

    /**
     * @inheritDoc
     */
    _createVisual(map) {
        return new EnemyPatrolVisual(map, this);
    }

    /**
     *
     * @returns {*[]}
     * @private
     */
    _getEnemiesLatLngs() {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        let result = [];
        for (let index in this.enemies) {
            let enemyCandidate = this.enemies[index];

            result.push(enemyCandidate.layer.getLatLng());
        }

        return result;
    }

    /**
     * @inheritDoc
     **/
    loadRemoteMapObject(remoteMapObject, parentAttribute = null) {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        // Only called when not in admin state
        if (!(getState().getMapContext() instanceof MapContextMappingVersionEdit)) {
            this._updateOffsetLayer();
        }
    }

    /**
     *
     * @returns {*}
     */
    getLayerLatLng() {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        let vertices = this.getVertices();

        if (vertices.length === 0) {
            // Make it obvious something is wrong
            return {'lat': 0, 'lng': 0};
        } else if (vertices.length === 2) {
            return {'lat': (vertices[0].lat + vertices[1].lat) / 2, 'lng': (vertices[0].lng + vertices[1].lng) / 2};
        } else {
            // Just get the middle one
            return vertices[Math.floor(vertices.length / 2)];
        }
    }

    /**
     *
     * @param enemy
     */
    addEnemy(enemy) {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        this.enemies.push(enemy);
    }

    /**
     *
     * @param enemy
     */
    removeEnemy(enemy) {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        let newEnemies = [];
        for (let index in this.enemies) {
            let enemyCandidate = this.enemies[index];
            if (enemyCandidate.id !== enemy.id) {
                newEnemies.push(enemyCandidate);
            }
        }

        this.enemies = newEnemies;
    }

    /**
     *
     */
    _onAttachedEnemyMouseOver() {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        this.highlighted = true;

        this.visual.setHighlighted(true, this.polyline.color);

        // Refresh the decorator by firing a changed event
        this.signal(MapObject.SIGNALS.OBJECT_CHANGED);
    }

    /**
     *
     */
    _onAttachedEnemyMouseOut() {
        console.assert(this instanceof EnemyPatrol, 'this was not an EnemyPatrol', this);

        this.highlighted = false;

        this.visual.setHighlighted(false, this.polyline.color);

        // Refresh the decorator by firing a changed event
        this.signal(MapObject.SIGNALS.OBJECT_CHANGED);
    }

    /**
     * Users cannot delete this. AdminEnemyPatrols may be deleted instead.
     * @returns {boolean}
     */
    isDeletable() {
        return false;
    }

    /**
     * Users cannot edit this. AdminEnemyPatrols may be edited instead.
     * @returns {boolean}
     */
    isEditable() {
        return false;
    }

    toString() {
        return `Enemy patrol-${this.id}`;
    }

    cleanup() {
        super.cleanup();

        getEnemyMapObjectGroup().unregister(EnemyMapObjectGroup.SIGNALS.FOCUSEDENEMY_CHANGED, this);
    }
}
