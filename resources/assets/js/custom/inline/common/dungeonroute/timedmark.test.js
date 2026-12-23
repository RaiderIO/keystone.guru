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
                <span class="timed_mark" tabindex="0" title="The author has timed this"><i class="fas fa-check"></i> Timed</span>
            </label>`);
    });

    afterEach(() => {
        document.querySelector('#row').remove();
        document.querySelectorAll('.tooltip').forEach(tooltip => tooltip.remove());
    });

    it('focus_givenAMarkAddedLater_showsItsTooltip', async () => {
        // Act
        document.querySelector('.timed_mark').dispatchEvent(new FocusEvent('focusin', {bubbles: true}));

        // Assert
        await vi.waitFor(() => expect(document.querySelector('.tooltip')?.textContent).toBe('The author has timed this'));
    });

    it('click_givenAMarkInALabel_leavesTheCheckboxAlone', () => {
        // Act
        document.querySelector('.timed_mark i').click();

        // Assert
        expect(document.querySelector('input').checked).toBe(false);
        document.querySelector('.title').click();
        expect(document.querySelector('input').checked).toBe(true);
    });
});
