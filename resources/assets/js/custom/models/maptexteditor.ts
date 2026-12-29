import {c} from '../constants.ts';
import {readMapTextRuns, readMapTextSelection, renderMapTextRuns, selectMapText, type MapTextSelection} from './maptexteditordom.ts';
import {MapTextIconPicker, isTouch} from './maptexticonpicker.ts';
import {
    MAX_ICONS, countMapTextIcons, getMapTextPlainText, parseMapText, serializeMapText, sliceMapText, type MapTextRun
} from './maptextmarkup.ts';

interface HistoryEntry {
    markup: string;
    selection: MapTextSelection;
}

const MAX_HISTORY = 200;
/** Typing without a longer pause than this is undone at once */
const TYPING_PAUSE_MS = 1000;

/**
 * Edits a text on the map as it looks, in place of a textarea that holds its markup. The markup is what is edited: the
 * field is a view of it, and the browser's own changes to the field are read back into it.
 */
export class MapTextEditor {
    _textarea: HTMLTextAreaElement;
    /** The markup as it was last saved or received, exactly as it was written */
    _getSavedMarkup: () => string;
    _element: HTMLElement;
    _field: HTMLElement;
    _palette: HTMLElement;
    _iconPanel: HTMLElement;
    _iconPicker: MapTextIconPicker;
    _listeners: AbortController;
    _markup: string = '';
    /** What the textarea made of the markup, to notice when somebody else changes it */
    _textareaValue: string = '';
    _selection: MapTextSelection = {start: 0, end: 0};
    /** What was selected before the change the browser is making */
    _selectionBeforeInput: MapTextSelection | null = null;
    /** The colour of what is typed next, when it is not to be that of the text before it */
    _typingColor: string | null | undefined;
    _isComposing: boolean = false;
    _history: HistoryEntry[] = [];
    _historyIndex: number = 0;
    _lastTypedAt: number = 0;

    constructor(textarea: HTMLTextAreaElement, getSavedMarkup: () => string) {
        this._textarea = textarea;
        this._getSavedMarkup = getSavedMarkup;
        this._listeners = new AbortController();

        let container = document.createElement('div');
        container.innerHTML = Handlebars.templates['map_text_editor_template']({id: textarea.id});
        this._element = container.firstElementChild as HTMLElement;
        this._field = this._find('.map_text_editor_field');
        this._palette = this._find('.map_text_editor_palette');
        this._iconPanel = this._find('.map_text_editor_icons');
        this._iconPicker = new MapTextIconPicker(this._iconPanel, this._insertIcon.bind(this));

        try {
            this._field.contentEditable = 'plaintext-only';
        } catch {
            // Not every browser has it: what they add beyond text is dropped when the field is read
        }

        textarea.after(this._element);
        textarea.hidden = true;

        this._createPalette();
        this._listen();
        this._load(getSavedMarkup());
    }

    /**
     * @returns The markup of the text. It is the saved markup to the letter until the user changes something.
     */
    getMarkup(): string {
        // The popup fills in what somebody else saved
        if (this._textarea.value !== this._textareaValue) {
            this._load(this._getSavedMarkup());
        }

        return this._markup;
    }

    focus(): void {
        this._field.focus({preventScroll: true});
        selectMapText(this._field, this._selection);
    }

    selectAll(): void {
        this._selection = {start: 0, end: this._getPlainText().length};
        this.focus();
    }

    destroy(): void {
        this._listeners.abort();
    }

    _find(selector: string): HTMLElement {
        return this._element.querySelector(selector) as HTMLElement;
    }

    _load(markup: string): void {
        this._setMarkup(markup);
        let end = this._getPlainText().length;
        this._selection = {start: end, end};
        this._typingColor = undefined;
        this._history = [{markup, selection: this._selection}];
        this._historyIndex = 0;

        renderMapTextRuns(this._field, parseMapText(markup));
        this._refreshToolbar();
    }

    _setMarkup(markup: string): void {
        this._markup = markup;
        this._textarea.value = markup;
        this._textareaValue = this._textarea.value;
    }

    _getPlainText(): string {
        return getMapTextPlainText(parseMapText(this._markup));
    }

    _createPalette(): void {
        let classes = getState().getMapContext().getStaticCharacterClasses();
        let createSwatch = (color: string, name: string): HTMLElement => {
            let swatch = document.createElement('button');
            swatch.type = 'button';
            swatch.className = 'map_text_editor_swatch';
            swatch.dataset.color = color;
            swatch.style.backgroundColor = color;
            swatch.title = name;
            swatch.setAttribute('aria-label', name);

            return swatch;
        };

        this._find('.map_text_editor_basic_colors').append(
            ...c.map.mapText.basicColors.map(({key, color}) => createSwatch(color, lang.get(`js.map_text_color_${key}`)))
        );
        this._find('.map_text_editor_class_colors').append(
            ...classes.map((characterClass) => createSwatch(characterClass.color.toLowerCase(), lang.get(characterClass.name)))
        );
    }

    _listen(): void {
        let options = {signal: this._listeners.signal};
        let on = <K extends keyof HTMLElementEventMap>(target: HTMLElement, type: K, listener: (event: HTMLElementEventMap[K]) => void): void => {
            target.addEventListener(type, listener, options);
        };

        // The markup is announced through the textarea
        on(this._element, 'input', (event) => event.stopPropagation());
        on(this._element, 'change' as 'input', (event) => event.stopPropagation());
        on(this._element, 'keydown', this._onKeyDown.bind(this));
        // The field keeps its focus and its selection while a button is used
        on(this._element, 'mousedown', (event) => {
            if ((event.target as HTMLElement).closest('button')) {
                event.preventDefault();
            }
        });

        on(this._field, 'beforeinput', this._onBeforeInput.bind(this));
        on(this._field, 'input', () => {
            if (!this._isComposing) {
                this._readField();
            }
        });
        on(this._field, 'compositionstart', () => {
            this._isComposing = true;
        });
        on(this._field, 'compositionend', () => {
            this._isComposing = false;
            this._readField();
        });
        on(this._field, 'dragstart', (event) => event.preventDefault());
        on(this._field, 'paste', (event) => {
            event.preventDefault();
            this._onSelectionChange();
            this._insertMarkup(event.clipboardData?.getData('text/plain') ?? '');
        });
        on(this._field, 'copy', this._onCopy.bind(this));
        on(this._field, 'cut', (event) => {
            this._onCopy(event);
            this._replaceSelection([]);
        });

        on(this._find('.map_text_editor_color_toggle'), 'click', () => this._togglePanel(this._palette));
        on(this._find('.map_text_editor_icon_toggle'), 'click', (event) => {
            this._togglePanel(this._iconPanel);
            if (!this._iconPanel.hidden) {
                this._iconPicker.open(isTouch(event));
            }
        });
        on(this._palette, 'click', (event) => {
            let swatch = (event.target as HTMLElement).closest<HTMLElement>('.map_text_editor_swatch');
            if (swatch) {
                this._applyColor(swatch.dataset.color || null);
            }
        });

        document.addEventListener('selectionchange', this._onSelectionChange.bind(this), options);
        document.addEventListener('pointerdown', (event) => {
            if (!this._element.contains(event.target as Node)) {
                this._togglePanel(null);
            }
        }, {...options, capture: true});

        document.querySelector<HTMLElement>(`label[for="${this._textarea.id}"]`)?.addEventListener('click', (event) => {
            event.preventDefault();
            this.focus();
        }, options);
    }

    _onKeyDown(event: KeyboardEvent): void {
        let isInField = event.target === this._field;
        let key = event.key.toLowerCase();

        if (key === 'escape' && this._getOpenPanel() !== null) {
            event.preventDefault();
            event.stopPropagation();
            this._togglePanel(null);
            this.focus();
        } else if (isInField && (event.ctrlKey || event.metaKey) && !event.altKey && (key === 'z' || key === 'y')) {
            event.preventDefault();
            this._travel(key === 'y' || event.shiftKey ? 1 : -1);
        }
    }

    _onBeforeInput(event: InputEvent): void {
        // The browser announces a moved caret late
        this._onSelectionChange();
        this._selectionBeforeInput = this._isComposing ? this._selectionBeforeInput : this._selection;

        let type = event.inputType;
        if (type === 'insertParagraph' || type === 'insertLineBreak') {
            event.preventDefault();
            this._replaceSelection([{text: '\n', color: this._getCaretColor()}]);
        } else if (type === 'historyUndo' || type === 'historyRedo') {
            event.preventDefault();
            this._travel(type === 'historyRedo' ? 1 : -1);
        } else if (type === 'insertFromDrop') {
            let [range] = event.getTargetRanges();
            event.preventDefault();
            if (range) {
                document.getSelection()?.setBaseAndExtent(range.startContainer, range.startOffset, range.endContainer, range.endOffset);
                this._selection = readMapTextSelection(this._field) ?? this._selection;
            }
            this._insertMarkup(event.dataTransfer?.getData('text/plain') || (event.data ?? ''));
        } else if (type.startsWith('format')) {
            event.preventDefault();
        }
    }

    _onCopy(event: ClipboardEvent): void {
        event.preventDefault();
        this._onSelectionChange();

        let {start, end} = this._selection;
        if (start === end) {
            return;
        }

        event.clipboardData?.setData('text/plain', serializeMapText(sliceMapText(parseMapText(this._markup), start, end)));
    }

    _onSelectionChange(): void {
        let selection = this._isComposing ? null : readMapTextSelection(this._field);
        if (selection === null || (selection.start === this._selection.start && selection.end === this._selection.end)) {
            return;
        }

        this._selection = selection;
        this._typingColor = undefined;
        this._refreshToolbar();
    }

    /**
     * Takes over what the browser changed in the field.
     */
    _readField(): void {
        let runs = readMapTextRuns(this._field);
        let selection = readMapTextSelection(this._field) ?? this._selection;

        if (this._typingColor !== undefined) {
            let before = this._selectionBeforeInput ?? this._selection;
            let insertedLength = getMapTextPlainText(runs).length - this._getPlainText().length + before.end - before.start;
            if (insertedLength > 0) {
                runs = colorRuns(runs, selection.end - insertedLength, selection.end, this._typingColor);
                this._typingColor = undefined;
            }
        }

        this._change(runs, selection, true);
    }

    /**
     * @param isTyping Whether to undo it along with what was typed just before it
     * @returns Whether the text has room for the change
     */
    _change(runs: MapTextRun[], selection: MapTextSelection, isTyping: boolean = false): boolean {
        let markup = serializeMapText(runs);
        let currentRuns = parseMapText(this._markup);
        let refusal: string | null = null;

        if (markup === serializeMapText(currentRuns)) {
            // Nothing the user can see changed, so the text stays as it was written
            markup = this._markup;
        } else if (isGrowingPast(c.map.mapText.maxLength, countCharacters(this._markup), countCharacters(markup))) {
            refusal = lang.get('js.map_text_editor_too_long', {max: c.map.mapText.maxLength});
        } else if (isGrowingPast(MAX_ICONS, countMapTextIcons(currentRuns), countMapTextIcons(runs))) {
            refusal = lang.get('js.map_text_editor_too_many_icons', {max: MAX_ICONS});
        }

        if (refusal !== null) {
            this._show(this._markup, this._selectionBeforeInput ?? this._selection);
            this._refreshToolbar(refusal);

            return false;
        }

        if (markup !== this._markup) {
            this._remember({markup, selection}, isTyping);
        }
        this._show(markup, selection);

        return true;
    }

    /**
     * Shows a text in the field and tells the popup about it.
     */
    _show(markup: string, selection: MapTextSelection): void {
        let isChanged = markup !== this._markup;

        this._setMarkup(markup);
        this._selection = selection;
        this._selectionBeforeInput = null;

        let hasFocus = document.activeElement === this._field;
        if (renderMapTextRuns(this._field, parseMapText(markup)) && hasFocus) {
            selectMapText(this._field, selection);
        }
        this._refreshToolbar();

        if (isChanged) {
            this._textarea.dispatchEvent(new Event('input', {bubbles: true}));
        }
    }

    _remember(entry: HistoryEntry, isTyping: boolean): void {
        let now = performance.now();
        let isContinuing = isTyping && now - this._lastTypedAt < TYPING_PAUSE_MS && this._historyIndex === this._history.length - 1
            && this._historyIndex > 0;

        this._history.splice(isContinuing ? this._historyIndex : this._historyIndex + 1, Infinity, entry);
        this._history.splice(0, this._history.length - MAX_HISTORY);
        this._historyIndex = this._history.length - 1;
        this._lastTypedAt = isTyping ? now : -Infinity;
    }

    _travel(steps: number): void {
        let entry = this._history[this._historyIndex + steps];
        if (!entry) {
            return;
        }

        this._historyIndex += steps;
        this._lastTypedAt = -Infinity;
        this._typingColor = undefined;
        this._show(entry.markup, entry.selection);
    }

    _replaceSelection(replacement: MapTextRun[]): boolean {
        let {start, end} = this._selection;
        let runs = parseMapText(this._markup);
        let caret = start + getMapTextPlainText(replacement).length;

        this._selectionBeforeInput = null;

        return this._change([...sliceMapText(runs, 0, start), ...replacement, ...sliceMapText(runs, end)], {start: caret, end: caret});
    }

    /**
     * Inserts a text from elsewhere, which can be the markup of another text on the map.
     */
    _insertMarkup(markup: string): void {
        let color = this._getCaretColor();
        let runs = parseMapText(markup.replace(/\r\n?/g, '\n'));

        if (runs.length > 0) {
            this._replaceSelection(runs.map((run) => ({text: run.text, color: run.color ?? color})));
        }
    }

    _insertIcon(tag: string, isTouch: boolean): void {
        this._replaceSelection([{text: tag, color: this._getCaretColor()}]);

        // On a touch screen the keyboard would come up over the icons with every one that is picked
        if (!isTouch) {
            this.focus();
        }
    }

    /**
     * Colours what is selected, or what is typed next.
     */
    _applyColor(color: string | null): void {
        let {start, end} = this._selection;

        if (start === end) {
            this._typingColor = color;
            this._refreshToolbar();
        } else {
            this._selectionBeforeInput = null;
            this._change(colorRuns(parseMapText(this._markup), start, end, color), {start, end});
        }

        this._togglePanel(null);
        this.focus();
    }

    _getCaretColor(): string | null {
        if (this._typingColor !== undefined) {
            return this._typingColor;
        }

        let runs = parseMapText(this._markup);
        let {start, end} = this._selection;
        // Of the first character selected, or else of the one that is typed after
        let position = start === end ? Math.max(0, start - 1) : start;
        let [run] = sliceMapText(runs, position, position + 1);

        return run?.color ?? null;
    }

    _getOpenPanel(): HTMLElement | null {
        return [this._palette, this._iconPanel].find((panel) => !panel.hidden) ?? null;
    }

    /**
     * Opens a panel, or closes it when it is open. Only one is open at a time.
     */
    _togglePanel(panel: HTMLElement | null): void {
        let isOpening = panel !== null && panel.hidden;

        for (let [candidate, toggle] of [[this._palette, '.map_text_editor_color_toggle'], [this._iconPanel, '.map_text_editor_icon_toggle']] as const) {
            candidate.hidden = !(isOpening && candidate === panel);
            this._find(toggle).setAttribute('aria-expanded', `${!candidate.hidden}`);
        }
    }

    _refreshToolbar(refusal: string | null = null): void {
        let color = this._getCaretColor();
        let length = countCharacters(this._markup);

        this._find('.map_text_editor_current_color').style.backgroundColor = color ?? '';
        for (let swatch of this._palette.querySelectorAll<HTMLElement>('.map_text_editor_swatch')) {
            swatch.setAttribute('aria-pressed', `${(swatch.dataset.color || null) === color}`);
        }

        this._find('.map_text_editor_count').textContent = `${length} / ${c.map.mapText.maxLength}`;
        this._find('.map_text_editor_message').textContent = refusal ?? '';
    }
}

function colorRuns(runs: MapTextRun[], start: number, end: number, color: string | null): MapTextRun[] {
    return [
        ...sliceMapText(runs, 0, start),
        ...sliceMapText(runs, start, end).map(({text}) => ({text, color})),
        ...sliceMapText(runs, end),
    ];
}

/** An imported text can be past a limit that has since changed: it can be made shorter, not longer */
function isGrowingPast(max: number, current: number, next: number): boolean {
    return next > max && next > current;
}

/** The way the server counts them: an emoji is one */
function countCharacters(text: string): number {
    return [...text].length;
}
