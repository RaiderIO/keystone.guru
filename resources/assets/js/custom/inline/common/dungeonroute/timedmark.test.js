import {initTimedMarks} from './timedmark.ts';
global.bootstrap = require('bootstrap');

describe('initTimedMarks', () => {
    beforeAll(() => {
        initTimedMarks();
    });

    beforeEach(() => {
        // Added after the init, like the rows of the route picker
        document.body.insertAdjacentHTML('beforeend', `
            <label id="row">
                <input type="checkbox">
                <span class="title">Route</span>
                <a class="timed_mark" href="#raiderio" title="The author has timed this"><i class="fas fa-check-circle"></i> +18</a>
                <a class="raiderio_score" href="#raiderio" title="Raider.IO score">3012</a>
            </label>`);
    });

    afterEach(() => {
        document.querySelector('#row').remove();
        document.querySelectorAll('.tooltip').forEach(tooltip => tooltip.remove());
    });

    it.each([
        ['.timed_mark', 'The author has timed this'],
        ['.raiderio_score', 'Raider.IO score'],
    ])('focus_given%sAddedLater_showsItsTooltip', async (selector, expectedText) => {
        // Act
        document.querySelector(selector).dispatchEvent(new FocusEvent('focusin', {bubbles: true}));

        // Assert
        await vi.waitFor(() => expect(document.querySelector('.tooltip')?.textContent).toBe(expectedText));
    });

    it('click_givenABadgeInALabel_followsTheLinkAndLeavesTheCheckboxAlone', () => {
        // Arrange
        let isLinkFollowed = null;
        window.addEventListener('click', event => isLinkFollowed = !event.defaultPrevented, {once: true});

        // Act
        document.querySelector('.timed_mark i').click();

        // Assert
        expect(isLinkFollowed).toBe(true);
        expect(document.querySelector('input').checked).toBe(false);
        document.querySelector('.title').click();
        expect(document.querySelector('input').checked).toBe(true);
    });
});
