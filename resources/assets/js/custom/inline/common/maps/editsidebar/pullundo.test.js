import {KillZoneMapObjectGroup} from '../../../../mapobjectgroups/killzonemapobjectgroup.ts';
import {Signalable} from '../../../../signalable.ts';
import {PullUndo} from './pullundo.ts';

describe('PullUndo for enemies that moved to another pull', () => {
    let group;
    let pulls;
    let notifications;

    beforeEach(() => {
        notifications = [];
        vi.stubGlobal('Noty', class {
            static button = (text, classes, onClick) => ({text, onClick});

            constructor(options) {
                this.options = options;
                this.close = vi.fn();
            }

            show() {
                notifications.push(this);
            }
        });
        vi.stubGlobal('lang', {get: (key, replacements = {}) => `${key} ${JSON.stringify(replacements)}`});

        pulls = Object.fromEntries([1, 2, 3, 4].map((id) => [id, {
            id,
            getIndex: () => id * 10,
            save: vi.fn(),
            addEnemies(enemies) {
                enemies.forEach((enemy) => enemy.pull = this);
            },
        }]));

        group = Object.assign(new (class extends Signalable {
            static SIGNALS = KillZoneMapObjectGroup.SIGNALS;
        })(), {
            warnIfRouteReplaced: vi.fn(() => false),
            findMapObjectById: (id) => pulls[id] ?? null,
        });
        new PullUndo({mapObjectGroupManager: {getKillZoneMapObjectGroup: () => group}}).activate();
    });

    afterEach(() => {
        vi.unstubAllGlobals();
    });

    /** @param {Object|null} pull */
    function enemyIn(pull) {
        return {pull, getKillZone() {
            return this.pull;
        }};
    }

    /** Moves these enemies to pull 1, the way a click on the map announces it. */
    function takeEnemies(takenEnemies) {
        [...takenEnemies.values()].flat().forEach((enemy) => enemy.pull = pulls[1]);
        group.signal(KillZoneMapObjectGroup.SIGNALS.KILLZONE_ENEMIESTAKEN, {killZone: pulls[1], takenEnemies});
    }

    function clickUndo() {
        notifications[0].options.buttons[0].onClick(notifications[0]);
    }

    /** @returns {number[]} The pulls that were saved */
    function savedPulls(all = pulls) {
        return Object.values(all).filter((pull) => pull.save.mock.calls.length > 0).map((pull) => pull.id);
    }

    it.each([
        {name: 'one pull', from: [2], text: 'js.pull_enemies_moved {"from":"20","to":10}'},
        {name: 'more pulls', from: [3, 2], text: 'js.pull_enemies_moved_from_many {"from":"20, 30","to":10}'},
    ])('enemiesTaken_givenTheyWereInOtherPulls_saysWhichPullsLostThem ($name)', ({from, text}) => {
        // Act
        takeEnemies(new Map(from.map((id) => [pulls[id], [enemyIn(pulls[id])]])));

        // Assert
        expect(notifications).toHaveLength(1);
        expect(notifications[0].options.text).toContain(text);
    });

    it('undo_givenEnemiesOfTwoPulls_givesEachBackAndSavesAllThreePulls', () => {
        // Arrange
        const [first, second] = [enemyIn(pulls[2]), enemyIn(pulls[3])];
        takeEnemies(new Map([[pulls[2], [first]], [pulls[3], [second]]]));

        // Act
        clickUndo();

        // Assert
        expect(first.pull).toBe(pulls[2]);
        expect(second.pull).toBe(pulls[3]);
        expect(savedPulls()).toEqual([1, 2, 3]);
        expect(notifications[0].close).toHaveBeenCalledOnce();
    });

    it('undo_givenAnEnemyMovedOnToAThirdPull_leavesItThere', () => {
        // Arrange
        const [movedOn, free, moved] = [enemyIn(pulls[2]), enemyIn(pulls[2]), enemyIn(pulls[2])];
        takeEnemies(new Map([[pulls[2], [movedOn, free, moved]]]));
        movedOn.pull = pulls[4];
        free.pull = null;

        // Act
        clickUndo();

        // Assert
        expect(movedOn.pull).toBe(pulls[4]);
        expect(free.pull).toBe(pulls[2]);
        expect(moved.pull).toBe(pulls[2]);
        expect(savedPulls()).toEqual([1, 2]);
    });

    it('undo_givenThePullThatLostThemIsGone_changesNothingAndSaysSo', () => {
        // Arrange
        const enemy = enemyIn(pulls[2]);
        takeEnemies(new Map([[pulls[2], [enemy]]]));
        const allPulls = {...pulls};
        delete pulls[2];

        // Act
        clickUndo();

        // Assert
        expect(enemy.pull).toBe(pulls[1]);
        expect(savedPulls(allPulls)).toEqual([]);
        expect(notifications).toHaveLength(2);
        expect(notifications[1].options.type).toBe('error');
        expect(notifications[1].options.text).toContain('js.pull_undo_failed');
    });

    it('undo_givenTheRouteWasReplaced_changesNothing', () => {
        // Arrange
        const enemy = enemyIn(pulls[2]);
        takeEnemies(new Map([[pulls[2], [enemy]]]));
        group.warnIfRouteReplaced.mockReturnValue(true);

        // Act
        clickUndo();

        // Assert
        expect(enemy.pull).toBe(pulls[1]);
        expect(savedPulls()).toEqual([]);
        expect(notifications[0].close).not.toHaveBeenCalled();
    });
});
