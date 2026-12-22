import {DungeonMap} from '../../../dungeonmap.js';
import {Signalable} from '../../../signalable.ts';
import {ViewPortHandler} from './viewport.ts';

describe('ViewPortHandler', () => {
    test.each(['moveend', 'zoomlevelschange'])('cleanup_givenALoadedMap_stopsSendingTheViewPortOn%s', (eventName) => {
        // Arrange
        const leafletMap = new L.Evented();
        const map = Object.assign(Object.create(DungeonMap.prototype), new Signalable(), {leafletMap: leafletMap});
        const handler = new ViewPortHandler({map: map});
        handler._sendViewPort = vi.fn();
        map.signal(DungeonMap.SIGNALS.MAP_MAPOBJECTGROUPSLOADED);
        const listeningBefore = leafletMap.listens(eventName);

        // Act
        handler.cleanup();

        // Assert
        expect(listeningBefore).toBe(true);
        expect(leafletMap.listens(eventName)).toBe(false);
    });
});
