// @ts-nocheck
import {ENEMY_SEASONAL_TYPE_AWAKENED, ENEMY_SEASONAL_TYPE_TORMENTED, TEEMING_HIDDEN, TEEMING_VISIBLE, c} from '../constants.js';
import {DungeonMap} from '../dungeonmap.js';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.js';
import {Signalable} from '../signalable.js';
import {getHandlebarsDefaultVariables, isNumeric} from '../util.js';
import {Attribute} from './attribute.ts';

/**
 * @property {Number} id
 * @property {String} faction
 * @property {String} teeming
 * @property {Boolean} local
 */
export class MapObject extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        PROPERTY_CHANGED: 'property:changed',
        OBJECT_INITIALIZED: 'object:initialized',
        OBJECT_DECORATORCHANGED: 'object:decoratorchanged',
        OBJECT_DELETED: 'object:deleted',
        SHOWN: 'shown',
        HIDDEN: 'hidden',
        OBJECT_CHANGED: 'object:changed',
        SAVE_BEFORESEND: 'save:beforesend',
        SAVE_SUCCESS: 'save:success',
        SAVE_COMPLETE: 'save:complete',
        SAVE_ERROR: 'save:error',
        DELETE_SUCCESS: 'delete:success',
    });

    /**
     *
     * @param map
     * @param {L.layer} layer
     * @param {Object} options
     */
    constructor(map, layer = null, options = {}) {
        super();
        console.assert(map instanceof DungeonMap, 'Passed map is not a DungeonMap!', map);
        console.assert(typeof options === 'object', 'options must be set and an object!', options);
        console.assert(typeof options.name === 'string', 'options.name must be set!', options);

        // Set default options, no need to repeat ourselves a lot of times
        if (typeof options.route_suffix === 'undefined') {
            options.route_suffix = options.name;
        }
        console.assert(typeof options.route_suffix === 'string', 'options.route_suffix must be set!', options);

        let self = this;

        // Set to true when its map object has received its first mapobject:changed event
        this._initialized = false;
        // Null by default; TBD - false
        this._visible = null;
        this._defaultVisible = true;
        /** @type {Array} */
        this._cachedAttributes = null;
        this.synced = false;
        /** @type {DungeonMap} */
        this.map = map;
        /** @type {L.layer|null} */
        this.layer = layer;

        this.options = options;

        this.id = 0;
        this.faction = 'any'; // sensible default
        this.teeming = null; // visible, hidden, null
        this.local = false;
        this._deleted = false;
        this._isDeleteInFlight = false;
        // Overlapping saves may be answered out of order
        this._saveSequence = 0;
        this._appliedSaveSequence = 0;
        /** @type {Number|null} The save revision carried by the newest save, null when that save failed */
        this._sentSaveRevision = null;
        this.label = 'default label';
        this.decorator = null;

        this.register(MapObject.SIGNALS.OBJECT_DELETED, this, function () {
            self._cleanDecorator();
        });
        this.map.register(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, this, this._onMapBeforeRefresh.bind(this));

        this.register([MapObject.SIGNALS.SHOWN, MapObject.SIGNALS.HIDDEN, MapObject.SIGNALS.OBJECT_CHANGED], this, function () {
            if (self.isVisible()) {
                self._rebuildDecorator();
            } else {
                self._cleanDecorator();
            }
        });

        this._setDefaults();
    }

    /**
     * Get the attributes that belong to this map object and how to represent them.
     * @param {boolean} force True to force a rebuild of the attributes.
     * @returns {Array}
     * @protected
     */
    _getAttributes(force = false) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        let self = this;
        let selectFactions = [];
        let factions = this.map.options.factions;

        for (let index in factions) {
            if (factions.hasOwnProperty(index)) {
                let faction = factions[index];
                selectFactions.push({
                    id: faction.key,
                    name: faction.description
                });
            }
        }

        let selectTeemingOptions = [];
        let teemingOptions = this.map.options.teemingOptions;

        for (let index in teemingOptions) {
            if (teemingOptions.hasOwnProperty(index)) {
                let teemingOption = teemingOptions[index];
                selectTeemingOptions.push({
                    id: teemingOption.key,
                    name: teemingOption.description
                });
            }
        }

        return [
            new Attribute({
                name: 'id',
                type: 'int', // Not changeable by user
                edit: false, // Not directly changeable by user
            }),
            new Attribute({
                name: 'faction',
                type: 'select',
                values: selectFactions,
                admin: true,
                show_default: false,
                setter: function (value) {
                    self.faction = value === '' || value === null ? 'any' : value;
                }
            }),
            new Attribute({
                name: 'teeming',
                type: 'select',
                values: selectTeemingOptions,
                admin: true,
                show_default: false,
                category: 'legacy',
            })
        ];
    }


    _setDefaults(parentAttribute = null) {
        // Set the defaults for our attributes so we don't get any undefined errors
        /** @type {Array} */
        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes') ? parentAttribute.attributes : this._getAttributes();

        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attribute = attributes[index];

                // Recurse this function for objects with nested attributes
                if (attribute.type === 'object' && attribute.hasOwnProperty('attributes')) {
                    this[attribute.name] = {};
                    this._setDefaults(attribute);
                }
                // Grab default from the attribute function, otherwise directly from the property
                else if (typeof attribute.default === 'function') {
                    // Do not use _setValue - this sets some INITIAL values, just to have something there
                    if (parentAttribute !== null) {
                        this[parentAttribute.name][attribute.name] = attribute.default();
                    } else {
                        this[attribute.name] = attribute.default();
                    }
                } else if (typeof attribute.default !== 'undefined') {
                    // Do not use _setValue - this sets some INITIAL values, just to have something there
                    if (parentAttribute !== null) {
                        this[parentAttribute.name][attribute.name] = attribute.default;
                    } else {
                        this[attribute.name] = attribute.default;
                    }
                }
            }
        }
    }

    /**
     * Finds an attribute by the name of the attribute.
     * @param {string} name
     * @param {object|null} attributes
     * @returns {Attribute}|{null}
     * @private
     */
    _findAttributeByName(name, attributes = null) {
        console.assert(typeof name === 'string', `Name must be a string ${name}`, name);

        if (attributes === null) {
            attributes = this._getAttributes();
        }
        let attribute = null;
        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attributeCandidate = attributes[index];
                if (attributeCandidate.name === name) {
                    attribute = attributeCandidate;
                    break;
                }
            }
        }

        return attribute;
    }

    /**
     * Gets the value of a property using either the getter or directly.
     * @param {string} name
     * @param {Attribute|null} parentAttribute
     * @returns {*}
     * @private
     */
    _getValue(name, parentAttribute = null) {
        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes') ? parentAttribute.attributes : this._getAttributes();
        let attribute = this._findAttributeByName(name, attributes);
        console.assert(attribute !== null, `Unable to find attribute with name ${name}`, attributes);
        if (attribute === null) {
            return false;
        } else {
            return attribute.hasOwnProperty('getter') ? attribute.getter() :
                // If parent is set, grab it from the nested object
                parentAttribute !== null ? this[parentAttribute.name][name] : this[name];
        }
    }

    /**
     * Sets the value of a property using either the setter or directly.
     * @param {string} name
     * @param {*} value
     * @param {Attribute} parentAttribute
     * @private
     */
    _setValue(name, value, parentAttribute = null) {
        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes') ? parentAttribute.attributes : this._getAttributes();
        let attribute = this._findAttributeByName(name, attributes);
        console.assert(attribute !== null, `Unable to find attribute with name ${name}`, attributes);

        // Use setter if supplied
        if (attribute.hasOwnProperty('setter')) {
            attribute.setter(value);
        } else if (parentAttribute !== null) {
            this[parentAttribute.name][name] = value;
        } else {
            // Assign variable back to us
            this[name] = value;
        }
    }

    /**
     * Assigns the popup to a layer
     * @protected
     */
    _assignPopup(layer = null) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        if (layer === null) {
            layer = this.layer;
        }

        let self = this;

        if (layer !== null) {
            // Always remove the popupopen event
            layer.off('popupopen');
            layer.unbindPopup();

            if (this.map.options.edit && this.isEditable() && this.isEditableByPopup()) {
                layer.bindPopup(this._getPopupHtml(), {
                    'maxWidth': '400',
                    'minWidth': '300',
                    'className': 'popupCustom'
                });

                // Popup trigger function, needs to be outside the synced function to prevent multiple bindings
                // This also cannot be a private function since that'll apparently give different signatures as well
                // (and thus trigger the submit function multiple times when clicked once)
                let popupOpenFn = function () {
                    self._initPopup();
                };

                layer.on('popupopen', popupOpenFn);
            }
        }
    }

    /**
     * Initializes the popup AFTER it's been displayed to the user
     * @param {Attribute|null} parentAttribute
     * @param {String|Number|null} popupId The suffix of the popup's element ids, this map object's id when null
     * @returns {*}
     * @private
     */
    _initPopup(parentAttribute = null, popupId = null) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        let self = this;
        popupId = popupId ?? this.id;

        // Prevent multiple binds to click
        let $submitBtn = $(`#map_${self.options.name}_edit_popup_submit_${popupId}`);
        $submitBtn.unbind('click').bind('click', function () {
            self._popupSubmitClicked();
        });

        refreshSelectPickers();

        let mapObjectName = this.options.name;
        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes')
            ? parentAttribute.attributes : this._getAttributes();

        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attribute = attributes[index];
                let name = attribute.name;

                // Prevent infinite loops when having parentAttributes with no attributes set (enemy npc)
                if (attribute.type === 'object' && attribute !== parentAttribute) {
                    // Recursively init the popup
                    this._initPopup(attribute, popupId);
                } else if (attribute.isEditable()) {
                    if (attribute.type === 'color') {
                        // Clean up the previous instance if any
                        if (typeof attribute._pickr !== 'undefined') {
                            // Unset it after to be sure to clear it for the next time
                            attributes[index]._tempPickrColor = null;
                            attributes[index]._pickr.destroyAndRemove();
                        }
                        attribute._pickr = Pickr.create($.extend(c.map.colorPickerDefaultOptions, {
                            el: `#map_${mapObjectName}_edit_popup_${name}_btn_${popupId}`,
                            default: this._getValue(name, parentAttribute)
                        })).on('save', (color, instance) => {
                            // Apply the new color
                            let newColor = '#' + color.toHEXA().join('');
                            // Only save when the color is valid
                            if (self._getValue(name, parentAttribute) !== newColor && newColor.length === 7) {
                                $(`#map_${mapObjectName}_edit_popup_${name}_${popupId}`).val(newColor);
                            }

                            // Reset ourselves
                            instance.hide();
                        });
                    } else if (attribute.type === 'button') {
                        $(`#map_${mapObjectName}_edit_popup_${name}_${popupId}`).on('click', attribute.clicked);
                    }
                }
            }
        }

        $(`#map_${mapObjectName}_edit_popup_accordion_${popupId}`)
            .off('hide.bs.collapse').on('hide.bs.collapse', function (e) {
            let category = $(e.target).data('category');
            Cookies.set(`map_object_category_visibility_${category}`, 0);
        }).off('show.bs.collapse').on('show.bs.collapse', function (e) {
            let category = $(e.target).data('category');
            Cookies.set(`map_object_category_visibility_${category}`, 1);
        }).find('.collapse').each(function (index, element) {
            let $collapse = $(element);
            let category = $collapse.data('category');

            // When this popup opens, restore the shown/hidden state of the category
            bootstrap.Collapse.getOrCreateInstance(element, {toggle: false})[
                Cookies.get(`map_object_category_visibility_${category}`) === '1' ? 'show' : 'hide'
            ]();
        });
    }

    /**
     * Called when the popup submit button was clicked
     * @param {Attribute|null} parentAttribute
     * @private
     */
    _popupSubmitClicked(parentAttribute = null) {
        console.assert(this instanceof MapObject, 'this was not a MapObject', this);

        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes')
            ? parentAttribute.attributes : this._getAttributes();

        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attribute = attributes[index];
                let name = attribute.name;

                // Color is already set by Pickr
                if (attribute.type === 'object' && attribute.hasOwnProperty('attributes')) {
                    this._popupSubmitClicked(attribute);
                } else if (attribute.isEditable()) {
                    let val = this._readPopupValue(attribute, this.id);

                    this._setValue(name, val, parentAttribute);
                    // Let anyone else know it's changed so they may act upon it
                    this.signal(MapObject.SIGNALS.PROPERTY_CHANGED, {name: name, value: val});
                }
            }
        }

        // Only trigger if we're the root
        if (parentAttribute === null) {
            this.save();
        }
    }

    /**
     * Reads the value the user entered for an attribute in this map object's popup.
     * @param {Attribute} attribute
     * @param {String|Number} popupId The suffix of the popup's element ids
     * @returns {*}
     * @protected
     */
    _readPopupValue(attribute, popupId) {
        let $element = $(`#map_${this.options.name}_edit_popup_${attribute.name}_${popupId}`);
        console.assert($element.length > 0, 'Element must be found!', attribute);

        // Read the value differently based on its type
        let val = $element.val();

        // Do post processing if necessary
        switch (attribute.type) {
            case 'select':
                // If the string contains a numeric value, parse it as such
                let intVal = parseInt(val);
                if ((intVal + '') === val) {
                    val = intVal;
                }
                break;
            case 'bool':
                val = $element.is(':checked') ? 1 : 0;
                break;
            case 'int':
                val = parseInt(val);
                break;
            case 'float':
            case 'double':
                val = parseFloat(val);
                break;
        }

        if (typeof val === 'number' && isNaN(val)) {
            val = null;
        }

        return val;
    }

    /**
     * @typedef {Object} MapObjectPopupOptions
     * @property {String|Number} [id] The suffix of the popup's element ids, this map object's id by default
     * @property {String} [title] The popup's header
     * @property {Function} [isAttributeIncluded] (attribute: Attribute) => Boolean, every editable attribute by default
     * @property {Function} [getTemplateData] (attribute: Attribute, data: Object) => Object, to change what an attribute's template renders
     */

    /**
     * Get the html for the popup as defined by the attributes of this map object
     * @param {Attribute|null} parentAttribute
     * @param {MapObjectPopupOptions} popupOptions
     * @returns {string|array}
     * @private
     */
    _getPopupHtml(parentAttribute = null, popupOptions = {}) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);
        let attributeHtmlByCategory = [];
        let popupId = popupOptions.id ?? this.id;

        let mapObjectName = this.options.name;
        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes')
            ? parentAttribute.attributes : this._getAttributes();

        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attribute = attributes[index];
                let name = attribute.name;

                if (attribute.isEditable() &&
                    (typeof popupOptions.isAttributeIncluded !== 'function' || popupOptions.isAttributeIncluded(attribute))) {
                    let handlebarsTemplate = '';
                    let category = attribute.getCategory();
                    if (!attributeHtmlByCategory.hasOwnProperty(category)) {
                        attributeHtmlByCategory[category] = [];
                    }

                    switch (attribute.type) {
                        // Nested objects should recursively handled
                        case 'object':
                            attributeHtmlByCategory = _.merge(attributeHtmlByCategory, this._getPopupHtml(attribute, popupOptions));
                            continue;
                        case 'select':
                            handlebarsTemplate = 'map_popup_type_select_template';
                            console.assert(attribute.hasOwnProperty('values'), `Attribute must have 'values' property if you choose 'select'!`, attribute);
                            break;
                        case 'textarea':
                            handlebarsTemplate = 'map_popup_type_textarea_template';
                            break;
                        case 'bool':
                            handlebarsTemplate = 'map_popup_type_bool_template';
                            break;
                        case 'color':
                            handlebarsTemplate = 'map_popup_type_color_template';
                            break;
                        case 'button':
                            handlebarsTemplate = 'map_popup_type_button_template';
                            break;
                        case 'int':
                        case 'float':
                        case 'double':
                            handlebarsTemplate = 'map_popup_type_number_template';
                            break;
                        case 'string':
                        case 'text':
                        default:
                            handlebarsTemplate = 'map_popup_type_text_template';
                            break;
                    }

                    let typeTemplate = Handlebars.templates[handlebarsTemplate];

                    let templateData = $.extend({}, getHandlebarsDefaultVariables(), {
                        id: popupId,
                        property: name,
                        map_object_name: mapObjectName,
                        label: lang.get(`js.${mapObjectName}_${name}_label`),
                        description: attribute.hasOwnProperty('description') ? attribute.description : false,
                        value: this._getValue(name, parentAttribute),
                        values: attribute.hasOwnProperty('values') ?
                            (typeof attribute.values === 'function' ? attribute.values() : attribute.values)
                            : [],
                        select_default_label: attribute.type === 'select' ? lang.get(`js.${mapObjectName}_${name}_select_default_label`) : '',
                        show_default: attribute.hasOwnProperty('show_default') ? attribute.show_default : true,
                        live_search: attribute.hasOwnProperty('live_search') ? attribute.live_search : false,
                        multiple: attribute.hasOwnProperty('multiple') ? attribute.multiple : false,
                        buttonType: attribute.hasOwnProperty('buttonType') ? attribute.buttonType : 'info',
                        buttonText: attribute.buttonText ?? 'Do action',
                    });

                    if (typeof popupOptions.getTemplateData === 'function') {
                        templateData = popupOptions.getTemplateData(attribute, templateData);
                    }

                    attributeHtmlByCategory[category].push(typeTemplate(templateData));
                }
            }
        }

        let popupTemplate = Handlebars.templates['map_popup_template'];

        if (parentAttribute === null) {
            let translatedMapObjectName = lang.get(`js.${mapObjectName}`);
            let mapObjectNamePretty = popupOptions.title ??
                (getState().isMapAdmin() ? `${translatedMapObjectName} ${this.id}` : translatedMapObjectName);

            let resultHtml = '';
            let categoryTemplate = Handlebars.templates['map_popup_type_category_template'];
            for (let category in attributeHtmlByCategory) {
                // Don't introduce a category if we didn't want one
                if (category === 'general') {
                    resultHtml += attributeHtmlByCategory[category].join('');
                } else {
                    let visible = Cookies.get(`map_object_category_visibility_${category}`);
                    visible = typeof visible === 'undefined' ? 1 : visible;

                    resultHtml += categoryTemplate($.extend({}, getHandlebarsDefaultVariables(), {
                        id: popupId,
                        html: attributeHtmlByCategory[category].join(''),
                        label: lang.get(`js.map_object_category_${category}_label`),
                        category: category,
                        map_object_name: mapObjectName,
                        map_object_name_pretty: mapObjectNamePretty,
                        readonly: this.map.options.readonly,
                        show: visible === '1'
                    }));
                }
            }

            return popupTemplate($.extend({}, getHandlebarsDefaultVariables(), {
                id: popupId,
                html: resultHtml,
                map_object_name: mapObjectName,
                map_object_name_pretty: mapObjectNamePretty,
                readonly: this.map.options.readonly
            }));
        } else {
            return attributeHtmlByCategory;
        }
    }

    /**
     * Sets this map object to be initialized
     * @private
     */
    _setInitialized() {
        let wasInitialized = this._initialized;
        this._initialized = true;

        if (wasInitialized !== this._initialized) {
            this.signal(MapObject.SIGNALS.OBJECT_INITIALIZED);
        }
    }

    /**
     * Called before the map refreshes. Subclasses extend this rather than registering for the signal again.
     * @param {object} mapBeforeRefreshEvent
     * @protected
     */
    _onMapBeforeRefresh(mapBeforeRefreshEvent) {
        this._cleanDecorator();
    }

    /**
     * Cleans up the decorator of this route, removing it from the map.
     * @private
     */
    _cleanDecorator() {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        if (this.decorator !== null) {
            this.map.leafletMap.removeLayer(this.decorator);

            this.decorator = null;
            this.signal(MapObject.SIGNALS.OBJECT_DECORATORCHANGED, {decorator: this.decorator});
        }
    }

    /**
     * Rebuild the decorators for this route (directional arrows etc).
     * @protected
     */
    _rebuildDecorator() {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        this._cleanDecorator();

        this.decorator = this._getDecorator();
        // Only if set after the getter finished
        if (this.decorator !== null) {
            this.decorator.addTo(this.map.leafletMap);
            this._assignPopup(this.decorator);

            this.signal(MapObject.SIGNALS.OBJECT_DECORATORCHANGED, {decorator: this.decorator});
        }
    }

    /**
     * May be overridden by implementing classes to assign a decorator to the layer.
     * @returns {L.Layer}|null
     * @protected
     */
    _getDecorator() {
        return null;
    }

    /**
     * Populates this map object with a remote map object.
     * @param {object} remoteMapObject As received from the server
     * @param {Attribute|null} parentAttribute If we're parsing a nested attribute, this will be set
     */
    loadRemoteMapObject(remoteMapObject, parentAttribute = null) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        if (remoteMapObject === null) {
            console.warn('Unable to parse empty remoteMapObject');
            return;
        }

        // If we're parsing recursively, get the attributes of the parent instead of the root
        let attributes = parentAttribute !== null && parentAttribute.hasOwnProperty('attributes')
            ? parentAttribute.attributes : this._getAttributes();

        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attribute = attributes[index];
                let name = attribute.name;

                if (remoteMapObject.hasOwnProperty(name)) {
                    let value = remoteMapObject[name];

                    // If we're going to parse this object in a nested way (otherwise calling normal setter is good enough)
                    if (attribute.type === 'object' && attribute.hasOwnProperty('attributes')) {
                        this[name] = {};
                        this.loadRemoteMapObject(value, attribute);
                    } else {
                        // Do some preprocessing if necessary
                        switch (attribute.type) {
                            case 'bool':
                                value = value >= 1;
                                break;
                            case 'int':
                                if (isNumeric(value)) {
                                    value = parseInt(value);
                                }
                                break;
                            case 'float':
                            case 'double':
                                if (isNumeric(value)) {
                                    value = parseFloat(value);
                                }
                                break;
                        }
                        // Assign the attributes from the object
                        if (typeof attribute.setter === 'function') {
                            attribute.setter(value);
                        }
                        // If parent was set, account for it by setting the value inside the object
                        else if (parentAttribute !== null) {
                            this[parentAttribute.name][name] = value;
                        }
                        // Otherwise just set the attribute on the main object (most of the time)
                        else {
                            this[name] = value;
                        }
                    }
                }
            }
        }

        // If the root has finished, we're now initialized
        if (parentAttribute === null) {
            this._setInitialized();
        }
    }

    /**
     * Deletes this object locally; removing it from the screen and everywhere else.
     *
     * @param massDelete boolean
     */
    localDelete(massDelete = false) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        this._deleted = true;
        this.signal(MapObject.SIGNALS.OBJECT_DELETED, {mass_delete: massDelete});
    }

    /**
     * Checks if this map object is initialized yet.
     * @returns {boolean}
     */
    isInitialized() {
        return this._initialized;
    }

    /**
     * Gets if this map object is editable by a popup or through other means.
     * @returns {boolean}
     */
    isEditableByPopup() {
        return true;
    }

    /**
     * Gets if this map object is editable, default is true. May be overridden.
     * @returns {boolean}
     */
    isEditable() {
        return true;
    }

    /**
     * Gets if this map object is deletable, default is true. May be overridden.
     * @returns {boolean}
     */
    isDeletable() {
        return true;
    }

    /**
     * Local objects will never be synced to the server.
     * @returns {boolean}
     */
    isLocal() {
        return this.local;
    }

    /**
     * Sets this map object to be local or not. Local objects will never be synchronized to the server.
     * @param local bool True to sync to the server, false to never sync it.
     */
    setIsLocal(local) {
        this.local = local;
    }

    /**
     * Checks if this object is visible by default.
     * @returns {boolean}
     */
    isDefaultVisible() {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);
        return this._defaultVisible;
    }

    /**
     * Sets this enemy to be visible by default or not. Note: only read/used at initial load in!
     * @param value boolean
     */
    setDefaultVisible(value) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);
        this._defaultVisible = value;
    }

    /**
     * @param {Object} floor
     * @returns {Boolean} True if this map object shows on the floor.
     */
    isOnFloor(floor) {
        return floor.id === this.floor_id;
    }

    /**
     * Checks if this map object should be visible on map or not.
     * @return {boolean}
     */
    shouldBeVisible() {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        let state = getState();
        let debug = state.isDebug();

        // Floor states; most common reason for not being visible
        if (!this.isOnFloor(state.getCurrentFloor())) {
            debug ? console.log(`Hiding map object ${this.id} due to floor current floor ${state.getCurrentFloor().id} not matching object floor ${this.floor_id}`) : null;
            return false;
        }

        // All other states
        let mapContext = state.getMapContext();

        if (!state.isMapAdmin()) {
            if (this.hasOwnProperty('teeming')) {
                // If the map isn't teeming, but the enemy is teeming..
                if (!mapContext.getTeeming() && this.teeming === TEEMING_VISIBLE) {
                    debug ? console.log(`Hiding enemy due to teeming A ${this.id}`) : null;
                    return false;
                }
                // If the map is teeming, but the enemy shouldn't be there for teeming maps..
                else if (mapContext.getTeeming() && this.teeming === TEEMING_HIDDEN) {
                    debug ? console.log(`Hiding enemy due to teeming B ${this.id}`) : null;
                    return false;
                }
            }

            if (this.hasOwnProperty('seasonal_index') && this.seasonal_index !== null) {
                // Ignore seasonal type if not set, but if it's set it must be awakened to hide the enemies based on seasonal_index
                if ((!this.hasOwnProperty('seasonal_type') ||
                        this.seasonal_type === ENEMY_SEASONAL_TYPE_AWAKENED ||
                        this.seasonal_type === ENEMY_SEASONAL_TYPE_TORMENTED
                    ) &&
                    mapContext.getSeasonalIndex() !== this.seasonal_index) {
                    debug ? console.warn(`Hiding enemy due to seasonal_index ${this.id}`) : null;
                    return false;
                }
            }
        }

        if (this.hasOwnProperty('faction')) {
            let faction = mapContext.getFaction();
            if (this.faction !== 'any' && faction !== 'any' && this.faction !== faction) {
                debug ? console.log(`Hiding enemy due to faction ${this.id}`) : null;
                return false;
            }
        }

        return true;
    }

    /**
     * Checks if the current MapObject is visible on the map or not.
     * @returns {*}
     */
    isVisible() {
        return this._visible === null ? false : this._visible;
    }

    /**
     * Sets the map object's visibility state.
     * @param visible
     */
    setVisible(visible) {
        let wasVisible = this._visible;
        this._visible = visible;
        // If there was a change
        if (wasVisible !== visible) {
            if (visible) {
                this.signal(MapObject.SIGNALS.SHOWN, {visible: visible});
            } else {
                this.signal(MapObject.SIGNALS.HIDDEN, {visible: visible});
            }
        }
    }

    /**
     * Checks if this map object is visible and if it's layer's bounds are actually on the map.
     * @param {L.LatLngBounds|null} bounds
     * @returns {*}
     */
    isVisibleOnScreen(bounds = null) {
        let result = false;
        if (this.layer !== null && this.isVisible()) {
            if (bounds === null) {
                bounds = this.map.leafletMap.getBounds();
            }
            result = bounds.contains(this.layer.getLatLng())
        }
        return result;
    }

    /**
     * Unbinds the tooltip from this map object.
     */
    unbindTooltip() {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);
        this.layer.unbindTooltip();
    }

    /**
     * Applies the tooltip to this map object if applicable.
     */
    bindTooltip() {

    }

    /**
     * Unbinds and binds the tooltip again.
     */
    rebindTooltip() {
        if (this.layer !== null) {
            this.unbindTooltip();
        }
        this.bindTooltip();
    }

    /**
     * Sets the synced state of the map object. Will adjust the colors of the layer if colors are set.
     * @param {Boolean} value True to set the status to synced, false to unsynced.
     * @param {Boolean} massSave True during a mass save action.
     */
    setSynced(value, massSave = false) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        // If we're synced, trigger the synced event
        if (value) {
            // Refresh the tooltip
            this.bindTooltip();
            this._assignPopup();

            this.signal(MapObject.SIGNALS.OBJECT_CHANGED, {mass_save: massSave});
        }

        this.synced = value;
    }

    /**
     * Called when the layer should be initialized.
     */
    onLayerInit() {
        let self = this;
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        self.layer.on('draw:edited', function () {
            // Changed = gone out of sync
            self.setSynced(false);
        });
    }

    /**
     * Called when this map object was saved successfully.
     * @param {object} json The JSON response (if any).
     * @param {Boolean} massSave True if the source of saving came from a mass-save action
     */
    onSaveSuccess(json, massSave = false) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

    }

    /**
     * Called when this map object was deleted successfully.
     * @param {object} json The JSON response (if any).
     * @param {Boolean} massDelete True if the source of deletion came from a mass-delete action
     */
    onDeleteSuccess(json, massDelete = false) {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        this.cleanup();
    }

    /**
     * Get the data that should be sent to the server.
     * @param {string|array} fields
     * @returns {{}}
     */
    getSaveData(fields = '*') {
        console.assert(this instanceof MapObject, 'this is not a MapObject', this);

        if (typeof fields === 'object' && !fields.includes('id')) {
            fields.push('id');
        }

        // Construct the data to send to the server
        let data = {};
        let attributes = this._getAttributes();

        for (let index in attributes) {
            if (attributes.hasOwnProperty(index)) {
                let attribute = attributes[index];
                let name = attribute.name;

                // Either do all when fields is *, or when it's whitelisted explicitly
                if ((fields === '*' || fields.includes(name)) && attribute.isSaveable() && attribute.isEditableAdmin()) {
                    if (attribute.type === 'object' && attribute.hasOwnProperty('attributes')) {
                        // Loop over all attributes in the object and assign
                        let obj = {};
                        for (let childIndex in attribute.attributes) {
                            if (attribute.attributes.hasOwnProperty(childIndex)) {
                                let childAttribute = attribute.attributes[childIndex];
                                if (childAttribute.isSaveable() && childAttribute.isEditableAdmin()) {
                                    // Multiple select means send as an array
                                    if (attribute.hasOwnProperty('multiple') && attribute.multiple) {
                                        obj[childAttribute.name + '[]'] = this._getValue(childAttribute.name, attribute);
                                    } else {
                                        obj[childAttribute.name] = this._getValue(childAttribute.name, attribute);
                                    }
                                }
                            }
                        }

                        data[name] = obj;
                    } else if (attribute.type === 'bool') {
                        data[name] = this._getValue(name) ? 1 : 0;
                    } else {
                        // Multiple select means send as an array
                        if (attribute.hasOwnProperty('multiple') && attribute.multiple) {
                            data[name + '[]'] = this._getValue(name);
                        } else {
                            data[name] = this._getValue(name);
                        }
                    }
                }
            }
        }

        return data;
    }

    /**
     * A counter of local changes that a save response would overwrite. save() compares it before and after the
     * request to detect a response that is outdated. Never changes by default.
     * @returns {Number}
     * @protected
     */
    _getSaveRevision() {
        return 0;
    }

    /**
     * Returns the part of an outdated save response that may still be applied onto this object.
     * @param {Object} json The save response.
     * @returns {Object}
     * @protected
     */
    _getOutdatedSaveResponseToApply(json) {
        return json;
    }

    /**
     * Saves this map object to the server.
     */
    save() {
        if (this.isLocal()) {
            return;
        }
        let mapObjectName = this.options.name;

        let self = this;
        console.assert(this instanceof MapObject, 'this was not a MapObject', this);

        self.signal(MapObject.SIGNALS.SAVE_BEFORESEND);

        let has_route_model_binding = this.options.hasOwnProperty('has_route_model_binding') ? this.options.has_route_model_binding : false;
        let saveRevision = this._getSaveRevision();
        let saveSequence = ++this._saveSequence;
        this._sentSaveRevision = saveRevision;

        $.ajax({
            type: self.id > 0 && has_route_model_binding ? 'PUT' : 'POST',
            url: (this.options.hasOwnProperty('save_url') ? this.options.save_url :
                    `/ajax/${getState().getMapContext().getPublicKey()}/${this.options.route_suffix}`) +
                (self.id > 0 && has_route_model_binding ? `/${self.id}` : ''),
            dataType: 'json',
            data: this.getSaveData(),
            beforeSend: function () {
                $(`#map_${mapObjectName}_edit_popup_submit_${self.id}`).attr('disabled', 'disabled');
            },
            success: function (json) {
                let currentRevision = self._getSaveRevision();
                // A newer response was already applied; this one would only roll its attributes back
                let isSuperseded = saveSequence < self._appliedSaveSequence;
                let hasUnsentChanges = currentRevision !== saveRevision && currentRevision !== self._sentSaveRevision;

                if (!isSuperseded) {
                    self._appliedSaveSequence = saveSequence;

                    // The response echoes what was sent; local changes made while it was in flight must survive it
                    self.loadRemoteMapObject(currentRevision !== saveRevision ? self._getOutdatedSaveResponseToApply(json) : json);
                }

                self.setSynced(true);
                self.map.leafletMap.closePopup();
                // ID may have changed - refresh it
                self._assignPopup();

                self.signal(MapObject.SIGNALS.SAVE_SUCCESS, {json: json});

                if (!isSuperseded) {
                    self.onSaveSuccess(json);
                }

                // Nothing else is guaranteed to save the newer local state: an enemy selection ignores this object's
                // changes until this response's save:success when it was opened while the save was in flight
                if (hasUnsentChanges && !self._deleted && !self._isDeleteInFlight) {
                    self.save();
                }
            },
            complete: function () {
                $(`#map_${mapObjectName}_edit_popup_submit_${self.id}`).removeAttr('disabled');
                self.signal(MapObject.SIGNALS.SAVE_COMPLETE);
            },
            error: function (xhr, textStatus, errorThrown) {
                // Even if we were synced, make sure user knows it's no longer / an error occurred
                // (unless a newer save already succeeded, so the server holds a newer state than this request carried)
                if (saveSequence >= self._appliedSaveSequence) {
                    self.setSynced(false);
                }

                if (saveSequence === self._saveSequence) {
                    self._sentSaveRevision = null;
                }

                let mapContext = getState().getMapContext();

                if (typeof xhr.responseJSON === 'object' &&
                    typeof xhr.responseJSON.message === 'string' &&
                    mapContext instanceof MapContextDungeonRoute &&
                    xhr.responseJSON.message === `No query results for model [${mapContext.getDungeonRouteClass()}] ${mapContext.getPublicKey()}`) {
                    // Route has been removed! Show a modal to the user
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('dungeonroute_removed_modal')).show();
                } else {
                    defaultAjaxErrorFn(xhr, textStatus, errorThrown);
                }

                self.signal(MapObject.SIGNALS.SAVE_ERROR);
            }
        });
    }

    /**
     * Deletes this object from the server.
     */
    delete() {
        if (this.isLocal()) {
            return;
        }

        let self = this;
        console.assert(this instanceof MapObject, 'this was not a MapObject', this);

        this._isDeleteInFlight = true;

        $.ajax({
            type: 'POST',
            url: this.options.hasOwnProperty('delete_url') ? this.options.delete_url :
                `/ajax/${getState().getMapContext().getPublicKey()}/${this.options.route_suffix}/${this.id}`,
            dataType: 'json',
            data: {
                _method: 'DELETE'
            },
            success: function (json) {
                self.localDelete();

                self.signal(MapObject.SIGNALS.DELETE_SUCCESS, {json: json});

                self.onDeleteSuccess(json);
            },
            error: function (xhr, textStatus, errorThrown) {
                self._isDeleteInFlight = false;

                // Even if we were synced, make sure user knows it's no longer / an error occurred
                self.setSynced(false);

                defaultAjaxErrorFn(xhr, textStatus, errorThrown);
            }
        });
    }

    toString() {
        return 'MapObject-' + this.id;
    }

    cleanup() {
        this.map.unregister(DungeonMap.SIGNALS.MAP_BEFOREREFRESH, this);

        this._cleanupSignals();
        this._cleanDecorator();

        super.cleanup();
    }
}
