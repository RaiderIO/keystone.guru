/** MDT's inline markup: an escaped pipe, a colour run's start (|cffRRGGBB) and end (|r), and an icon tag */
const MARKUP = /\|\||\|c[0-9a-fA-F]{2}([0-9a-fA-F]{6})|\|r|\{([^{}|]+)\}/g;

const RAID_MARKER_NAMES = ['star', 'circle', 'diamond', 'triangle', 'moon', 'square', 'cross', 'skull'];
const ROLE_NAMES = ['tank', 'healer', 'dps'];

const MAX_ICONS = 100;

/**
 * Turns the inline markup of a text into elements. The text is another user's: it only ever ends up in text nodes, in
 * the alt text of an icon and, once it is known to be six hex digits, in a colour. Markup that is not understood, and
 * any icon past the first MAX_ICONS, stays in the text as it was written.
 *
 * MapTextExporter.php has to agree on which pipes are shown: both are tested with tests/Fixtures/map_text_pipes.json.
 */
export function createMapTextContent(text: string): DocumentFragment {
    let content = document.createDocumentFragment();
    let colorRun: HTMLElement | null = null;
    let position = 0;
    let iconCount = 0;

    let append = (node: Node | string): void => (colorRun ?? content).append(node);

    for (let match of text.matchAll(MARKUP)) {
        let [markup, color, tag] = match;

        if (match.index > position) {
            append(text.substring(position, match.index));
        }
        position = match.index + markup.length;

        if (color) {
            // Runs do not nest: the next one takes over
            colorRun = document.createElement('span');
            colorRun.style.color = `#${color}`;
            content.append(colorRun);
        } else if (tag) {
            let icon = iconCount < MAX_ICONS ? createTagIcon(markup, tag) : null;
            iconCount += icon ? 1 : 0;
            append(icon ?? markup);
        } else if (markup === '||') {
            append('|');
        } else if (colorRun) {
            colorRun = null;
        } else {
            append(markup);
        }
    }

    if (position < text.length) {
        append(text.substring(position));
    }

    return content;
}

function createTagIcon(markup: string, tag: string): HTMLImageElement | null {
    let iconUrl = findTagIconUrl(tag);
    if (!iconUrl) {
        return null;
    }

    let icon = document.createElement('img');
    icon.className = 'map_text_label_icon';
    icon.alt = markup;
    icon.draggable = false;
    icon.addEventListener('error', () => icon.replaceWith(markup));
    icon.src = iconUrl;

    return icon;
}

/**
 * @returns The icon MDT shows for the tag, or null when there is no such tag or we do not have its icon
 */
function findTagIconUrl(tag: string): string | null {
    let mapContext = getState().getMapContext();
    let separator = tag.indexOf(':');
    let name = (separator === -1 ? tag : tag.substring(0, separator)).toLowerCase();
    let argument = separator === -1 ? '' : tag.substring(separator + 1);

    if (name === 'spell') {
        // {spell:ID:size} is accepted, but the size does nothing
        let spellId = Number.parseInt(argument.match(/^\d{1,10}(?!\d)/)?.[0] ?? '');

        return mapContext.findSpellById(spellId)?.icon_url ?? null;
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
