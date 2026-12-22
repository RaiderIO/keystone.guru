import {EnemyVisualMainEnemyGroup} from './enemyvisualmainenemygroup.ts';

function makeFakeThis(packGroup) {
    return {
        enemyvisual: {
            enemy: {
                getPackGroup: () => packGroup,
            },
        },
    };
}

test('_getDisplayText_givenPackGroup_returnsPackGroupAsString', () => {
    // Arrange
    const fakeThis = makeFakeThis(12);

    // Act
    const result = EnemyVisualMainEnemyGroup.prototype._getDisplayText.call(fakeThis);

    // Assert
    expect(result).toBe('12');
});

test('_getDisplayText_givenNoPackGroup_returnsDash', () => {
    // Arrange
    const fakeThis = makeFakeThis(null);

    // Act
    const result = EnemyVisualMainEnemyGroup.prototype._getDisplayText.call(fakeThis);

    // Assert
    expect(result).toBe('-');
});
