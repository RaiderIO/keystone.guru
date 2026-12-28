import {CHAINED_PULL_PANE} from '../constants.ts';
import {KillZonePath} from './killzonepath.ts';

/**
 * A line that tells its listeners when it is put on the map or taken off it, as a Leaflet layer does.
 */
class FakeLine {
    constructor(latLngs, options) {
        this.latLngs = latLngs;
        this.options = options;
        this.map = null;
        this.listeners = [];
    }

    getLatLngs() {
        return this.latLngs;
    }

    on(events, fn, context) {
        events.split(' ').forEach(event => this.listeners.push({event, fn, context}));
    }

    off(events, fn, context) {
        this.listeners = this.listeners.filter(listener =>
            !events.split(' ').includes(listener.event) || listener.fn !== fn || listener.context !== context);
    }

    addTo(map) {
        this.map = map;
        this._fire('add');
    }

    remove() {
        this.map = null;
        this._fire('remove');
    }

    _fire(event) {
        this.listeners.filter(listener => listener.event === event).forEach(({fn, context}) => fn.call(context));
    }
}

const latLngs = [[1, 1], [2, 2]];

/**
 * @returns {{path: KillZonePath, leafletMap: Object, borders: FakeLine[]}}
 */
function buildPath() {
    const borders = [];
    vi.stubGlobal('L', {
        polyline: (borderLatLngs, options) => {
            borders.push(new FakeLine(borderLatLngs, options));
            return borders.at(-1);
        },
    });

    const panes = {};
    const leafletMap = {
        getPane: (name) => panes[name],
        createPane: (name) => (panes[name] = {style: {}}),
        hasLayer: (layer) => layer.map === leafletMap,
    };
    const path = Object.assign(Object.create(KillZonePath.prototype), {
        map: {leafletMap: leafletMap, options: {}},
        layer: new FakeLine(latLngs, {weight: 4}),
        _chainedBorderLayer: null,
    });
    path.layer.addTo(leafletMap);

    return {path, leafletMap, borders};
}

describe('KillZonePath.setChained', () => {
    afterEach(() => {
        vi.unstubAllGlobals();
    });

    it('setChained_givenAPathOnTheMap_drawsAWiderLineUnderneathIt', () => {
        // Arrange
        const {path, leafletMap, borders} = buildPath();

        // Act
        path.setChained(true);
        path.setChained(true);

        // Assert
        expect(borders).toHaveLength(1);
        expect(borders[0].map).toBe(leafletMap);
        expect(borders[0].latLngs).toEqual(latLngs);
        expect(borders[0].options.pane).toBe(CHAINED_PULL_PANE);
        expect(borders[0].options.weight).toBeGreaterThan(4);
    });

    it('setChained_givenAnUnchainedPath_drawsNothing', () => {
        // Arrange
        const {path, leafletMap, borders} = buildPath();

        // Act
        path.setChained(false);

        // Assert
        expect(borders).toHaveLength(0);
        expect(leafletMap.getPane(CHAINED_PULL_PANE)).toBeUndefined();
    });

    it('setChained_givenThePathIsHiddenAndShown_followsThePath', () => {
        // Arrange
        const {path, leafletMap, borders} = buildPath();
        path.setChained(true);

        // Act
        path.layer.remove();
        const whileHidden = borders[0].map;
        path.layer.addTo(leafletMap);

        // Assert
        expect(whileHidden).toBeNull();
        expect(borders[0].map).toBe(leafletMap);
    });

    it('setChained_givenNoLongerChained_removesTheBorderForGood', () => {
        // Arrange
        const {path, leafletMap, borders} = buildPath();
        path.setChained(true);
        const mapBefore = borders[0].map;

        // Act
        path.setChained(false);
        const mapAfter = borders[0].map;
        path.layer.addTo(leafletMap);

        // Assert
        expect(mapBefore).toBe(leafletMap);
        expect(mapAfter).toBeNull();
        expect(borders[0].map).toBeNull();
        expect(borders).toHaveLength(1);
    });
});
