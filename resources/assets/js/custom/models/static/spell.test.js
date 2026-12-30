import {Spell} from './spell.ts';

describe('Spell', () => {
    test.each([
        ['no mechanic', null, ''],
        ['a mechanic', 'spells.mechanic.stunned', 'translated spells.mechanic.stunned'],
    ])('getMechanic_given%s_returnsItsLabel', (description, mechanic, expectedLabel) => {
        // Arrange
        vi.stubGlobal('lang', {get: (key) => `translated ${key}`});
        const spell = new Spell({id: 1, mechanic});

        // Act
        const label = spell.getMechanic();

        // Assert
        expect(label).toBe(expectedLabel);
        vi.unstubAllGlobals();
    });
});
