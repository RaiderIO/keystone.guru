const {signalsOf} = require('../../test/signals');
// Coverage for EnemyVisualMainEnemyForces#_getDisplayText (#4406): a speedrun-required NPC's
// enemy forces value is meaningless for that enemy, so the icon shows `1` instead, regardless of
// the selected number style. isSpeedrunRequiredNpc() itself (the shared check with the
// `required_npc` border class) is covered in enemyvisualmain.test.js; here it is stubbed directly
// on the fake `this`.

global.EnemyVisual = class EnemyVisual {
    static SIGNALS = signalsOf('EnemyVisual');
};
global.EnemyVisualIcon = class EnemyVisualIcon extends Signalable {
};
global.EnemyVisualMain = class EnemyVisualMain extends EnemyVisualIcon {
    isSpeedrunRequiredNpc() {
        return false;
    }
};

const {EnemyVisualMainEnemyForces} = require('./enemyvisualmainenemyforces');

global.NUMBER_STYLE_ENEMY_FORCES = 'enemy_forces';
global.getFormattedPercentage = (value, required) => `${Math.round((value / required) * 100)}%`;

function makeFakeThis({isSpeedrunRequiredNpc, numberStyle, enemyForces, enemyForcesRequired}) {
    global.getState = () => ({
        getMapNumberStyle: () => numberStyle,
    });

    return {
        isSpeedrunRequiredNpc: () => isSpeedrunRequiredNpc,
        enemyvisual: {
            enemy: {
                getEnemyForces: () => enemyForces,
            },
            map: {
                enemyForcesManager: {
                    getEnemyForcesRequired: () => enemyForcesRequired,
                },
            },
        },
    };
}

test('_getDisplayText_givenSpeedrunRequiredNpcAndRawNumberStyle_returnsOne', () => {
    const fakeThis = makeFakeThis({
        isSpeedrunRequiredNpc: true,
        numberStyle: global.NUMBER_STYLE_ENEMY_FORCES,
        enemyForces: 42,
        enemyForcesRequired: 100,
    });

    expect(EnemyVisualMainEnemyForces.prototype._getDisplayText.call(fakeThis)).toBe('1');
});

test('_getDisplayText_givenSpeedrunRequiredNpcAndPercentageNumberStyle_returnsOne', () => {
    const fakeThis = makeFakeThis({
        isSpeedrunRequiredNpc: true,
        numberStyle: 'percentage',
        enemyForces: 42,
        enemyForcesRequired: 100,
    });

    expect(EnemyVisualMainEnemyForces.prototype._getDisplayText.call(fakeThis)).toBe('1');
});

test('_getDisplayText_givenNotSpeedrunRequiredAndRawNumberStyle_returnsEnemyForces', () => {
    const fakeThis = makeFakeThis({
        isSpeedrunRequiredNpc: false,
        numberStyle: global.NUMBER_STYLE_ENEMY_FORCES,
        enemyForces: 42,
        enemyForcesRequired: 100,
    });

    expect(EnemyVisualMainEnemyForces.prototype._getDisplayText.call(fakeThis)).toBe('42');
});

test('_getDisplayText_givenNotSpeedrunRequiredAndPercentageNumberStyle_returnsFormattedPercentage', () => {
    const fakeThis = makeFakeThis({
        isSpeedrunRequiredNpc: false,
        numberStyle: 'percentage',
        enemyForces: 42,
        enemyForcesRequired: 100,
    });

    expect(EnemyVisualMainEnemyForces.prototype._getDisplayText.call(fakeThis)).toBe('42%');
});

test('getCanvasContent_givenEnemyForcesNumberStyle_returnsDisplayTextAtRefreshedFontSize', () => {
    // Arrange
    const fakeThis = makeFakeThis({
        isSpeedrunRequiredNpc: false,
        numberStyle: 'enemy_forces',
        enemyForces: 12,
        enemyForcesRequired: 300,
    });
    fakeThis._getDisplayText = EnemyVisualMainEnemyForces.prototype._getDisplayText;
    fakeThis._getTextWidth = (textLength = 1) => 20 - textLength;

    // Act
    const content = EnemyVisualMainEnemyForces.prototype.getCanvasContent.call(fakeThis);

    // Assert: refreshSize() sizes the DOM text for one character, whatever the text's length
    expect(content).toEqual({
        classes: 'enemy_icon_npc_enemy_forces_inner',
        imageUrl: null,
        text: {value: '12', classes: 'my-auto w-100', fontSize: 19},
    });
});
