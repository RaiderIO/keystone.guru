import {createMapTextRunsContent, getMapTextPlainText, type MapTextRun} from './maptextmarkup.ts';

/** Positions in the plain text of a field, in which an icon is as long as its tag */
export interface MapTextSelection {
    start: number;
    end: number;
}

/**
 * Reads what a contenteditable field holds, whatever the browser made of it: only text, the tags of our own icons and
 * the colours of our own runs are taken over.
 */
export function readMapTextRuns(field: HTMLElement): MapTextRun[] {
    return readNodes(field, null, field);
}

/**
 * Makes the field show the runs, unless it already does.
 * @returns Whether anything had to change, which takes the caret away
 */
export function renderMapTextRuns(field: HTMLElement, runs: MapTextRun[]): boolean {
    let rendered = field.cloneNode(false) as HTMLElement;
    // Without it the browser neither shows a last line without text, nor puts the caret there
    rendered.append(createMapTextRunsContent(runs), document.createElement('br'));

    field.normalize();
    if (field.isEqualNode(rendered)) {
        return false;
    }

    field.replaceChildren(...rendered.childNodes);

    return true;
}

/**
 * @returns What is selected in the field, or null when the selection is elsewhere
 */
export function readMapTextSelection(field: HTMLElement): MapTextSelection | null {
    let selection = document.getSelection();
    if (!selection?.rangeCount) {
        return null;
    }

    let range = selection.getRangeAt(0);
    if (!field.contains(range.startContainer) || !field.contains(range.endContainer)) {
        return null;
    }

    return {
        start: getPosition(field, range.startContainer, range.startOffset),
        end: getPosition(field, range.endContainer, range.endOffset),
    };
}

export function selectMapText(field: HTMLElement, {start, end}: MapTextSelection): void {
    document.getSelection()?.setBaseAndExtent(...findPoint(field, start), ...findPoint(field, end));
}

export function getPosition(field: HTMLElement, node: Node, offset: number): number {
    let range = document.createRange();
    range.setStart(field, 0);
    range.setEnd(node, offset);

    let length = getMapTextPlainText(readNodes(range.cloneContents(), null, null)).length;

    return Math.min(length, getMapTextPlainText(readMapTextRuns(field)).length);
}

/**
 * @param field Whose line breaks to leave out where they are not shown, or null to count them all
 */
function readNodes(parent: Node, color: string | null, field: Node | null): MapTextRun[] {
    let runs: MapTextRun[] = [];

    for (let node of parent.childNodes) {
        if (node instanceof Text) {
            runs.push({text: node.data, color});
        } else if (node instanceof HTMLImageElement) {
            runs.push({text: node.alt, color});
        } else if (node instanceof HTMLBRElement) {
            runs.push({text: field !== null && isPlaceholder(node, field) ? '' : '\n', color});
        } else if (node instanceof HTMLElement) {
            let startsLine = isLine(node) && node.previousSibling !== null;
            runs.push({text: startsLine ? '\n' : '', color}, ...readNodes(node, node.dataset.color ?? color, field));
        }
    }

    return runs;
}

/**
 * @returns Whether the line break ends a line that browsers show without it as well
 */
function isPlaceholder(lineBreak: Node, field: Node): boolean {
    let node = lineBreak;
    while (node.nextSibling === null && node !== field) {
        node = node.parentNode!;
        if (node === field || isLine(node)) {
            return true;
        }
    }

    return false;
}

/** Older browsers put a line in an element of its own */
function isLine(node: Node): boolean {
    return node instanceof HTMLDivElement || node instanceof HTMLParagraphElement;
}

/**
 * @returns The node and the offset in it that are at a position; where two runs meet, the end of the first
 */
function findPoint(field: HTMLElement, position: number): [Node, number] {
    let walker = document.createTreeWalker(field, NodeFilter.SHOW_ELEMENT | NodeFilter.SHOW_TEXT);

    while (walker.nextNode()) {
        let node = walker.currentNode;

        if (node instanceof Text) {
            if (position <= node.length) {
                return [node, position];
            }
            position -= node.length;
        } else if (node instanceof HTMLImageElement || node instanceof HTMLBRElement) {
            let length = node instanceof HTMLImageElement ? node.alt.length : 1;
            let index = [...node.parentNode!.childNodes].indexOf(node);

            if (position < length) {
                return [node.parentNode!, index];
            }
            if (position === length) {
                return [node.parentNode!, index + 1];
            }
            position -= length;
        }
    }

    return [field, field.childNodes.length];
}
