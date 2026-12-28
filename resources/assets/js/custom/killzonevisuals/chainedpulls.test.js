import {ChainedPulls} from './chainedpulls.ts';

/**
 * @param {Boolean[]} chained Per pull, in route order, whether it is chained.
 * @returns {Object[]}
 */
function makePulls(chained) {
    const pulls = [];
    chained.forEach((isChained, index) => pulls.push({
        isChained: isChained,
        getChainedPreviousKillZone() {
            return this.isChained ? (pulls[index - 1] ?? null) : null;
        },
    }));

    return pulls;
}

describe('ChainedPulls', () => {
    it('includes_givenAChainedPull_coversItAndThePullBeforeItOnly', () => {
        // Arrange
        const pulls = makePulls([false, false, true, false]);
        const chainedPulls = new ChainedPulls();

        // Act
        chainedPulls.refresh(pulls);

        // Assert
        expect(pulls.map(pull => chainedPulls.includes(pull))).toEqual([false, true, true, false]);
    });

    it('includes_givenThePullIsNoLongerChained_coversNone', () => {
        // Arrange
        const pulls = makePulls([false, true]);
        const chainedPulls = new ChainedPulls();
        chainedPulls.refresh(pulls);
        const before = pulls.map(pull => chainedPulls.includes(pull));

        // Act
        pulls[1].isChained = false;
        chainedPulls.refresh(pulls);

        // Assert
        expect(before).toEqual([true, true]);
        expect(pulls.map(pull => chainedPulls.includes(pull))).toEqual([false, false]);
    });

    it('refresh_givenNothingChanged_returnsFalse', () => {
        // Arrange
        const pulls = makePulls([false, true, false]);
        const chainedPulls = new ChainedPulls();

        // Act
        const first = chainedPulls.refresh(pulls);
        const second = chainedPulls.refresh(pulls);

        // Assert
        expect([first, second]).toEqual([true, false]);
    });

    it('refresh_givenTheSamePullsInOtherChains_returnsTrue', () => {
        // Arrange - one chain of four becomes two chains of two, so every pull keeps its marking
        const pulls = makePulls([false, true, true, true]);
        const chainedPulls = new ChainedPulls();
        chainedPulls.refresh(pulls);

        // Act
        pulls[2].isChained = false;
        const hasChanged = chainedPulls.refresh(pulls);

        // Assert
        expect(hasChanged).toBe(true);
        expect(pulls.map(pull => chainedPulls.includes(pull))).toEqual([true, true, true, true]);
        expect(chainedPulls.isConnected(pulls[1], pulls[2])).toBe(false);
        expect(chainedPulls.isConnected(pulls[2], pulls[3])).toBe(true);
    });

    it('refresh_givenAPullChainedIntoAnotherPull_returnsTrue', () => {
        // Arrange
        const [first, second] = makePulls([false, false]);
        let previous = first;
        const chained = {getChainedPreviousKillZone: () => previous};
        const chainedPulls = new ChainedPulls();
        chainedPulls.refresh([first, second, chained]);

        // Act
        previous = second;
        const hasChanged = chainedPulls.refresh([first, second, chained]);

        // Assert
        expect(hasChanged).toBe(true);
        expect([first, second].map(pull => chainedPulls.includes(pull))).toEqual([false, true]);
    });

    it('isConnected_givenAPullInBetween_needsEveryLinkOfTheChain', () => {
        // Arrange
        const unbroken = makePulls([false, true, true]);
        const broken = makePulls([false, false, true]);
        const chainedPulls = new ChainedPulls();

        // Act
        chainedPulls.refresh([...unbroken, ...broken]);

        // Assert
        expect(chainedPulls.isConnected(unbroken[0], unbroken[2])).toBe(true);
        expect(chainedPulls.isConnected(broken[0], broken[2])).toBe(false);
    });
});
