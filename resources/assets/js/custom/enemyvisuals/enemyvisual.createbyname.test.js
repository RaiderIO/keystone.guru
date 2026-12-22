import {EnemyVisual} from './enemyvisual.ts';
import {EnemyVisualMainEnemyClass} from './enemyvisualmainenemyclass.ts';
import {EnemyVisualMainEnemyForces} from './enemyvisualmainenemyforces.ts';
import {EnemyVisualMainEnemyGroup} from './enemyvisualmainenemygroup.ts';
import {EnemyVisualMainEnemyPortrait} from './enemyvisualmainenemyportrait.ts';
import {EnemyVisualMainEnemySkippable} from './enemyvisualmainenemyskippable.ts';
import {EnemyVisualMainEnemyWorth} from './enemyvisualmainenemyworth.ts';
import {EnemyVisualMainMDT} from './enemyvisualmainmdt.ts';
import {EnemyVisualMainNpcType} from './enemyvisualmainnpctype.ts';
import {EnemyVisualModifierRaidMarker} from './modifiers/modifierraidmarker.ts';
import {EnemyVisualModifierTeeming} from './modifiers/modifierteeming.ts';
import {EnemyVisualModifierTruesight} from './modifiers/modifiertruesight.ts';

// ---------------------------------------------------------------------------
// EnemyVisual constructs its main visual and its modifiers by their bare global name, which the browser resolves on
// window when the code runs. These tests run the real classes, so a name that does not reach the class its module
// exports, or a display type that builds the wrong visual, fails here.
// ---------------------------------------------------------------------------

/**
 * An EnemyVisual without its constructor's map and layer, on a hidden enemy so that setting a visual type does not
 * build the visual's DOM.
 *
 * @param {Object} enemyMembers
 * @returns {EnemyVisual}
 */
function makeEnemyVisual(enemyMembers = {}) {
    const enemyVisual = Object.create(EnemyVisual.prototype);
    enemyVisual.mainVisual = null;
    enemyVisual.visualType = null;
    enemyVisual.register = () => {
    };
    enemyVisual.enemy = {
        id:              1,
        is_mdt:          false,
        raid_marker_key: '',
        teeming:         null,
        skippable:       false,
        npc:             {id: 1, classification_id: 1, class: {key: 'melee'}, type: {type: 'Humanoid'}, truesight: false},
        register:        () => {
        },
        isVisible:       () => false,
        ...enemyMembers,
    };

    return enemyVisual;
}

describe('EnemyVisual#setVisualType', () => {
    test.each([
        ['npc_type', EnemyVisualMainNpcType],
        ['enemy_forces', EnemyVisualMainEnemyForces],
        ['enemy_group', EnemyVisualMainEnemyGroup],
        ['enemy_portrait', EnemyVisualMainEnemyPortrait],
        ['enemy_skippable', EnemyVisualMainEnemySkippable],
        ['npc_class', EnemyVisualMainEnemyClass],
    ])('setVisualType_given%s_buildsItsMainVisual', (name, expectedClass) => {
        // Arrange
        const enemyVisual = makeEnemyVisual();

        // Act
        enemyVisual.setVisualType(name);

        // Assert
        expect(globalThis[expectedClass.name]).toBe(expectedClass);
        expect(enemyVisual.mainVisual.constructor).toBe(expectedClass);
    });

    test('setVisualType_givenEnemyWorth_buildsItsMainVisual', () => {
        // Arrange
        const enemyVisual = makeEnemyVisual();
        globalThis.getState = () => ({getMapContext: () => ({getNpcWorthScore: () => null})});

        try {
            // Act
            enemyVisual.setVisualType('enemy_worth');
        } finally {
            globalThis.getState = () => false;
        }

        // Assert
        expect(globalThis.EnemyVisualMainEnemyWorth).toBe(EnemyVisualMainEnemyWorth);
        expect(enemyVisual.mainVisual.constructor).toBe(EnemyVisualMainEnemyWorth);
    });

    test('setVisualType_givenMdtEnemy_buildsTheMdtMainVisual', () => {
        // Arrange
        const enemyVisual = makeEnemyVisual({is_mdt: true});

        // Act
        enemyVisual.setVisualType('enemy_forces');

        // Assert
        expect(globalThis.EnemyVisualMainMDT).toBe(EnemyVisualMainMDT);
        expect(enemyVisual.mainVisual.constructor).toBe(EnemyVisualMainMDT);
    });
});

describe('EnemyVisual#_createModifiers', () => {
    test('_createModifiers_givenRaidMarkerTruesightAndTeeming_buildsEachModifier', () => {
        // Arrange
        const enemyVisual = makeEnemyVisual({
            raid_marker_key: 'skull',
            teeming:         'visible',
            npc:             {id: 1, classification_id: 1, truesight: true},
        });

        // Act
        const modifiers = enemyVisual._createModifiers();

        // Assert
        expect(modifiers.map((modifier) => modifier.constructor)).toEqual([
            EnemyVisualModifierRaidMarker,
            EnemyVisualModifierTruesight,
            EnemyVisualModifierTeeming,
        ]);
    });
});
