import {createMapTextContext, installMapTextEditorTemplate, ICON_URL} from '../../test/fixtures/mapTextContext.js';
import {MapTextIconPicker, getMapTextIconSections, searchMapTextIcons} from './maptexticonpicker.ts';
import {createMapTextContent} from './maptextmarkup.ts';

describe('map text icons', () => {
    const originalGetState = globalThis.getState;
    let mapContext;

    beforeEach(() => {
        mapContext = createMapTextContext();
        globalThis.getState = () => ({getMapContext: () => mapContext});
    });

    afterEach(() => {
        globalThis.getState = originalGetState;
        document.body.innerHTML = '';
    });

    const tagsOf = (sections) => sections.flatMap(({icons}) => icons.map(({tag}) => tag));

    it('getMapTextIconSections_givenTheMap_returnsTheSectionsInOrder', () => {
        // Act
        const sections = getMapTextIconSections();

        // Assert
        expect(sections.map(({title, icons}) => [title.replace('js.map_text_icons_', ''), icons.length, icons[0].tag])).toEqual([
            ['raid_markers', 8, '{star}'],
            ['roles', 3, '{tank}'],
            ['classes', 13, '{Death Knight}'],
            ['specializations', 1, '{spec:62}'],
            ['groupcd', 2, '{spell:2825}'],
            ['cc', 1, '{spell:118}'],
            ['dungeon', 1, '{spell:9001}'],
        ]);
    });

    it('getMapTextIconSections_givenTheMap_offersOnlyTagsThatShowAsAnIcon', () => {
        // Arrange: a spell the map has no icon for
        mapContext.findStaticMapTextSpellById = (spellId) => spellId === 80353 ? null : createMapTextContext().findStaticMapTextSpellById(spellId);

        // Act
        const tags = tagsOf(getMapTextIconSections());

        // Assert
        expect(tags).toContain('{spell:118}');
        expect(tags).not.toContain('{spell:80353}');
        expect(tags.filter((tag) => createMapTextContent(tag).querySelector('img') === null)).toEqual([]);
    });

    it.each([
        ['a part of a name', 'warp', ['{spell:80353}']],
        ['the English name', 'bloodl', ['{spell:2825}']],
        ['the name in the language of the user', 'kampf', ['{spell:2825}']],
        ['the name of a class', 'Mage', ['{Mage}', '{spec:62}', '{spell:80353}', '{spell:118}']],
        ['the title of a section', 'icons_cc', ['{spell:118}']],
        ['the id of a spell', '118', ['{spell:118}']],
        ['the id of an enemy\'s spell', ' 9001 ', ['{spell:9001}']],
        ['the id of a spell without an icon', '424242', []],
        ['nothing that exists', 'xyzzy', []],
    ])('searchMapTextIcons_given_%s_returnsWhatMatches', (name, query, expected) => {
        expect(tagsOf(searchMapTextIcons(getMapTextIconSections(), query))).toEqual(expected);
    });

    describe('MapTextIconPicker', () => {
        let onPick;
        let search;

        beforeEach(() => {
            installMapTextEditorTemplate();
            document.body.innerHTML = globalThis.Handlebars.templates.map_text_editor_template({id: 'text'});
            const panel = document.querySelector('.map_text_editor_icons');
            panel.hidden = false;
            onPick = vi.fn();
            search = panel.querySelector('input');
            new MapTextIconPicker(panel, onPick).open(true);
        });

        const button = (tag) => document.querySelector(`button[data-tag="${tag}"]`);
        const press = (element, key) => element.dispatchEvent(new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true}));

        it('open_givenAnIcon_namesItAndItsTag', () => {
            expect(button('{spell:2825}').title).toBe('Kampfrausch\n{spell:2825}');
            expect(button('{spell:2825}').getAttribute('aria-label')).toBe('Kampfrausch');
            expect(button('{spell:2825}').querySelector('img').src).toBe(`${ICON_URL}bloodlust.jpg`);
        });

        it('click_givenAnIconThatHasNotLoaded_picksItOnceItHas', () => {
            // Act
            button('{tank}').click();
            const callsBefore = onPick.mock.calls.length;
            button('{tank}').querySelector('img').dispatchEvent(new Event('load'));

            // Assert
            expect(callsBefore).toBe(0);
            expect(onPick.mock.calls).toEqual([['{tank}', false]]);
        });

        it('open_givenAnIconThatDoesNotLoad_takesItOut', () => {
            // Act
            button('{Monk}').querySelector('img').dispatchEvent(new Event('error'));

            // Assert
            expect(button('{Monk}')).toBeNull();
            expect(createMapTextContent('{Monk}').querySelector('img')).toBeNull();
        });

        it('search_givenAName_showsTheMatchesOrSaysThereAreNone', () => {
            // Act
            const results = ['warp', 'xyzzy'].map((query) => {
                search.value = query;
                search.dispatchEvent(new Event('input'));

                return [document.querySelectorAll('button[data-tag]').length, document.querySelector('.map_text_editor_icon_results').textContent];
            });

            // Assert
            expect(results).toEqual([[1, 'js.map_text_icons_groupcd'], [0, 'js.map_text_icons_no_results']]);
        });

        it('keyboard_givenTheSearchField_reachesTheIcons', () => {
            // Arrange
            search.focus();

            // Act
            press(search, 'ArrowDown');
            const first = document.activeElement.dataset.tag;
            press(document.activeElement, 'ArrowRight');
            const second = document.activeElement.dataset.tag;

            // Assert
            expect([first, second]).toEqual(['{star}', '{circle}']);
            expect([...document.querySelectorAll('button[tabindex="0"]')]).toEqual([button('{circle}')]);
        });

        it('enter_givenASearch_picksTheFirstMatch', () => {
            // Arrange
            search.value = 'warp';
            search.dispatchEvent(new Event('input'));
            button('{spell:80353}').querySelector('img').dispatchEvent(new Event('load'));

            // Act
            press(search, 'Enter');

            // Assert
            expect(onPick.mock.calls).toEqual([['{spell:80353}', false]]);
        });
    });
});
