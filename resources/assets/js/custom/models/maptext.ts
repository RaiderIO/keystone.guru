import {MAP_TEXT_PANE, c} from '../constants.ts';
import {DungeonMap} from '../dungeonmap.ts';
import {Attribute} from './attribute.ts';
import {MapObject} from './mapobject.ts';
import {MapTextEditor} from './maptexteditor.ts';
import {createMapTextIcon, createMapTextLabel, renderMapTextLabel, type MapTextAlign, type MapTextStyle} from './maptextlabel.ts';
import {getMapTextPlainText, parseMapText} from './maptextmarkup.ts';
import type {Floor} from '../../types/mapping.d.ts';

L.Draw.MapText = L.Draw.Marker.extend({
    statics: {
        TYPE: 'maptext'
    },
    initialize: function (this: any, map: InstanceType<typeof L.DrawMap>, options: Record<string, any>) {
        this.type = L.Draw.MapText.TYPE;
        this._initialLabelText = L.drawLocal.draw.handlers.marker.tooltip.start;

        let label = createMapTextLabel();
        renderMapTextLabel(label, MapText.getDefaultStyle());
        L.Draw.Feature.prototype.initialize.call(this, map, {...options, icon: createMapTextIcon(label)});
    },
    // Leaflet.draw leaves no way to pass on the pane of the marker it creates
    _fireCreatedEvent: function (this: any) {
        let marker = L.marker(this._marker.getLatLng(), {icon: this.options.icon, pane: MAP_TEXT_PANE});
        (L.Draw.Feature.prototype as any)._fireCreatedEvent.call(this, marker);
    }
});

/** Text the author of a route wrote on its map */
export class MapText extends MapObject implements MapTextStyle {
    declare layer: L.Marker | null;
    declare floor_id: number;
    declare text: string;
    declare color: string;
    declare font_size: number;
    declare font_scale: number;
    declare align: MapTextAlign;
    declare background: boolean;
    declare rotation: number | null;
    declare _label: HTMLElement;
    /** Whether the user just placed this text, and has yet to write it */
    declare _isJustPlaced: boolean;
    /** What the server last said the text looks like */
    declare _savedStyle: Partial<MapTextStyle>;
    declare _savesInFlight: number;
    declare _afterSaving: (() => void) | null;
    /** Edits the text while the popup is open */
    declare _editor: MapTextEditor | null;

    constructor(map: DungeonMap, layer: L.Marker | null) {
        super(map, layer, {name: 'map_text', route_suffix: 'maptext', has_route_model_binding: true});

        this.label = 'MapText';
        this._label = createMapTextLabel();
        this._isJustPlaced = false;
        this._savedStyle = {};
        this._savesInFlight = 0;
        this._afterSaving = null;
        this._editor = null;

        this.setSynced(false);
        this.register(MapObject.SIGNALS.OBJECT_CHANGED, this, this._onObjectChanged.bind(this));
        this.register(MapObject.SIGNALS.SAVE_BEFORESEND, this, this._onSaveBeforeSend.bind(this));
        this.register(MapObject.SIGNALS.SAVE_COMPLETE, this, this._onSaveComplete.bind(this));
        // The popup keeps what the user entered, to be corrected
        this.register(MapObject.SIGNALS.SAVE_ERROR, this, this._restoreSavedStyle.bind(this));
    }

    static getDefaultStyle(): MapTextStyle {
        return {
            text: lang.get('js.map_text_default_text'),
            color: c.map.mapText.defaultColor,
            font_size: c.map.mapText.defaultFontSize,
            align: 'left',
            background: false,
            rotation: null,
        };
    }

    /**
     * @inheritDoc
     */
    _getAttributes(force: boolean = false): Attribute[] {
        console.assert(this instanceof MapText, 'this is not a MapText', this);

        if (this._cachedAttributes !== null && !force) {
            return this._cachedAttributes;
        }

        let self = this;
        let defaultStyle = MapText.getDefaultStyle();

        return this._cachedAttributes = super._getAttributes(force).concat([
            new Attribute({
                name: 'floor_id',
                type: 'int',
                edit: false, // Not directly changeable by user
                default: (getState().getCurrentFloor() as Floor).id
            }),
            new Attribute({
                name: 'text',
                type: 'textarea',
                default: defaultStyle.text
            }),
            new Attribute({
                name: 'color',
                type: 'color',
                default: defaultStyle.color
            }),
            new Attribute({
                name: 'font_size',
                type: 'select',
                values: c.map.mapText.fontSizes.map((fontSize) => ({id: fontSize, name: `${fontSize}`})),
                show_default: false,
                default: defaultStyle.font_size
            }),
            new Attribute({
                name: 'font_scale',
                type: 'float',
                edit: false,
                save: false,
                default: 1
            }),
            new Attribute({
                name: 'align',
                type: 'select',
                values: (['left', 'center', 'right'] as MapTextAlign[]).map((align) => ({id: align, name: lang.get(`js.map_text_align_${align}`)})),
                show_default: false,
                default: defaultStyle.align
            }),
            new Attribute({
                name: 'background',
                type: 'bool',
                default: defaultStyle.background
            }),
            new Attribute({
                name: 'rotation',
                type: 'int',
                default: defaultStyle.rotation
            }),
            new Attribute({
                name: 'lat',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer!.getLatLng().lat;
                }
            }),
            new Attribute({
                name: 'lng',
                type: 'float',
                edit: false,
                getter: function () {
                    return self.layer!.getLatLng().lng;
                }
            })
        ]);
    }

    /**
     * @inheritDoc
     */
    onLayerInit(): void {
        super.onLayerInit();

        this.layer!.setIcon(createMapTextIcon(this._label));
        this._refreshLabel();
    }

    /**
     * @inheritDoc
     */
    save(): void {
        this._isJustPlaced = this.id <= 0;

        super.save();
    }

    /**
     * @inheritDoc
     */
    onSaveSuccess(json: any, massSave: boolean = false): void {
        super.onSaveSuccess(json, massSave);

        if (this._isJustPlaced) {
            this.layer?.openPopup();
            this._isJustPlaced = false;
        }
    }

    /**
     * @inheritDoc
     */
    _assignPopup(layer: L.Layer | null = null): void {
        super._assignPopup(layer);

        // This popup is tall enough to end up beneath the page's header, which would cover its text field
        let popup = (layer ?? this.layer)?.getPopup();
        if (popup) {
            popup.options.autoPanPaddingTopLeft = c.map.mapText.popupPanPadding;
        }
    }

    /**
     * @inheritDoc
     */
    _initPopup(parentAttribute: Attribute | null = null, popupId: string | number | null = null): void {
        super._initPopup(parentAttribute, popupId);

        let $text = $<HTMLTextAreaElement>(`#map_${this.options.name}_edit_popup_text_${this.id}`);
        this._editor?.destroy();
        this._editor = new MapTextEditor($text[0], () => this.text);
        // The popup is made anew every time it opens, and takes these listeners with it when it closes
        $text.closest('.leaflet-popup-content').off('.maptext').on('input.maptext change.maptext', this._previewLabel.bind(this));
        // Pickr fills in the colour's input without an event
        this._findAttributeByName('color', this._getAttributes())?._pickr?.on('save', this._previewLabel.bind(this));
        this.layer!.off('popupclose').once('popupclose', () => {
            this._editor?.destroy();
            this._editor = null;
            this._refreshLabel();
        });

        if (this._isJustPlaced) {
            this._editor.selectAll();
        }
    }

    /**
     * @inheritDoc
     */
    _readPopupValue(attribute: Attribute, popupId: string | number): string | number | string[] | null | undefined {
        if (attribute.name === 'text' && this._editor) {
            return this._editor.getMarkup();
        }

        return super._readPopupValue(attribute, popupId);
    }

    /**
     * @inheritDoc
     */
    loadRemoteMapObject(remoteMapObject: Record<string, any> | null, parentAttribute: Attribute | null = null): void {
        super.loadRemoteMapObject(remoteMapObject, parentAttribute);

        this._savedStyle = {
            text: this.text,
            color: this.color,
            font_size: this.font_size,
            align: this.align,
            background: this.background,
            rotation: this.rotation,
        };
    }

    /**
     * @returns Whether an answer to a save of this text is still to come
     */
    isSaving(): boolean {
        return this._savesInFlight > 0;
    }

    /**
     * Calls back once every save of this text was answered, at once when they all were. The last callback wins.
     */
    afterSaving(callback: () => void): void {
        if (this.isSaving()) {
            this._afterSaving = callback;
        } else {
            callback();
        }
    }

    _onSaveBeforeSend(): void {
        this._savesInFlight++;
    }

    _onSaveComplete(): void {
        this._savesInFlight--;

        if (!this.isSaving()) {
            let afterSaving = this._afterSaving;
            this._afterSaving = null;
            afterSaving?.();
        }
    }

    _restoreSavedStyle(): void {
        Object.assign(this, this._savedStyle);
    }

    /**
     * An open popup keeps what the user entered when somebody else changes this text, and so does its preview.
     */
    _onObjectChanged(): void {
        if (this._openPopup) {
            this._previewLabel();
        } else {
            this._refreshLabel();
        }
    }

    _refreshLabel(): void {
        renderMapTextLabel(this._label, this);
    }

    /**
     * Shows what the user is entering in the popup before it is saved.
     */
    _previewLabel(): void {
        let style: Record<string, any> = {font_scale: this.font_scale};
        for (let attribute of this._getAttributes()) {
            if (attribute.isEditable()) {
                style[attribute.name] = this._readPopupValue(attribute, this.id);
            }
        }

        renderMapTextLabel(this._label, style as MapTextStyle);
    }

    toString(): string {
        return `${lang.get('js.map_text')} (${getMapTextPlainText(parseMapText(this.text)).substring(0, 50)})`;
    }

    /**
     * @inheritDoc
     */
    cleanup(): void {
        super.cleanup();

        this.unregister([
            MapObject.SIGNALS.OBJECT_CHANGED, MapObject.SIGNALS.SAVE_BEFORESEND, MapObject.SIGNALS.SAVE_COMPLETE, MapObject.SIGNALS.SAVE_ERROR
        ], this);
    }
}
