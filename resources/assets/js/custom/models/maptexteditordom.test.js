import {createMapTextContext} from '../../test/fixtures/mapTextContext.js';
import {readMapTextRuns, readMapTextSelection, renderMapTextRuns, selectMapText} from './maptexteditordom.ts';
import {parseMapText, serializeMapText} from './maptextmarkup.ts';

describe('maptexteditordom', () => {
    const originalGetState = globalThis.getState;
    let field;

    beforeEach(() => {
        globalThis.getState = () => ({getMapContext: createMapTextContext});
        field = document.createElement('div');
        document.body.append(field);
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        field.remove();
    });

    it.each([
        '', 'Wait\nhere', 'Wait\n', '\n\n', 'a |cffff0000red|r b', '|cffff0000{tank}|r{Mage}', '{foo}', 'a || b',
    ])('readMapTextRuns_givenTheField_%j_returnsWhatWasRendered', (markup) => {
        // Arrange
        renderMapTextRuns(field, parseMapText(markup));

        // Act
        const runs = readMapTextRuns(field);

        // Assert
        expect(serializeMapText(runs)).toBe(markup);
    });

    it.each([
        ['a line in an element of its own', 'one<div>two</div><div><br></div><div>four</div>', 'one\ntwo\n\nfour'],
        ['a line break that is not the last', 'one<br>two<br>', 'one\ntwo'],
        ['the style of another page', '<b style="color: red">bold</b> <a href="https://example.com">link</a>', 'bold link'],
        ['an image of another page', 'a<img src="https://example.com/x.png">b', 'ab'],
        ['an element in a run', '<span data-color="#ff0000">a<i>b</i></span>c', '|cffff0000ab|rc'],
        ['a comment', 'a<!-- hidden -->b', 'ab'],
    ])('readMapTextRuns_given_%s_returnsOnlyItsText', (name, html, expected) => {
        // Arrange
        field.innerHTML = html;

        // Act
        const runs = readMapTextRuns(field);

        // Assert
        expect(serializeMapText(runs)).toBe(expected);
    });

    it('renderMapTextRuns_givenWhatTheFieldShows_leavesItsNodesAlone', () => {
        // Arrange
        renderMapTextRuns(field, parseMapText('go |cffff0000{tank}|r'));
        const icon = field.querySelector('img');

        // Act
        const isSameChanged = renderMapTextRuns(field, parseMapText('go |cffff0000{tank}|r'));
        const iconAfterSame = field.querySelector('img');
        const isOtherChanged = renderMapTextRuns(field, parseMapText('go |cff00ff00{tank}|r'));

        // Assert
        expect(isSameChanged).toBe(false);
        expect(iconAfterSame).toBe(icon);
        expect(isOtherChanged).toBe(true);
        expect(field.querySelector('span').dataset.color).toBe('#00ff00');
    });

    // go {tank}\nred
    it.each([[0, 0], [0, 3], [3, 9], [9, 9], [10, 13], [13, 13]])('selectMapText_givenFrom%iTo%i_isReadBackTheSame', (start, end) => {
        // Arrange
        renderMapTextRuns(field, parseMapText('go {tank}\n|cffff0000red|r'));

        // Act
        selectMapText(field, {start, end});

        // Assert
        expect(readMapTextSelection(field)).toEqual({start, end});
    });

    it('readMapTextSelection_givenASelectionElsewhere_returnsNull', () => {
        // Arrange
        const other = document.createElement('p');
        other.textContent = 'other';
        document.body.append(other);
        renderMapTextRuns(field, parseMapText('go'));

        // Act
        document.getSelection().setBaseAndExtent(other.firstChild, 0, other.firstChild, 2);

        // Assert
        expect(readMapTextSelection(field)).toBeNull();
        other.remove();
    });
});
