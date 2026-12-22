import {AFFIX_SHROUDED, NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS, NPC_CLASSIFICATION_ID_NORMAL, NPC_CLASSIFICATION_ID_RARE, c} from '../constants.ts';
import {MapContextDungeonRoute} from '../mapcontext/mapcontextdungeonroute.js';
import {EnemyPatrol} from '../models/enemypatrol.ts';
import {EnemyVisualMain} from './enemyvisualmain.ts';

// Coverage for EnemyVisualMain#isSpeedrunRequiredNpc (#4406) - shared by the `required_npc`
// border class in _getTemplateData() and by EnemyVisualMainEnemyForces, which needs the same
// check to know when to show `1` instead of the enemy forces value.
//
// The method under test is called off the prototype with a fake `this` rather than going through
// the full constructor chain.

const originalEnemySettings = {...c.map.enemy};
const originalMaxZoom = c.map.leafletSettings.maxZoom;

beforeEach(() => {
    Object.assign(c.map.enemy, {
        calculateMargin:  () => 4,
        calculateSize:    () => 20,
        mdt_size_factor:  0.5,
        boss_size_factor: 2,
    });
});

afterEach(() => {
    Object.assign(c.map.enemy, originalEnemySettings);
    c.map.leafletSettings.maxZoom = originalMaxZoom;
});

/**
 * A MapContextDungeonRoute without its constructor's map context data.
 */
function makeMapContextDungeonRoute({difficulty = 'mythic_plus', requiredNpcs = []} = {}) {
    return Object.assign(Object.create(MapContextDungeonRoute.prototype), {
        getDungeonDifficulty:           () => difficulty,
        getDungeonSpeedrunRequiredNpcs: () => requiredNpcs,
    });
}

function makeFakeThis({npc = {}, npcId = 123, mapContext} = {}) {
    global.getState = () => ({
        getMapContext: () => mapContext,
    });

    return {
        enemyvisual: {
            enemy: {
                npc,
                npc_id: npcId,
            },
        },
    };
}

test('isSpeedrunRequiredNpc_givenNpcInRequiredList_returnsTrue', () => {
    const mapContext = makeMapContextDungeonRoute({
        requiredNpcs: [
            {dungeon_speedrun_required_npc_npcs: [{npc_id: 999}]},
            {dungeon_speedrun_required_npc_npcs: [{npc_id: 123}]},
        ],
    });
    const fakeThis = makeFakeThis({npcId: 123, mapContext});

    expect(EnemyVisualMain.prototype.isSpeedrunRequiredNpc.call(fakeThis)).toBe(true);
});

test('isSpeedrunRequiredNpc_givenNpcNotInRequiredList_returnsFalse', () => {
    const mapContext = makeMapContextDungeonRoute({
        requiredNpcs: [
            {dungeon_speedrun_required_npc_npcs: [{npc_id: 999}]},
        ],
    });
    const fakeThis = makeFakeThis({npcId: 123, mapContext});

    expect(EnemyVisualMain.prototype.isSpeedrunRequiredNpc.call(fakeThis)).toBe(false);
});

test('isSpeedrunRequiredNpc_givenNoNpc_returnsFalse', () => {
    const mapContext = makeMapContextDungeonRoute({
        requiredNpcs: [{dungeon_speedrun_required_npc_npcs: [{npc_id: 123}]}],
    });
    const fakeThis = makeFakeThis({npc: null, npcId: 123, mapContext});

    expect(EnemyVisualMain.prototype.isSpeedrunRequiredNpc.call(fakeThis)).toBe(false);
});

test('isSpeedrunRequiredNpc_givenMapContextIsNotDungeonRoute_returnsFalse', () => {
    // Answers like a dungeon route that requires the npc, without being a MapContextDungeonRoute
    const mapContext = {
        getDungeonDifficulty:           () => 'mythic_plus',
        getDungeonSpeedrunRequiredNpcs: () => [{dungeon_speedrun_required_npc_npcs: [{npc_id: 123}]}],
    };
    const fakeThis = makeFakeThis({npcId: 123, mapContext});

    expect(EnemyVisualMain.prototype.isSpeedrunRequiredNpc.call(fakeThis)).toBe(false);
});

test('isSpeedrunRequiredNpc_givenNoDungeonDifficulty_returnsFalse', () => {
    const mapContext = makeMapContextDungeonRoute({
        difficulty: null,
        requiredNpcs: [{dungeon_speedrun_required_npc_npcs: [{npc_id: 123}]}],
    });
    const fakeThis = makeFakeThis({npcId: 123, mapContext});

    expect(EnemyVisualMain.prototype.isSpeedrunRequiredNpc.call(fakeThis)).toBe(false);
});

// ---------------------------------------------------------------------------
// getSize()'s cache is keyed on the zoom level. With zoomSnap: 0 (constants.ts), the map lands on
// fractional zoom levels under real mouse-wheel zooming, so the key must be quantized to the
// nearest half-zoom-level step (the offset's existing 1px granularity) - otherwise the cache
// never hits during ordinary zooming and grows unbounded, one entry per distinct zoom level ever
// visited (#4413).
// ---------------------------------------------------------------------------

function makeFakeSizeThis(zoomLevel) {
    global.getState = () => ({
        getMapZoomLevel: () => zoomLevel,
        getMapContext: () => ({
            getNpcHealth: () => 100,
            getNpcsMinHealth: () => 0,
            getNpcsMaxHealth: () => 1000,
        }),
        isMapAdmin: () => true,
    });

    const fakeThis = Object.create(EnemyVisualMain.prototype);
    fakeThis._sizeCache = [];
    fakeThis.enemyvisual = {
        enemy: {
            npc: {dungeon_id: 1, classification_id: null},
            is_mdt: false,
        },
    };

    return fakeThis;
}

test('getSize_givenFractionalZoomLevelsRoundingToSameStep_hitsCache', () => {
    const fakeThis = makeFakeSizeThis(4);
    const first = EnemyVisualMain.prototype.getSize.call(fakeThis);

    global.getState = () => ({
        getMapZoomLevel: () => 4.1,
        // Deliberately broken - if this were reached (cache miss) the call would throw.
        getMapContext: () => {
            throw new Error('getSize() should not recalculate on a cache hit');
        },
        isMapAdmin: () => true,
    });
    const second = EnemyVisualMain.prototype.getSize.call(fakeThis);

    expect(second).toBe(first);
    expect(Object.keys(fakeThis._sizeCache)).toHaveLength(1);
});

test('getSize_givenFractionalZoomLevelsRoundingToDifferentSteps_missesCache', () => {
    const fakeThis = makeFakeSizeThis(4.1);
    EnemyVisualMain.prototype.getSize.call(fakeThis);

    global.getState = () => ({
        getMapZoomLevel: () => 4.9,
        getMapContext: () => ({
            getNpcHealth: () => 100,
            getNpcsMinHealth: () => 0,
            getNpcsMaxHealth: () => 1000,
        }),
        isMapAdmin: () => true,
    });
    EnemyVisualMain.prototype.getSize.call(fakeThis);

    expect(Object.keys(fakeThis._sizeCache)).toHaveLength(2);
});

test('getSize_givenFractionalCalculatedSize_returnsWholePixels', () => {
    const fakeThis = makeFakeSizeThis(4.3);
    const originalCalculateSize = c.map.enemy.calculateSize;
    c.map.enemy.calculateSize = () => 20.6;

    try {
        const size = EnemyVisualMain.prototype.getSize.call(fakeThis);

        // 20.6 + the zoom offset of round(4.3 * 2) = 9 -> 29.6, rounded to 30
        expect(size.iconSize).toEqual([30, 30]);
    } finally {
        c.map.enemy.calculateSize = originalCalculateSize;
    }
});

test('getSize_givenBossSizeFactorProducingFraction_returnsWholePixels', () => {
    const fakeThis = makeFakeSizeThis(2);
    fakeThis.enemyvisual.enemy.npc.classification_id = NPC_CLASSIFICATION_ID_BOSS;
    const originalCalculateSize = c.map.enemy.calculateSize;
    c.map.enemy.calculateSize = () => 10.3;

    try {
        const size = EnemyVisualMain.prototype.getSize.call(fakeThis);

        // 10.3 * boss factor 2 = 20.6, + zoom offset 4 = 24.6 -> 25
        expect(Number.isInteger(size.iconSize[0])).toBe(true);
        expect(size.iconSize).toEqual([25, 25]);
    } finally {
        c.map.enemy.calculateSize = originalCalculateSize;
    }
});

test('constructor_givenEnemySetNpcSignal_clearsSizeCache', () => {
    let registeredCallback = null;
    const enemyvisual = {
        enemy: {
            register: (signal, context, callback) => {
                if (signal === 'enemy:set_npc') {
                    registeredCallback = callback;
                }
            },
        },
    };

    const visual = new EnemyVisualMain(enemyvisual);
    visual._sizeCache[8] = {iconSize: [20, 20]};
    const refreshNpc = vi.spyOn(visual, '_refreshNpc');

    registeredCallback();

    expect(visual._sizeCache).toEqual([]);
    expect(refreshNpc).toHaveBeenCalledTimes(1);
});

function makeTemplateDataFakeThis({
    classificationId,
    dangerousBorder = true,
    npcDangerous = false,
    aggressivenessBorder = false,
    hasShroudedAffix = false,
    isMapAdmin = false,
    enemyOverrides = {},
    isSpeedrunRequiredNpc = false,
}) {
    global.getState = () => ({
        hasEnemyAggressivenessBorder: () => aggressivenessBorder,
        hasEnemyDangerousBorder: () => dangerousBorder,
        getMapContext: () => ({hasAffix: (affix) => hasShroudedAffix && affix === AFFIX_SHROUDED}),
        isMapAdmin: () => isMapAdmin,
    });

    const isBossNpc = [NPC_CLASSIFICATION_ID_BOSS, NPC_CLASSIFICATION_ID_FINAL_BOSS].includes(classificationId);
    const enemy = {
        npc: {dangerous: npcDangerous, classification_id: classificationId},
        enemy_patrol_id: null,
        isBossNpc: () => isBossNpc,
        isImportant: () => isBossNpc,
        isRareNpc: () => classificationId === NPC_CLASSIFICATION_ID_RARE,
        isAwakenedNpc: () => false,
        isShrouded: () => false,
        isShroudedZulGamux: () => false,
        isNotShrouded: () => false,
        isInspiring: () => false,
        isEncrypted: () => false,
        isTormented: () => false,
        isRequiresActivation: () => false,
        ...enemyOverrides,
    };

    return {
        enemyvisual: {enemy},
        iconName: '',
        isSpeedrunRequiredNpc: () => isSpeedrunRequiredNpc,
    };
}

function innerClasses(fakeThis) {
    return EnemyVisualMain.prototype._getTemplateData.call(fakeThis).main_visual_inner_classes.split(' ');
}

test('_getTemplateData_givenDangerousRareNpcWithDangerousBorder_addsDangerousAndRareClasses', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_RARE, npcDangerous: true});

    const classes = innerClasses(fakeThis);

    expect(classes).toEqual(expect.arrayContaining(['dangerous', 'rare']));
});

test('_getTemplateData_givenDangerousRareNpcWithoutDangerousBorder_stillAddsDangerousAndRareClasses', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_RARE, npcDangerous: true, dangerousBorder: false});

    const classes = innerClasses(fakeThis);

    expect(classes).toEqual(expect.arrayContaining(['dangerous', 'rare']));
});

test('_getTemplateData_givenBossNpcWithoutDangerousBorder_stillAddsDangerousButNotRareClass', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_BOSS, dangerousBorder: false});

    const classes = innerClasses(fakeThis);

    expect(classes).toContain('dangerous');
    expect(classes).not.toContain('rare');
});

test('_getTemplateData_givenDangerousNormalNpcWithDangerousBorder_addsDangerousClass', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, npcDangerous: true});

    const classes = innerClasses(fakeThis);

    expect(classes).toContain('dangerous');
});

test('_getTemplateData_givenDangerousNormalNpcWithoutDangerousBorder_addsNoBorderClasses', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, npcDangerous: true, dangerousBorder: false});

    const classes = innerClasses(fakeThis);

    expect(classes).not.toContain('dangerous');
    expect(classes).not.toContain('rare');
});

test('_getTemplateData_givenPlainNpc_addsNoBorderClasses', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL});

    const classes = innerClasses(fakeThis);

    expect(classes).not.toContain('dangerous');
    expect(classes).not.toContain('rare');
});

test.each([
    ['AwakenedNpc', {enemyOverrides: {isAwakenedNpc: () => true}}, 'awakened'],
    ['PatrollingEnemy', {enemyOverrides: {enemy_patrol_id: 7}}, 'patrol'],
    ['SpeedrunRequiredNpc', {isSpeedrunRequiredNpc: true}, 'required_npc'],
    ['ShroudedEnemyWithShroudedAffix', {hasShroudedAffix: true, enemyOverrides: {isShrouded: () => true}}, 'shrouded'],
    ['ZulGamuxWithShroudedAffix', {hasShroudedAffix: true, enemyOverrides: {isShroudedZulGamux: () => true}}, 'shrouded_zul_gamux'],
    ['NotShroudedEnemyForMapAdmin', {isMapAdmin: true, enemyOverrides: {isNotShrouded: () => true}}, 'no_shrouded'],
    ['InspiringEnemy', {enemyOverrides: {isInspiring: () => true}}, 'inspiring'],
    ['EncryptedEnemy', {enemyOverrides: {isEncrypted: () => true}}, 'encrypted'],
    ['TormentedEnemy', {enemyOverrides: {isTormented: () => true}}, 'tormented'],
    ['EnemyRequiringActivation', {enemyOverrides: {isRequiresActivation: () => true}}, 'requires_activation'],
])('_getTemplateData_given%s_addsItsInnerClass', (label, options, expectedClass) => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, ...options});

    const classes = innerClasses(fakeThis);

    expect(classes).toContain(expectedClass);
});

test.each([
    ['ShroudedEnemyWithoutShroudedAffix', {enemyOverrides: {isShrouded: () => true}}, 'shrouded'],
    ['ZulGamuxWithoutShroudedAffix', {enemyOverrides: {isShroudedZulGamux: () => true}}, 'shrouded_zul_gamux'],
    ['NotShroudedEnemyForRegularUser', {enemyOverrides: {isNotShrouded: () => true}}, 'no_shrouded'],
])('_getTemplateData_given%s_leavesItsInnerClassOut', (label, options, absentClass) => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, ...options});

    const classes = innerClasses(fakeThis);

    expect(classes).not.toContain(absentClass);
});

test('_getTemplateData_givenAggressivenessBorder_addsTheNpcAggressivenessAsOuterClass', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, aggressivenessBorder: true});
    fakeThis.enemyvisual.enemy.npc.aggressiveness = 'aggressive';

    const data = EnemyVisualMain.prototype._getTemplateData.call(fakeThis);

    expect(data.main_visual_outer_classes).toBe('aggressive');
});

test('_getTemplateData_givenNoAggressivenessBorder_addsNoOuterClass', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL});
    fakeThis.enemyvisual.enemy.npc.aggressiveness = 'aggressive';

    const data = EnemyVisualMain.prototype._getTemplateData.call(fakeThis);

    expect(data.main_visual_outer_classes).toBe('');
});

test('_getTemplateData_givenNoNpc_returnsOnlyTheIconClasses', () => {
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, dangerousBorder: false, isSpeedrunRequiredNpc: true});
    fakeThis.enemyvisual.enemy.npc = null;
    fakeThis.iconName = 'melee';

    const data = EnemyVisualMain.prototype._getTemplateData.call(fakeThis);

    expect(data.main_visual_inner_classes).toBe('enemy_icon melee');
});

test('_getTemplateData_givenEnemyOnADrawnPatrol_coloursTheBorderLikeThePatrol', () => {
    const enemyPatrol = Object.assign(Object.create(EnemyPatrol.prototype), {polyline: {color: '#00ff00'}});
    const fakeThis = makeTemplateDataFakeThis({classificationId: NPC_CLASSIFICATION_ID_NORMAL, enemyOverrides: {enemy_patrol_id: 7, enemyPatrol}});

    const data = EnemyVisualMain.prototype._getTemplateData.call(fakeThis);

    expect(data.main_visual_inner_style).toBe('border-color: #00ff00;');
});

describe('_getTextWidth', () => {
    function makeTextWidthThis(stateOverlay) {
        c.map.leafletSettings.maxZoom = 5;
        global.getState = () => ({getMapZoomLevel: () => 5});

        return {
            enemyvisual: {
                mainVisual: {getSize: () => ({iconSize: [50, 50]})},
                enemy:      {
                    npc:             null,
                    enemy_patrol_id: null,
                    isImportant:     () => false,
                    getStateOverlay: () => stateOverlay,
                },
            },
        };
    }

    test('_getTextWidth_givenStateOverlay_returnsFourPixelsWiderThanWithout', () => {
        // Arrange
        const withoutOverlay = makeTextWidthThis(null);
        const withOverlay = makeTextWidthThis({iconClass: 'fa-plus-circle', colorClass: 'text-success'});

        // Act
        const widthWithoutOverlay = EnemyVisualMain.prototype._getTextWidth.call(withoutOverlay, 3);
        const widthWithOverlay = EnemyVisualMain.prototype._getTextWidth.call(withOverlay, 3);

        // Assert
        expect(widthWithoutOverlay).toBe(29);
        expect(widthWithOverlay).toBe(33);
    });
});
