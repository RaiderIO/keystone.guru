import {DungeonMap} from '../dungeonmap.ts';
import {MapObjectGroup} from '../mapobjectgroups/mapobjectgroup.ts';
import {Signalable} from '../signalable.ts';
import {AdminDungeonMap} from './admindungeonmap.ts';

global.$ = require('jquery');
global.gju = require('geojson-utils');

const PACK_COLOR = '#5993d2';
const FLOOR_ID = 1;

class TestMapObjectGroup extends Signalable {
    static SIGNALS = MapObjectGroup.SIGNALS;

    constructor(objects = []) {
        super();
        this.objects = objects;
    }
}

function createPack() {
    return {id: 5, floor_id: FLOOR_ID, layer: L.polygon([[0, 0], [0, 10], [10, 10], [10, 0]], {fillColor: PACK_COLOR, color: PACK_COLOR})};
}

function createMap(enemyGroup, packGroup) {
    return Object.assign(Object.create(AdminDungeonMap.prototype), new Signalable(), {
        leafletMap: new L.Evented(),
        mapObjectGroupManager: {
            getEnemyMapObjectGroup: () => enemyGroup,
            getEnemyPackMapObjectGroup: () => packGroup,
        },
    });
}

describe('EnemyAttaching', () => {
    beforeEach(() => {
        vi.useFakeTimers();
        vi.spyOn(DungeonMap.prototype, 'refreshLeafletMap').mockImplementation(() => {
        });
        global.getState = () => ({getCurrentFloor: () => ({id: FLOOR_ID})});
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.restoreAllMocks();
    });

    test('mouseMove_givenAFloorSwitchAndThePackIsLeft_restoresThePackColor', () => {
        // Arrange
        const pack = createPack();
        const map = createMap(new TestMapObjectGroup(), new TestMapObjectGroup([pack]));
        map.refreshLeafletMap();
        map.refreshLeafletMap();
        map.leafletMap.fire(L.Draw.Event.DRAWSTART, {layerType: 'enemy'});
        map.leafletMap.fire('mousemove', {latlng: L.latLng(5, 5)});
        const colorInside = pack.layer.options.fillColor;
        vi.advanceTimersByTime(300);

        // Act
        map.leafletMap.fire('mousemove', {latlng: L.latLng(50, 50)});

        // Assert
        expect(colorInside).not.toBe(PACK_COLOR);
        expect(pack.layer.options.fillColor).toBe(PACK_COLOR);
    });

    test('refreshLeafletMap_givenAnEnemyIsBeingPlaced_stopsTrackingTheMouse', () => {
        // Arrange
        const pack = createPack();
        const map = createMap(new TestMapObjectGroup(), new TestMapObjectGroup([pack]));
        map.refreshLeafletMap();
        map.leafletMap.fire(L.Draw.Event.DRAWSTART, {layerType: 'enemy'});
        map.leafletMap.fire('mousemove', {latlng: L.latLng(5, 5)});
        const trackingBefore = map.leafletMap.listens('mousemove');

        // Act
        map.refreshLeafletMap();

        // Assert
        expect(trackingBefore).toBe(true);
        expect(map.leafletMap.listens('mousemove')).toBe(false);
        expect(pack.layer.options.fillColor).toBe(PACK_COLOR);
    });

    test('refreshLeafletMap_givenAFloorSwitch_leavesNoGroupListenerBehind', () => {
        // Arrange
        const enemyGroup = new TestMapObjectGroup();
        const packGroup = new TestMapObjectGroup();
        const map = createMap(enemyGroup, packGroup);
        const countListeners = () => [enemyGroup, packGroup].flatMap((group) => [...group._signals.values()]).flat().length;
        map.refreshLeafletMap();
        const listenersBefore = countListeners();

        // Act
        map.refreshLeafletMap();

        // Assert
        expect(listenersBefore).toBeGreaterThan(0);
        expect(countListeners()).toBe(listenersBefore);
    });
});
