import {isColorDark} from '../colorutil.ts';
import {c} from '../constants.ts';
import {createMapTextContent} from './maptextmarkup.ts';

export type MapTextAlign = 'left' | 'center' | 'right';

/** How a text looks; MapText.php documents the fields. */
export interface MapTextStyle {
    text: string;
    color: string;
    font_size: number;
    /** What the server says the font size is to be multiplied by on the floor shown */
    font_scale?: number;
    align: MapTextAlign;
    background: boolean;
    rotation: number | null;
}

/** On the map's container, so that every pane with texts in it follows */
const SCALE_PROPERTY = '--map-text-scale';

const trackedLeafletMaps = new WeakSet<L.Map>();

/**
 * @returns By how much a text's font size is to be scaled at the zoom level, so that the text keeps its size relative
 * to the map
 */
export function getMapTextScale(leafletMap: L.Map, zoom: number): number {
    return leafletMap.getZoomScale(zoom, 0) / c.map.mapText.pixelsPerMapUnit;
}

/**
 * Keeps the texts on the map at the scale of its zoom level from now on.
 */
export function trackMapTextScale(leafletMap: L.Map): void {
    if (trackedLeafletMaps.has(leafletMap)) {
        return;
    }
    trackedLeafletMaps.add(leafletMap);

    let applyScale = (zoom: number): void => {
        leafletMap.getContainer().style.setProperty(SCALE_PROPERTY, `${getMapTextScale(leafletMap, zoom)}`);
    };

    // zoomanim announces the zoom level an animation is heading for, so that the texts grow along with the map
    leafletMap.on('zoomanim', (event) => applyScale((event as L.ZoomAnimEvent).zoom));
    leafletMap.on('zoom', () => applyScale(leafletMap.getZoom()));
    leafletMap.whenReady(() => applyScale(leafletMap.getZoom()));
}

/**
 * @returns The element of a text, to be filled by renderMapTextLabel()
 */
export function createMapTextLabel(): HTMLElement {
    let label = document.createElement('div');
    label.className = 'map_text_label';

    return label;
}

/**
 * Makes the label show the text in its style.
 */
export function renderMapTextLabel(label: HTMLElement, style: MapTextStyle): void {
    label.className = [
        'map_text_label',
        `map_text_label_${style.align}`,
        style.background ? 'map_text_label_background' : (isColorDark(style.color) ? 'map_text_label_halo_light' : 'map_text_label_halo_dark'),
    ].join(' ');
    label.style.color = style.color;
    label.style.fontSize = `${style.font_size * (style.font_scale ?? 1)}px`;
    // CSS turns clockwise
    label.style.setProperty('--map-text-rotation', `${-(style.rotation ?? 0)}deg`);
    label.replaceChildren(createMapTextContent(style.text));
}

/**
 * @returns The icon of a marker at the text's position. The label belongs to one marker at a time.
 */
export function createMapTextIcon(label: HTMLElement): L.DivIcon {
    let scaled = document.createElement('div');
    scaled.className = 'map_text_scale';
    scaled.appendChild(label);

    return L.divIcon({
        html: scaled,
        className: 'map_text_icon',
        iconSize: null as unknown as undefined,
        iconAnchor: [0, 0],
    });
}
