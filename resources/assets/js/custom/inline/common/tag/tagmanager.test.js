import {InlineManager} from '../../inlinemanager.ts';
import {CommonTagTagManager} from './tagmanager.js';

describe('CommonTagTagManager', () => {
    it('init_givenThePathAndOptionsOfTheBladeView_keepsBoth', () => {
        // Arrange
        const manager = new InlineManager();
        const options = {};

        // Act
        const tagManager = manager.init('id-tag', 'common/tag/tagmanager', options);

        // Assert
        expect(tagManager).toBeInstanceOf(CommonTagTagManager);
        expect(manager.getInlineCode('common/tag/tagmanager')).toBe(tagManager);
        expect(tagManager.options).toBe(options);
    });
});
