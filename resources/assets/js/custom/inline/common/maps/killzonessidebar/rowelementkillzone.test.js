// The pull and the map are stubs; the map context and the pull selections are the real ones.
import {rawMapContext} from '../../../../../test/fixtures/rawMapContext.js';
import {MapContextLiveSession} from '../../../../mapcontext/mapcontextlivesession.js';
import {SelectKillZoneEnemySelectionOverpull} from '../../../../mapstate/enemyselection/selectkillzoneenemyselectionoverpull.js';
import {ViewKillZoneEnemySelection} from '../../../../mapstate/enemyselection/viewkillzoneenemyselection.js';
import {KillZone} from '../../../../models/killzone.ts';
import {RowElementKillZone} from './rowelementkillzone.js';

const jQuery = require('jquery');

describe('RowElementKillZone row click', () => {
    let previousJquery;
    let previousGetState;
    let killZone;
    let map;
    let mapContext;

    beforeEach(() => {
        previousJquery = globalThis.$;
        previousGetState = globalThis.getState;
        globalThis.$ = jQuery;

        document.body.innerHTML = '<div id="map_killzonessidebar_killzone_7" class="map_killzonessidebar_killzone selectable" data-id="7"></div>';

        killZone = Object.assign(Object.create(KillZone.prototype), {id: 7});
        map = {
            options: {edit: false},
            mapState: null,
            mapObjectGroupManager: {
                getKillZoneMapObjectGroup: () => ({findMapObjectById: (id) => (id === killZone.id ? killZone : null)}),
            },
            getMapState() {
                return this.mapState;
            },
            setMapState(mapState) {
                this.mapState = mapState;
            },
            focusOnKillZone: vi.fn(),
        };
        globalThis.getState = () => ({getDungeonMap: () => map, getMapContext: () => mapContext});
    });

    afterEach(() => {
        globalThis.$ = previousJquery;
        globalThis.getState = previousGetState;
        document.body.innerHTML = '';
    });

    function clickRow() {
        const row = Object.assign(Object.create(RowElementKillZone.prototype), {killZone: killZone});
        row._selectKillZoneByMapObject(killZone);
    }

    test('click_givenALiveSessionTheUserMayMarkOverpullsIn_startsSelectingOverpulls', () => {
        // Arrange
        mapContext = new MapContextLiveSession(rawMapContext({mayMarkOverpulls: true}));

        // Act
        clickRow();

        // Assert
        expect(map.mapState).toBeInstanceOf(SelectKillZoneEnemySelectionOverpull);
        expect(map.mapState.getMapObject()).toBe(killZone);
    });

    test('click_givenALiveSessionTheUserMayNotMarkOverpullsIn_startsViewingThePull', () => {
        // Arrange
        mapContext = new MapContextLiveSession(rawMapContext({mayMarkOverpulls: false}));

        // Act
        clickRow();

        // Assert
        expect(map.mapState).toBeInstanceOf(ViewKillZoneEnemySelection);
        expect(map.mapState.getMapObject()).toBe(killZone);
    });
});
