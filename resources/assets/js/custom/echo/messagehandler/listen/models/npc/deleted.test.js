import {MessageHandler} from '../../../messagehandler.ts';
import {NpcDeletedHandler} from './deleted.ts';

// NpcDeletedEvent extends ModelDeletedEvent, so its payload names the npc by model_id and carries no model.

function makeHandler(mapContext) {
    global.getState = () => ({getMapContext: () => mapContext});
    // The base class re-maps the event by its __name and looks up the sending echo user
    vi.spyOn(MessageHandler.prototype, 'onReceive').mockImplementation(() => {});

    return new NpcDeletedHandler({map: {}});
}

describe('NpcDeletedHandler', () => {
    test('onReceive_givenDeletedPayload_removesNpcByModelId', () => {
        // Arrange
        let mapContext = {removeRawNpcById: vi.fn()};
        let handler = makeHandler(mapContext);

        // Act
        handler.onReceive({
            __name:            'npc-deleted',
            context_route_key: 'the-vortex-pinnacle',
            context_class:     'App\\Models\\Dungeon',
            user:              {public_key: 'remote-user', name: 'Wotuu', color: '#ff0000'},
            model_id:          42,
            model_class:       'App\\Models\\Npc\\Npc',
        });

        // Assert
        expect(mapContext.removeRawNpcById).toHaveBeenCalledWith(42);
    });
});
