import {MapObject} from '../../models/mapobject.ts';
import {EnemyVisual} from '../enemyvisual.ts';
import {EnemyVisualIcon} from '../enemyvisualicon.ts';

/**
 * @typedef {Object} EnemyVisualModifierTemplateData
 * @property {number} id
 * @property {string} name
 * @property {string} [classes] Set by the modifiers that draw something
 * @property {number} [left]
 * @property {number} [top]
 */

export class EnemyVisualModifier extends EnemyVisualIcon {
    constructor(enemyvisual, index) {
        super(enemyvisual);
        let self = this;

        this.index = index;
        this.enemyvisual.register(EnemyVisual.SIGNALS.ENEMYVISUAL_BUILTVISUAL, this, this._visualBuilt.bind(this));

        /** @type {boolean|null} */
        this._wasVisible = null;

        // Reset the _wasVisible flag so that the attribute visibility is re-considered whenever we switch back
        // to a floor that was already loaded before. Otherwise, everything would be made visible by the DOM again
        // but this was still showing false and the visual stayed visible when it should be hidden instead (see #749)
        this.enemyvisual.enemy.register([MapObject.SIGNALS.HIDDEN], this, function (hiddenEvent) {
            self._wasVisible = null;
        });
    }

    /**
     * Checks if this modifier is visible. May be overridden by implementing classes.
     * @returns {boolean}
     * @protected
     */
    _isVisible() {
        return this.enemyvisual.layer._icon instanceof Element && this.iconName !== '' && this.iconName !== null;
    }

    /**
     * Called whenever the visual has built its structure and we should manipulate it.
     * @private
     */
    _visualBuilt() {
        console.assert(this instanceof EnemyVisualModifier, 'this is not an EnemyVisualModifier!', this);
        // Only build our visual when we ourselves are visible
        if (this._isVisible()) {
            let element = this.enemyvisual.layer._icon;
            console.assert(element instanceof Element, 'element is not an Element! (Leaflet changed their internal structure?)', this);
            this.onVisualBuilt(element);
        }
    }

    /**
     * Gets the template data for this modifier
     * @param {number} width
     * @param {number} height
     * @param {number} margin
     * @returns {EnemyVisualModifierTemplateData}
     */
    _getTemplateData(width, height, margin) {
        console.assert(this instanceof EnemyVisualModifier, 'this is not an EnemyVisualModifier!', this);

        return {
            id: this.enemyvisual.enemy.id,
            name: this._getName(),
        }
    }

    /**
     * Gets the name of this modifier for identification purposes.
     * @returns {string}
     */
    _getName() {
        console.assert(false, 'Must implement _getName() function!');
        return undefined;
    }

    /**
     * Gets the zoom level at which this modifier is visible.
     * @returns {number}
     * @protected
     */
    _getVisibleAtZoomLevel() {
        // By default, always visible
        return 1;
    }

    /**
     *
     * @param {number} width
     * @param {number} height
     * @param {number} margin
     * @returns {{left: number, top: number}}
     * @protected
     */
    _getLocation(width, height, margin) {
        console.assert(false, 'Must implement _getLocation() function!');
        return undefined;
    }

    /**
     * @param {number} currentZoomLevel
     * @param {number} width
     * @param {number} height
     * @param {number} margin
     */
    updateVisibility(currentZoomLevel, width, height, margin) {
        console.assert(this instanceof EnemyVisualModifier, 'this is not an EnemyVisualModifier!', this);

        let visible = currentZoomLevel >= this._getVisibleAtZoomLevel();
        let visibleChanged = this._wasVisible !== visible;

        if (visible || visibleChanged) {
            // Use plain JS for performance reasons
            let attribute = document.getElementById(`map_enemy_visual_attribute_${this._getName()}_${this.enemyvisual.enemy.id}`);

            // Only if there was a change in visibility
            if (visibleChanged) {
                // Hide or show based on the current zoom level
                // Null = visible, none = invisible
                attribute.style.display = visible ? null : 'none';
            }

            // Only update left/right
            if (visible) {
                let size = this._getLocation(width, height, margin);
                attribute.style.left = `${size.left}px`;
                attribute.style.top = `${size.top}px`;
            }
        }

        this._wasVisible = visible;
    }

    /**
     * The badge the canvas renderer draws for this modifier, as the DOM template would place it.
     * @param {number} currentZoomLevel
     * @param {number} width
     * @param {number} height
     * @param {number} margin
     * @returns {{classes: String, left: Number, top: Number}|null} Null when the modifier shows nothing.
     */
    getCanvasBadge(currentZoomLevel, width, height, margin) {
        if (this.iconName === '' || this.iconName === null || currentZoomLevel < this._getVisibleAtZoomLevel()) {
            return null;
        }

        let templateData = this._getTemplateData(width, height, margin);

        return {
            classes: `modifier ${templateData.classes}`,
            left: templateData.left,
            top: templateData.top,
        };
    }

    /**
     * Called whenever the visual has been built, with the actual element as a parameter. Override this function in
     * child classes if needed.
     * @param element
     */
    onVisualBuilt(element) {
        let $element = $(element);
        let us = $element.find(`.modifier_${this.index}`);
        if (this._isVisible()) {
            us.show();
        } else {
            us.hide();
        }
    }

    cleanup() {
        super.cleanup();

        this.enemyvisual.enemy.unregister(MapObject.SIGNALS.HIDDEN, this);
        this.enemyvisual.unregister(EnemyVisual.SIGNALS.ENEMYVISUAL_BUILTVISUAL, this);
    }
}
