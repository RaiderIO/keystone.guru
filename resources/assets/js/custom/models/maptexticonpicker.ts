import {CLASS_NAMES, RAID_MARKER_NAMES, ROLE_NAMES, findMapTextIconUrl, markIconBroken} from './maptextmarkup.ts';

export interface MapTextIcon {
    /** What goes in the text, braces included */
    tag: string;
    name: string;
    /** What else it is found by */
    searchTerms: string[];
}

export interface MapTextIconSection {
    title: string;
    icons: MapTextIcon[];
}

const SPELL_CATEGORIES = ['groupcd', 'external', 'defensive', 'cc', 'interrupt', 'dispel'];

/**
 * @returns The icons of MDT's own picker in its order, followed by the spells of the dungeon. An icon every viewer of the
 * map would not get to see is not among them.
 */
export function getMapTextIconSections(): MapTextIconSection[] {
    let mapContext = getState().getMapContext();
    let classes = mapContext.getStaticCharacterClasses();
    let classNames = new Map<string, string>(classes.map((characterClass) => [characterClass.key, lang.get(characterClass.name)]));
    let mapTextSpells = mapContext.getStaticMapTextSpells();
    let mapTextSpellIds = new Set(mapTextSpells.map(({id}) => id));

    let sections: MapTextIconSection[] = [
        {
            title: lang.get('js.map_text_icons_raid_markers'),
            icons: RAID_MARKER_NAMES.map((name) => ({tag: `{${name}}`, name: lang.get(`mapicontypes.raid_marker_${name}`), searchTerms: [name]})),
        },
        {
            title: lang.get('js.map_text_icons_roles'),
            icons: ROLE_NAMES.map((name) => ({tag: `{${name}}`, name: lang.get(`mapicontypes.role_${name}`), searchTerms: [name]})),
        },
        {
            title: lang.get('js.map_text_icons_classes'),
            icons: Object.entries(CLASS_NAMES).map(([key, name]) => ({tag: `{${name}}`, name: classNames.get(key) ?? name, searchTerms: [name]})),
        },
        {
            title: lang.get('js.map_text_icons_specializations'),
            icons: classes.flatMap((characterClass) => mapContext.getStaticCharacterClassSpecializations()
                .filter((specialization) => specialization.character_class_id === characterClass.id)
                .map((specialization) => ({
                    tag: `{spec:${specialization.specialization_id}}`,
                    name: `${lang.get(specialization.name)} ${lang.get(characterClass.name)}`,
                    searchTerms: [],
                }))),
        },
        ...SPELL_CATEGORIES.map((category) => ({
            title: lang.get(`js.map_text_icons_${category}`),
            icons: mapTextSpells.filter((spell) => spell.category === category).map((spell) => ({
                tag: `{spell:${spell.id}}`,
                name: spell.name,
                searchTerms: [spell.english_name ?? '', classNames.get(spell.class ?? '') ?? '', CLASS_NAMES[spell.class ?? ''] ?? ''],
            })),
        })),
        {
            title: lang.get('js.map_text_icons_dungeon'),
            icons: mapContext.getDungeonSpells().filter(({id}) => !mapTextSpellIds.has(id))
                .map((spell) => ({tag: `{spell:${spell.id}}`, name: spell.name, searchTerms: []})),
        },
    ];

    return sections.map(({title, icons}) => ({title, icons: icons.filter(({tag}) => getIconUrl(tag) !== null)}))
        .filter(({icons}) => icons.length > 0);
}

/**
 * @param query A part of a name, or the id of a spell
 */
export function searchMapTextIcons(sections: MapTextIconSection[], query: string): MapTextIconSection[] {
    query = query.trim().toLowerCase();
    if (query === '') {
        return sections;
    }

    let isMatch = (text: string): boolean => text.toLowerCase().includes(query);
    let results = sections.map(({title, icons}) => ({
        title,
        icons: isMatch(title) ? icons : icons.filter(({name, searchTerms}) => isMatch(name) || searchTerms.some(isMatch)),
    }));

    let tag = `{spell:${query}}`;
    if (/^\d+$/.test(query) && getIconUrl(tag) !== null) {
        let name = sections.flatMap(({icons}) => icons).find((icon) => icon.tag === tag)?.name
            ?? getState().getMapContext().findSpellById(Number(query))?.name ?? query;
        results.unshift({title: lang.get('js.map_text_icons_spell_id'), icons: [{tag, name, searchTerms: []}]});
    }

    return results.filter(({icons}) => icons.length > 0);
}

function getIconUrl(tag: string): string | null {
    return findMapTextIconUrl(tag.slice(1, -1));
}

export function isTouch(event: MouseEvent): boolean {
    return (event as PointerEvent).pointerType === 'touch';
}

/** Lets the user find an icon and put it in a text */
export class MapTextIconPicker {
    _search: HTMLInputElement;
    _results: HTMLElement;
    _onPick: (tag: string, isTouch: boolean) => void;
    _sections: MapTextIconSection[] | null = null;

    /**
     * @param panel    With a search field in it, and an element for the results
     * @param onPick
     */
    constructor(panel: HTMLElement, onPick: (tag: string, isTouch: boolean) => void) {
        this._search = panel.querySelector('input') as HTMLInputElement;
        this._results = panel.querySelector('.map_text_editor_icon_results') as HTMLElement;
        this._onPick = onPick;

        this._search.addEventListener('input', this._refresh.bind(this));
        this._search.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                this._results.querySelector('button')?.click();
            } else if (event.key === 'ArrowDown') {
                event.preventDefault();
                this._results.querySelector('button')?.focus();
            }
        });
        this._results.addEventListener('keydown', this._onResultsKeyDown.bind(this));
        this._results.addEventListener('click', (event) => {
            let button = (event.target as HTMLElement).closest<HTMLElement>('button');
            if (button) {
                this._pick(button, isTouch(event));
            }
        });
    }

    /**
     * @param isTouchOpened Whether to leave the keyboard of the touch screen down
     */
    open(isTouchOpened: boolean): void {
        this._sections ??= getMapTextIconSections();
        this._search.value = '';
        this._refresh();

        if (!isTouchOpened) {
            this._search.focus({preventScroll: true});
        }
    }

    /**
     * An icon that does not load would be in the text as its tag, so it is picked once it has loaded.
     */
    _pick(button: HTMLElement, isTouchPick: boolean): void {
        let pick = (): void => this._onPick(button.dataset.tag!, isTouchPick);

        if (button.dataset.loaded) {
            pick();
        } else {
            button.querySelector('img')!.addEventListener('load', pick, {once: true});
        }
    }

    _refresh(): void {
        let sections = searchMapTextIcons(this._sections ?? [], this._search.value);

        this._results.replaceChildren(...sections.map((section) => this._createSection(section)));
        this._results.scrollTop = 0;
        this._makeReachable(this._results.querySelector('button'));

        if (sections.length === 0) {
            this._results.append(lang.get('js.map_text_icons_no_results'));
        }
    }

    _createSection({title, icons}: MapTextIconSection): HTMLElement {
        let section = document.createElement('div');
        section.setAttribute('role', 'group');
        section.setAttribute('aria-label', title);

        let header = document.createElement('div');
        header.className = 'map_text_editor_icon_header';
        header.textContent = title;

        let grid = document.createElement('div');
        grid.className = 'map_text_editor_icon_grid';
        grid.append(...icons.map((icon) => this._createButton(icon)));

        section.append(header, grid);

        return section;
    }

    _createButton({tag, name}: MapTextIcon): HTMLElement {
        let iconUrl = getIconUrl(tag) ?? '';
        let button = document.createElement('button');
        button.type = 'button';
        button.tabIndex = -1;
        button.dataset.tag = tag;
        button.title = `${name}\n${tag}`;
        button.setAttribute('aria-label', name);

        let image = document.createElement('img');
        image.alt = '';
        image.loading = 'lazy';
        image.addEventListener('load', () => {
            button.dataset.loaded = 'true';
        });
        image.addEventListener('error', () => {
            markIconBroken(iconUrl);
            button.remove();
        });
        image.src = iconUrl;
        button.append(image);

        return button;
    }

    /**
     * One icon can be reached with the tab key, the arrow keys go to the others.
     */
    _makeReachable(button: HTMLElement | null): void {
        this._results.querySelector<HTMLElement>('button[tabindex="0"]')?.setAttribute('tabindex', '-1');
        button?.setAttribute('tabindex', '0');
    }

    _onResultsKeyDown(event: KeyboardEvent): void {
        let buttons = [...this._results.querySelectorAll<HTMLElement>('button')];
        let index = buttons.indexOf(document.activeElement as HTMLElement);
        let steps = ({ArrowLeft: -1, ArrowRight: 1, ArrowUp: -this._getColumnCount(buttons), ArrowDown: this._getColumnCount(buttons)} as Record<string, number>)[event.key];
        if (index === -1 || steps === undefined) {
            return;
        }

        event.preventDefault();
        let button = buttons[Math.min(buttons.length - 1, Math.max(0, index + steps))];
        this._makeReachable(button);
        button.focus();
    }

    _getColumnCount(buttons: HTMLElement[]): number {
        let width = buttons[0]?.offsetWidth ?? 0;

        return width === 0 ? 1 : Math.max(1, Math.floor(buttons[0].parentElement!.clientWidth / width));
    }
}
