import {createMapTextContext, installMapTextEditorTemplate} from '../../test/fixtures/mapTextContext.js';
import {MapTextEditor} from './maptexteditor.ts';
import {readMapTextSelection, selectMapText} from './maptexteditordom.ts';

describe('MapTextEditor', () => {
    const originalGetState = globalThis.getState;
    let editor;
    let field;
    let textarea;
    let announced;
    let savedMarkup;

    beforeEach(() => {
        const mapContext = createMapTextContext();
        globalThis.getState = () => ({getMapContext: () => mapContext});
        installMapTextEditorTemplate();
        announced = [];
        document.body.innerHTML = '<div id="popup"><label for="text">Text</label><textarea id="text"></textarea></div>';
        textarea = document.querySelector('textarea');
        document.querySelector('#popup').addEventListener('input', () => announced.push(editor.getMarkup()));
    });

    afterEach(() => {
        editor?.destroy();
        globalThis.getState = originalGetState;
        document.body.innerHTML = '';
        vi.restoreAllMocks();
    });

    const open = (markup) => {
        savedMarkup = markup;
        textarea.value = markup;
        editor = new MapTextEditor(textarea, () => savedMarkup);
        field = document.querySelector('.map_text_editor_field');
        editor.focus();
    };
    const select = (start, end = start) => {
        selectMapText(field, {start, end});
        document.dispatchEvent(new Event('selectionchange'));
    };
    const beforeInput = (inputType) => {
        const event = Object.assign(new Event('beforeinput', {bubbles: true, cancelable: true}), {inputType});
        field.dispatchEvent(event);

        return event;
    };
    /** Types the way a browser does: in the node the caret is in, announced by its events */
    const type = (text) => {
        beforeInput('insertText');
        const range = document.getSelection().getRangeAt(0);
        range.deleteContents();
        if (range.startContainer instanceof Text) {
            const {startContainer, startOffset} = range;
            startContainer.insertData(startOffset, text);
            document.getSelection().collapse(startContainer, startOffset + text.length);
        } else {
            const node = document.createTextNode(text);
            range.insertNode(node);
            document.getSelection().collapse(node, text.length);
        }
        field.dispatchEvent(new Event('input', {bubbles: true}));
    };
    const useClipboard = (name, data = {}) => {
        const clipboardData = {data, getData: (format) => data[format] ?? '', setData: (format, value) => {
            data[format] = value;
        }};
        field.dispatchEvent(Object.assign(new Event(name, {bubbles: true, cancelable: true}), {clipboardData}));

        return data['text/plain'];
    };
    const press = (key, options = {}) => {
        const event = new KeyboardEvent('keydown', {key, bubbles: true, cancelable: true, ...options});
        document.activeElement.dispatchEvent(event);

        return event;
    };
    const pickColor = (color) => document.querySelector(`.map_text_editor_swatch[data-color="${color}"]`).click();
    const message = () => document.querySelector('.map_text_editor_message').textContent;

    it('constructor_givenMarkup_showsItWithoutItsCodes', () => {
        // Act
        open('go |cffff0000left|r {tank}');

        // Assert
        expect(field.textContent).toBe('go left ');
        expect(field.querySelector('span').style.color).toBe('rgb(255, 0, 0)');
        expect(field.querySelector('img').alt).toBe('{tank}');
        expect(textarea.hidden).toBe(true);
    });

    it.each([
        '|cFFFF3030red', 'a|r b', '|cffff0000a|r|cffff0000b|r', 'a | b', '{foo} {icon:1}', ' \n spaced ', '|c12345678x|cff00ff00|r', 'x\r\ny',
    ])('getMarkup_given_%j_andNoChange_returnsItToTheLetter', (markup) => {
        // Arrange
        open(markup);

        // Act: typed, and removed again
        field.dispatchEvent(new Event('input', {bubbles: true}));

        // Assert
        expect(editor.getMarkup()).toBe(markup);
        expect(announced).toEqual([]);
    });

    it('type_givenText_announcesTheMarkup', () => {
        // Arrange
        open('go |cffff0000left|r');
        select(7);

        // Act
        type('!');
        select(0);
        type('|');

        // Assert
        expect(announced).toEqual(['go |cffff0000left!|r', '||go |cffff0000left!|r']);
        expect(textarea.value).toBe('||go |cffff0000left!|r');
    });

    it('type_givenATypedTag_becomesItsIconAndKeepsTheCaretAfterIt', () => {
        // Arrange
        open('go {tank');
        select(8);

        // Act
        type('}');

        // Assert
        expect(field.querySelector('img').alt).toBe('{tank}');
        expect(readMapTextSelection(field)).toEqual({start: 9, end: 9});
        expect(editor.getMarkup()).toBe('go {tank}');
    });

    it('type_givenAComposition_waitsUntilItIsOver', () => {
        // Arrange
        open('go');
        select(2);

        // Act
        field.dispatchEvent(new Event('compositionstart'));
        type('n');
        const announcedDuring = [...announced];
        type('i');
        field.dispatchEvent(new Event('compositionend'));

        // Assert
        expect(announcedDuring).toEqual([]);
        expect(announced).toEqual(['goni']);
    });

    it('enter_givenACaret_startsALine', () => {
        // Arrange
        open('gonow');
        select(2);

        // Act
        const event = beforeInput('insertParagraph');

        // Assert
        expect(event.defaultPrevented).toBe(true);
        expect(editor.getMarkup()).toBe('go\nnow');
        expect(readMapTextSelection(field)).toEqual({start: 3, end: 3});
    });

    it('format_givenAShortcutOfTheBrowser_doesNothing', () => {
        // Arrange
        open('go');

        // Act
        const event = beforeInput('formatBold');

        // Assert
        expect(event.defaultPrevented).toBe(true);
    });

    describe('color', () => {
        it.each([
            ['a part of the text', 'abcd', 1, 3, '#ff3030', 'a|cffff3030bc|rd'],
            ['a part of a run', 'a|cff00ff00bcd|re', 2, 3, '#ff3030', 'a|cff00ff00b|r|cffff3030c|r|cff00ff00d|re'],
            ['a run and more', 'a|cff00ff00bc|rd', 0, 4, '#ff3030', '|cffff3030abcd|r'],
            ['an icon', 'a{tank}b', 1, 7, '#ff3030', 'a|cffff3030{tank}|rb'],
            ['no colour for a part of a run', '|cff00ff00abc|r', 1, 2, '', '|cff00ff00a|rb|cff00ff00c|r'],
        ])('pickColor_given_%s_colorsWhatIsSelected', (name, markup, start, end, color, expected) => {
            // Arrange
            open(markup);
            select(start, end);

            // Act
            pickColor(color);

            // Assert
            expect(editor.getMarkup()).toBe(expected);
            expect(readMapTextSelection(field)).toEqual({start, end});
        });

        it('pickColor_givenNoSelection_colorsWhatIsTypedNext', () => {
            // Arrange
            open('ab');
            select(1);

            // Act
            pickColor('#ff3030');
            const markupBefore = editor.getMarkup();
            type('x');
            type('y');

            // Assert
            expect(markupBefore).toBe('ab');
            expect(editor.getMarkup()).toBe('a|cffff3030xy|rb');
        });

        it('pickColor_givenTheCaretMovesAway_forgetsTheColor', () => {
            // Arrange
            open('ab');
            select(1);

            // Act
            pickColor('#ff3030');
            select(2);
            type('x');

            // Assert
            expect(editor.getMarkup()).toBe('abx');
        });

        it('palette_givenACaretInARun_marksItsColor', () => {
            // Arrange
            open('a|cffff3030b|r');

            // Act
            select(2);

            // Assert
            expect([...document.querySelectorAll('.map_text_editor_swatch[aria-pressed="true"]')].map(({dataset}) => dataset.color)).toEqual(['#ff3030']);
        });

        it('palette_givenTheClasses_offersTheirColors', () => {
            // Act
            open('a');

            // Assert
            expect(document.querySelectorAll('.map_text_editor_basic_colors button')).toHaveLength(8);
            expect(document.querySelectorAll('.map_text_editor_class_colors button')).toHaveLength(13);
            expect(document.querySelector('.map_text_editor_class_colors button').dataset.color).toBe('#3fc7eb');
        });
    });

    describe('clipboard', () => {
        it('paste_givenHtml_insertsItsPlainText', () => {
            // Arrange
            open('ab');
            select(1);

            // Act
            useClipboard('paste', {'text/html': '<b onclick="alert(1)">bold</b>', 'text/plain': '<b>bold</b>\r\nline'});

            // Assert
            expect(editor.getMarkup()).toBe('a<b>bold</b>\nlineb');
            expect(field.querySelector('b')).toBeNull();
        });

        it('paste_givenMarkup_insertsItsRunsAndIcons', () => {
            // Arrange
            open('ab');
            select(1);

            // Act
            useClipboard('paste', {'text/plain': '|cffff0000red|r{tank}'});

            // Assert
            expect(editor.getMarkup()).toBe('a|cffff0000red|r{tank}b');
            expect(field.querySelector('img').alt).toBe('{tank}');
        });

        it('copy_givenPartOfARun_copiesItsMarkup', () => {
            // Arrange
            open('a|cffff0000red|r{tank}b');
            select(2, 10);

            // Act
            const copied = useClipboard('copy');

            // Assert
            expect(copied).toBe('|cffff0000ed|r{tank}');
            expect(announced).toEqual([]);
        });

        it('copy_givenNoSelection_leavesTheClipboardAlone', () => {
            // Arrange
            open('ab');
            select(1);

            // Act
            const copied = useClipboard('copy', {'text/plain': 'earlier'});

            // Assert
            expect(copied).toBe('earlier');
        });

        it('cut_givenASelection_copiesAndRemovesIt', () => {
            // Arrange
            open('abc');
            select(1, 2);

            // Act
            const copied = useClipboard('cut');

            // Assert
            expect(copied).toBe('b');
            expect(editor.getMarkup()).toBe('ac');
        });
    });

    describe('undo', () => {
        it('undo_givenSeveralChanges_goesBackToTheLetterAndForthAgain', () => {
            // Arrange
            open('a|r|cFFFF0000b');
            select(3);
            type('x');
            select(0, 1);
            pickColor('#ff3030');

            // Act
            const states = [
                () => press('z', {ctrlKey: true}), () => press('z', {ctrlKey: true}), () => press('z', {ctrlKey: true}),
                () => press('y', {ctrlKey: true}), () => press('Z', {ctrlKey: true, shiftKey: true}),
            ].map((step) => {
                step();

                return editor.getMarkup();
            });

            // Assert
            const original = 'a|r|cFFFF0000b';
            const typed = 'a||rx|cffff0000b|r';
            expect(states).toEqual([typed, original, original, typed, '|cffff3030a|r||rx|cffff0000b|r']);
        });

        it('undo_givenTypingWithoutAPause_takesItBackAtOnce', () => {
            // Arrange
            const now = vi.spyOn(performance, 'now').mockReturnValue(10000);
            open('');
            type('a');
            type('b');
            now.mockReturnValue(20000);
            type('c');

            // Act
            const states = [0, 1].map(() => {
                press('z', {ctrlKey: true});

                return editor.getMarkup();
            });

            // Assert
            expect(states).toEqual(['ab', '']);
        });

        it('undo_givenTheMenuOfTheBrowser_undoesOurChange', () => {
            // Arrange
            open('a');
            type('b');

            // Act
            const event = beforeInput('historyUndo');

            // Assert
            expect(event.defaultPrevented).toBe(true);
            expect(editor.getMarkup()).toBe('a');
        });
    });

    describe('limits', () => {
        it('type_givenATextOfTheMaximumLength_isRefused', () => {
            // Arrange
            open(`${'é'.repeat(1998)}||`);
            select(5);

            // Act
            type('x');

            // Assert
            expect(editor.getMarkup()).toBe(`${'é'.repeat(1998)}||`);
            expect(field.textContent).toHaveLength(1999);
            expect(readMapTextSelection(field)).toEqual({start: 5, end: 5});
            expect(message()).toBe('js.map_text_editor_too_long');
            expect(announced).toEqual([]);
        });

        it('type_givenEmojiUpToTheMaximumLength_isAccepted', () => {
            // Arrange
            open('😀'.repeat(1999));

            // Act
            type('😀');

            // Assert
            expect([...editor.getMarkup()]).toHaveLength(2000);
            expect(document.querySelector('.map_text_editor_count').textContent).toBe('2000 / 2000');
        });

        it('pickColor_givenItsCodesDoNotFit_isRefused', () => {
            // Arrange
            open('a'.repeat(1995));
            select(0, 1);

            // Act
            pickColor('#ff3030');

            // Assert
            expect(editor.getMarkup()).toBe('a'.repeat(1995));
            expect(message()).toBe('js.map_text_editor_too_long');
        });

        it('type_givenATextPastTheMaximum_canBeMadeShorter', () => {
            // Arrange
            open('a'.repeat(2005));
            select(0, 2);

            // Act
            type('b');

            // Assert
            expect(editor.getMarkup()).toHaveLength(2004);
        });

        it('paste_givenMoreIconsThanTheMaximum_isRefused', () => {
            // Arrange
            open('{tank}'.repeat(99));

            // Act
            useClipboard('paste', {'text/plain': '{foo}{tank}'});
            const messageAt100 = message();
            useClipboard('paste', {'text/plain': '{tank}'});

            // Assert
            expect(messageAt100).toBe('');
            expect(message()).toBe('js.map_text_editor_too_many_icons');
            expect(field.querySelectorAll('img')).toHaveLength(100);
        });
    });

    describe('icons', () => {
        const openIcons = () => document.querySelector('.map_text_editor_icon_toggle').click();
        const pickIcon = (tag, options = {}) => {
            const button = document.querySelector(`button[data-tag="${tag}"]`);
            button.querySelector('img').dispatchEvent(new Event('load'));
            button.dispatchEvent(Object.assign(new MouseEvent('click', {bubbles: true}), options));
        };

        it('pickIcon_givenTheSearchFieldHasTheFocus_replacesWhatWasSelectedAndGivesTheFocusBack', () => {
            // Arrange
            open('go left now');
            select(3, 7);
            openIcons();
            const focusedBefore = document.activeElement;

            // Act
            pickIcon('{spell:118}');
            pickIcon('{Death Knight}');

            // Assert
            expect(focusedBefore.type).toBe('search');
            expect(editor.getMarkup()).toBe('go {spell:118}{Death Knight} now');
            expect(document.activeElement).toBe(field);
            expect(document.querySelector('.map_text_editor_icons').hidden).toBe(false);
        });

        it('pickIcon_givenATouchScreen_leavesTheKeyboardDown', () => {
            // Arrange
            open('go');
            field.blur();
            openIcons();
            document.activeElement.blur();

            // Act
            pickIcon('{tank}', {pointerType: 'touch'});

            // Assert
            expect(editor.getMarkup()).toBe('go{tank}');
            expect(document.activeElement).toBe(document.body);
        });

        it('search_givenInput_isNotAnnouncedAsAChangeOfTheText', () => {
            // Arrange
            open('go');
            openIcons();

            // Act
            document.querySelector('input[type="search"]').dispatchEvent(new Event('input', {bubbles: true}));

            // Assert
            expect(announced).toEqual([]);
        });
    });

    describe('panels', () => {
        const toggle = (name) => document.querySelector(`.map_text_editor_${name}_toggle`);
        const isOpen = () => ['palette', 'icons'].map((name) => !document.querySelector(`.map_text_editor_${name}`).hidden);

        it('toggle_givenAnotherPanelIsOpen_closesThatOne', () => {
            // Arrange
            open('go');

            // Act
            const states = ['color', 'icon', 'icon'].map((name) => {
                toggle(name).click();

                return [...isOpen(), toggle(name).getAttribute('aria-expanded')];
            });

            // Assert
            expect(states).toEqual([[true, false, 'true'], [false, true, 'true'], [false, false, 'false']]);
        });

        it('escape_givenAnOpenPanel_closesOnlyThePanel', () => {
            // Arrange
            open('go');
            const onKeyDown = vi.fn();
            document.querySelector('#popup').addEventListener('keydown', onKeyDown);
            toggle('icon').click();

            // Act
            press('Escape');
            const callsWhileOpen = onKeyDown.mock.calls.length;
            press('Escape');

            // Assert
            expect(isOpen()).toEqual([false, false]);
            expect(callsWhileOpen).toBe(0);
            expect(onKeyDown).toHaveBeenCalledTimes(1);
            expect(document.activeElement).toBe(field);
        });

        it('pointerdown_givenItIsOutsideTheEditor_closesThePanel', () => {
            // Arrange
            open('go');
            toggle('color').click();

            // Act
            field.dispatchEvent(new Event('pointerdown', {bubbles: true}));
            const stateAfterInside = isOpen();
            document.body.dispatchEvent(new Event('pointerdown', {bubbles: true}));

            // Assert
            expect(stateAfterInside).toEqual([true, false]);
            expect(isOpen()).toEqual([false, false]);
        });

        it('destroy_givenAnOpenPanel_noLongerListensToThePage', () => {
            // Arrange
            open('go');
            toggle('color').click();

            // Act
            editor.destroy();
            document.body.dispatchEvent(new Event('pointerdown', {bubbles: true}));

            // Assert
            expect(isOpen()).toEqual([true, false]);
        });

        it('mousedown_givenAButton_leavesTheFocusInTheField', () => {
            // Arrange
            open('go');
            const onButton = new MouseEvent('mousedown', {bubbles: true, cancelable: true});
            const onField = new MouseEvent('mousedown', {bubbles: true, cancelable: true});

            // Act
            toggle('color').dispatchEvent(onButton);
            field.dispatchEvent(onField);

            // Assert
            expect(onButton.defaultPrevented).toBe(true);
            expect(onField.defaultPrevented).toBe(false);
        });
    });

    it('getMarkup_givenThePopupFillsInAnotherText_showsThatOne', () => {
        // Arrange
        open('go');
        savedMarkup = '\r\n{tank}|cFF00FF00';

        // Act
        textarea.value = savedMarkup;
        const markup = editor.getMarkup();

        // Assert
        expect(markup).toBe('\r\n{tank}|cFF00FF00');
        expect(field.querySelector('img').alt).toBe('{tank}');
    });

    it('label_givenAClick_focusesTheField', () => {
        // Arrange
        open('go');
        field.blur();

        // Act
        document.querySelector('label').click();

        // Assert
        expect(document.activeElement).toBe(field);
    });

    it('selectAll_givenAText_selectsIt', () => {
        // Arrange
        open('go {tank}');

        // Act
        editor.selectAll();

        // Assert
        expect(readMapTextSelection(field)).toEqual({start: 0, end: 9});
    });
});
