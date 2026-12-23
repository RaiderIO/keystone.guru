import {DungeonMap} from '../dungeonmap.ts';
import {EnemyMultiEditEnemySelection} from '../mapstate/enemyselection/enemymultieditenemyselection.ts';
import {MapObject} from '../models/mapobject.ts';
import type {Attribute} from '../models/attribute.ts';
import type {Enemy} from '../models/enemy.ts';

export const ENEMY_MULTI_SELECT_DRAWN_EVENT = 'enemymultiselect:drawn';
export const ENEMY_MULTI_EDIT_POPUP_ID = 'multi';

/**
 * Draws a box like a rectangle, but creates nothing: it hands its bounds to AdminEnemyMultiEdit instead.
 */
L.Draw.EnemyMultiSelect = L.Draw.Rectangle.extend({
    statics: {
        TYPE: 'enemymultiselect'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        L.Draw.Rectangle.prototype.initialize.call(this, map, options);

        // After the parent's initialize, which assigns its own type
        this.type = L.Draw.EnemyMultiSelect.TYPE;
    },
    enable: function (this: any) {
        L.Draw.Rectangle.prototype.enable.call(this);

        // The map's draw start handler turns Pather off, and Pather restores map dragging when it goes - after
        // addHooks() disabled it. The map would then pan along with the box instead of the box growing.
        if (this._enabled && this._map.dragging.enabled()) {
            this._map.dragging.disable();
        }
    },
    _fireCreatedEvent: function (this: any) {
        this._map.fire(ENEMY_MULTI_SELECT_DRAWN_EVENT, {bounds: this._shape.getBounds()});
    }
});

/**
 * Edits every enemy inside a box drawn with L.Draw.EnemyMultiSelect at once, through the same popup a single
 * enemy shows. Only the fields the mapper changed are written to the selected enemies.
 */
export class AdminEnemyMultiEdit {
    declare map: DungeonMap;
    declare enemies: Enemy[];
    declare _attributes: Attribute[];
    declare _initialValues: Record<string, unknown>;
    declare _mixedAttributeNames: Set<string>;
    declare _touchedAttributeNames: Set<string>;
    declare _popup: L.Popup | null;
    declare _mapState: EnemyMultiEditEnemySelection | null;

    constructor(map: DungeonMap) {
        console.assert(map instanceof DungeonMap, 'map is not a DungeonMap', map);

        this.map = map;
        this.enemies = [];
        this._attributes = [];
        /** The value each attribute's field showed when the popup opened */
        this._initialValues = {};
        /** Attributes whose selected enemies did not all share one value */
        this._mixedAttributeNames = new Set();
        /** Attributes whose field the mapper interacted with */
        this._touchedAttributeNames = new Set();
        this._popup = null;
        /** The map state the open popup belongs to */
        this._mapState = null;

        this._onSelectionDrawn = this._onSelectionDrawn.bind(this);
        this.map.leafletMap.on(ENEMY_MULTI_SELECT_DRAWN_EVENT, this._onSelectionDrawn as L.LeafletEventHandlerFn);

        let self = this;
        this.map.register(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this, function (mapStateChangedEvent) {
            if (self._mapState !== null && mapStateChangedEvent.data.previousMapState === self._mapState) {
                self._closePopup();
            }
        });
    }

    /**
     * @private
     */
    _onSelectionDrawn(drawnEvent: L.LeafletEvent & {bounds: L.LatLngBounds}): void {
        this.select(this.findEnemiesInBounds(drawnEvent.bounds), drawnEvent.bounds.getCenter());
    }

    /**
     * @returns The enemies the mapper can see and edit inside the bounds
     */
    findEnemiesInBounds(bounds: L.LatLngBounds): Enemy[] {
        let enemyMapObjectGroup = this.map.mapObjectGroupManager.getEnemyMapObjectGroup()!;

        return Object.values(enemyMapObjectGroup.objects).filter(function (enemy) {
            return enemy.layer !== null && enemy.isEditable() &&
                enemyMapObjectGroup.isMapObjectVisible(enemy) &&
                bounds.contains(enemy.layer.getLatLng());
        });
    }

    /**
     * Selects the enemies and opens the edit popup for them.
     * @param latLng Where to open the popup
     */
    select(enemies: Enemy[], latLng: L.LatLng): void {
        if (enemies.length === 0) {
            showInfoNotification(lang.get('js.enemy_multi_edit_no_enemies_selected'));
            return;
        }

        this._closePopup();

        this.enemies = enemies;
        this._mapState = new EnemyMultiEditEnemySelection(this.map, enemies);
        this.map.setMapState(this._mapState);
        this._openPopup(latLng);
    }

    /**
     * @private
     */
    _openPopup(latLng: L.LatLng): void {
        let self = this;
        let templateEnemy: Enemy = this.enemies[0];

        this._attributes = templateEnemy._getAttributes().filter(function (attribute) {
            return attribute.isBulkEditable() && !['object', 'button', 'color'].includes(attribute.type);
        });
        this._mixedAttributeNames = new Set();
        this._touchedAttributeNames = new Set();

        let html = templateEnemy._getPopupHtml(null, {
            id: ENEMY_MULTI_EDIT_POPUP_ID,
            title: lang.get('js.enemy_multi_edit_title', {count: String(this.enemies.length)}),
            isAttributeIncluded: function (attribute) {
                return self._attributes.includes(attribute);
            },
            getTemplateData: function (attribute, data) {
                let sharedValue = self.getSharedValue(attribute.name);
                if (sharedValue.mixed) {
                    self._mixedAttributeNames.add(attribute.name);

                    return $.extend(data, {
                        value: null,
                        description: lang.get('js.enemy_multi_edit_mixed_values_description'),
                        // So that picking any real value is a change, also in a select that has no empty option
                        show_default: true,
                        select_default_label: lang.get('js.enemy_multi_edit_mixed_values_label'),
                    });
                }

                return $.extend(data, {value: sharedValue.value});
            },
        });

        this._popup = L.popup({
            maxWidth: 400,
            minWidth: 300,
            className: 'popupCustom',
        }).setLatLng(latLng).setContent(html as string);

        this._popup.on('remove', function () {
            self._popup = null;
            self._mapState = null;
            if (self.map.getMapState() instanceof EnemyMultiEditEnemySelection) {
                self.map.setMapState(null);
            }
        });

        this._popup.openOn(this.map.leafletMap);
        this._initPopup();
    }

    /**
     * @private
     */
    _initPopup(): void {
        let self = this;
        let templateEnemy: Enemy = this.enemies[0];

        templateEnemy._initPopup(null, ENEMY_MULTI_EDIT_POPUP_ID);

        // Replaces the template enemy's own submit handler that _initPopup() bound
        $(`#map_${templateEnemy.options.name}_edit_popup_submit_${ENEMY_MULTI_EDIT_POPUP_ID}`)
            .unbind('click').bind('click', function () {
            self.submit();
        });

        this._initialValues = {};
        for (let attribute of this._attributes) {
            let $element = this._getElement(attribute);
            if (attribute.type === 'bool' && this._mixedAttributeNames.has(attribute.name)) {
                $element.prop('indeterminate', true);
            }

            this._initialValues[attribute.name] = templateEnemy._readPopupValue(attribute, ENEMY_MULTI_EDIT_POPUP_ID);
            $element.on('change input', function () {
                self._touchedAttributeNames.add(attribute.name);
                // Chrome's :checked, which reading a bool relies on, does not match a checkbox that is still indeterminate
                $element.prop('indeterminate', false);
            });
        }
    }

    /**
     * @private
     */
    _getElement(attribute: Attribute): JQuery {
        return $(`#map_${this.enemies[0].options.name}_edit_popup_${attribute.name}_${ENEMY_MULTI_EDIT_POPUP_ID}`);
    }

    /**
     * @returns The value every selected enemy has for this attribute, if they all agree
     */
    getSharedValue(name: string): {mixed: boolean, value: unknown} {
        let values = this.enemies.map((enemy) => enemy._getValue(name));
        let mixed = values.some((value) => !_.isEqual(value, values[0]));

        return {mixed: mixed, value: mixed ? null : values[0]};
    }

    /**
     * Reads the popup and applies what the mapper changed to every selected enemy.
     */
    submit(): void {
        let templateEnemy = this.enemies[0];
        let changedValues: Record<string, unknown> = {};

        for (let attribute of this._attributes) {
            let value = templateEnemy._readPopupValue(attribute, ENEMY_MULTI_EDIT_POPUP_ID);
            let isChanged = !_.isEqual(value, this._initialValues[attribute.name]) ||
                // A mixed field shows no one value, so choosing the one it happens to display still counts
                (this._mixedAttributeNames.has(attribute.name) && this._touchedAttributeNames.has(attribute.name));

            if (isChanged) {
                changedValues[attribute.name] = value;
            }
        }

        let enemies = this.enemies;
        this._closePopup();
        this.applyValues(enemies, changedValues);
    }

    /**
     * @param values Attribute name => the value to give it
     */
    applyValues(enemies: Enemy[], values: Record<string, unknown>): void {
        if (Object.keys(values).length === 0) {
            return;
        }

        for (let enemy of enemies) {
            for (let name in values) {
                enemy._setValue(name, values[name]);
                enemy.signal(MapObject.SIGNALS.PROPERTY_CHANGED, {name: name, value: values[name]});
            }

            enemy.save();
        }
    }

    /**
     * @private
     */
    _closePopup(): void {
        if (this._popup !== null) {
            this.map.leafletMap.closePopup(this._popup);
        }
    }

    cleanup(): void {
        this._closePopup();
        this.map.leafletMap.off(ENEMY_MULTI_SELECT_DRAWN_EVENT, this._onSelectionDrawn as L.LeafletEventHandlerFn);
        this.map.unregister(DungeonMap.SIGNALS.MAP_MAPSTATECHANGED, this);
    }
}
