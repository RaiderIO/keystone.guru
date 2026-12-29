/** MDT's inline markup: an escaped pipe, and a colour run's start (|cffRRGGBB) and end (|r) */
const MARKUP = /\|\||\|c[0-9a-fA-F]{2}([0-9a-fA-F]{6})|\|r/g;

/** An icon tag, in a text without its other markup */
const TAG = /\{([^{}|]+)\}/g;

export const RAID_MARKER_NAMES = ['star', 'circle', 'diamond', 'triangle', 'moon', 'square', 'cross', 'skull'];
export const ROLE_NAMES = ['tank', 'healer', 'dps'];
/** By the key of the class, in MDT's order. The tags are in English in every language. */
export const CLASS_NAMES: Record<string, string> = {
    death_knight: 'Death Knight',
    demon_hunter: 'Demon Hunter',
    druid: 'Druid',
    evoker: 'Evoker',
    hunter: 'Hunter',
    mage: 'Mage',
    monk: 'Monk',
    paladin: 'Paladin',
    priest: 'Priest',
    rogue: 'Rogue',
    shaman: 'Shaman',
    warlock: 'Warlock',
    warrior: 'Warrior',
};

export const MAX_ICONS = 100;

/** Icons that turned out not to load, which are shown as their tag from then on */
const brokenIconUrls = new Set<string>();

/** A piece of a text in one colour. Its text has icons as their tag, and pipes unescaped. */
export interface MapTextRun {
    text: string;
    /** #rrggbb, or null in the colour of the text as a whole */
    color: string | null;
}

/**
 * MapTextExporter.php has to agree on which pipes are shown: both are tested with tests/Fixtures/map_text_pipes.json.
 *
 * @returns The runs of a text; markup that is not understood is part of their text, as it was written
 */
export function parseMapText(markup: string): MapTextRun[] {
    let runs: MapTextRun[] = [];
    let run: MapTextRun = {text: '', color: null};
    let position = 0;

    // Runs do not nest: the next one takes over
    let startRun = (color: string | null): void => {
        runs.push(run);
        run = {text: '', color};
    };

    for (let match of markup.matchAll(MARKUP)) {
        run.text += markup.substring(position, match.index);
        position = match.index + match[0].length;

        if (match[1]) {
            startRun(`#${match[1].toLowerCase()}`);
        } else if (match[0] === '||') {
            run.text += '|';
        } else if (run.color !== null) {
            startRun(null);
        } else {
            run.text += match[0];
        }
    }

    run.text += markup.substring(position);
    runs.push(run);

    return runs.filter(({text}) => text !== '');
}

/**
 * @returns The markup of the runs. Of markup that parseMapText() read it can differ in how it is written, never in what
 * it shows.
 */
export function serializeMapText(runs: MapTextRun[]): string {
    return mergeMapTextRuns(runs).map(({text, color}) => {
        let escapedText = text.replaceAll('|', '||');

        return color === null ? escapedText : `|cff${color.substring(1)}${escapedText}|r`;
    }).join('');
}

/**
 * @returns The runs without empty ones and without two of the same colour in a row
 */
export function mergeMapTextRuns(runs: MapTextRun[]): MapTextRun[] {
    let mergedRuns: MapTextRun[] = [];

    for (let {text, color} of runs) {
        let previousRun = mergedRuns.at(-1);

        if (text !== '' && previousRun?.color === color) {
            previousRun.text += text;
        } else if (text !== '') {
            mergedRuns.push({text, color});
        }
    }

    return mergedRuns;
}

/**
 * @returns The part of the runs between two positions in their text, in which a tag is as long as it is written
 */
export function sliceMapText(runs: MapTextRun[], start: number, end: number = Infinity): MapTextRun[] {
    let position = 0;

    return runs.map(({text, color}) => {
        let slice = {text: text.substring(start - position, end - position), color};
        position += text.length;

        return slice;
    }).filter(({text}) => text !== '');
}

/**
 * @returns What the runs read as, icons as their tag
 */
export function getMapTextPlainText(runs: MapTextRun[]): string {
    return runs.map(({text}) => text).join('');
}

/**
 * @returns How many tags in the runs are shown as an icon, or would be without the maximum
 */
export function countMapTextIcons(runs: MapTextRun[]): number {
    return runs.flatMap(({text}) => [...text.matchAll(TAG)]).filter(([, tag]) => findMapTextIconUrl(tag) !== null).length;
}

/**
 * Turns the inline markup of a text into elements. The text is another user's: it only ever ends up in text nodes, in
 * the alt text of an icon and, once it is known to be six hex digits, in a colour. Markup that is not understood, and
 * any icon past the first MAX_ICONS, stays in the text as it was written.
 */
export function createMapTextContent(text: string): DocumentFragment {
    return createMapTextRunsContent(parseMapText(text));
}

export function createMapTextRunsContent(runs: MapTextRun[]): DocumentFragment {
    let content = document.createDocumentFragment();
    let iconCount = 0;

    for (let {text, color} of runs) {
        let parent: ParentNode = content;
        let position = 0;

        if (color !== null) {
            let colorRun = document.createElement('span');
            colorRun.dataset.color = color;
            colorRun.style.color = color;
            content.append(colorRun);
            parent = colorRun;
        }

        for (let match of text.matchAll(TAG)) {
            let icon = iconCount < MAX_ICONS ? createTagIcon(match[0], match[1]) : null;
            if (icon) {
                parent.append(...[text.substring(position, match.index), icon].filter((node) => node !== ''));
                position = match.index + match[0].length;
                iconCount++;
            }
        }

        if (position < text.length) {
            parent.append(text.substring(position));
        }
    }

    return content;
}

function createTagIcon(markup: string, tag: string): HTMLImageElement | null {
    let iconUrl = findMapTextIconUrl(tag);
    if (!iconUrl) {
        return null;
    }

    let icon = document.createElement('img');
    icon.className = 'map_text_label_icon';
    icon.alt = markup;
    icon.draggable = false;
    icon.addEventListener('error', () => {
        markIconBroken(iconUrl);
        icon.replaceWith(markup);
    });
    icon.src = iconUrl;

    return icon;
}

export function markIconBroken(iconUrl: string): void {
    brokenIconUrls.add(iconUrl);
}

/**
 * @param tag Without its braces
 * @returns The icon MDT shows for the tag, or null when there is no such tag or we do not have its icon
 */
export function findMapTextIconUrl(tag: string): string | null {
    let iconUrl = findTagIconUrl(tag);

    return iconUrl === null || brokenIconUrls.has(iconUrl) ? null : iconUrl;
}

function findTagIconUrl(tag: string): string | null {
    let mapContext = getState().getMapContext();
    let separator = tag.indexOf(':');
    let name = (separator === -1 ? tag : tag.substring(0, separator)).toLowerCase();
    let argument = separator === -1 ? '' : tag.substring(separator + 1);

    if (name === 'spell') {
        // {spell:ID:size} is accepted, but the size does nothing
        let spellId = Number.parseInt(argument.match(/^\d{1,10}(?!\d)/)?.[0] ?? '');

        return (mapContext.findSpellById(spellId) ?? mapContext.findStaticMapTextSpellById(spellId))?.icon_url ?? null;
    }

    if (name === 'spec') {
        return mapContext.getStaticCharacterClassSpecializations()
            .find((specialization) => `${specialization.specialization_id}` === argument)?.icon_url ?? null;
    }

    if (argument !== '') {
        return null;
    }

    if (ROLE_NAMES.includes(name)) {
        return mapContext.getMapIconTypeByKey(`role_${name}`).icon_url;
    }

    let raidMarkerName = name === 'x' ? 'cross' : (RAID_MARKER_NAMES[Number(name.match(/^rt([1-8])$/)?.[1]) - 1] ?? name);
    if (RAID_MARKER_NAMES.includes(raidMarkerName)) {
        return mapContext.getMapIconTypeByKey(`raid_marker_${raidMarkerName}`).icon_url;
    }

    return mapContext.getStaticCharacterClasses()
        .find((characterClass) => characterClass.key.replace('_', ' ') === name)?.icon_url ?? null;
}
