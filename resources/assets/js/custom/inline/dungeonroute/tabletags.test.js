import {DungeonRouteTableTagsHandler} from './tabletags.ts';

describe('DungeonRouteTableTagsHandler', () => {
    let previousGlobals;
    let handler;

    beforeEach(() => {
        previousGlobals = Object.fromEntries(['$', 'lang', 'showSuccessNotification'].map(key => [key, globalThis[key]]));
        globalThis.$ = require('jquery');
        globalThis.lang = {get: (key) => key};
        globalThis.showSuccessNotification = vi.fn();
        vi.spyOn($, 'ajax').mockImplementation(() => {
        });
        handler = new DungeonRouteTableTagsHandler({
            options: {
                createTagUrl: '/ajax/tag',
                deleteTagUrl: '/ajax/tag/:id',
                teamPublicKey: 'team123',
                currentUserPublicKey: 'user123',
            },
        });
        handler._addTagPublicKey = 'abc123';
    });

    afterEach(() => {
        Object.assign(globalThis, previousGlobals);
    });

    it('_createTag_givenATeamsTable_createsATagOfThatTeam', () => {
        // Act
        handler._createTag('Speed');

        // Assert
        expect($.ajax).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({
            type: 'POST',
            url: '/ajax/tag',
            data: {context: 'team123', context_class: 'team', category: 'dungeon_route_team', model_id: 'abc123', name: 'Speed'},
        }));
    });

    it('_deleteTag_givenATag_deletesThatTag', () => {
        // Act
        handler._deleteTag(7);

        // Assert
        expect($.ajax).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({
            type: 'POST',
            url: '/ajax/tag/7',
            data: {_method: 'DELETE'},
        }));
    });
});
