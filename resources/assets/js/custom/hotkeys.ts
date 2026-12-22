import {DungeonMap} from './dungeonmap.js';
import {Signalable} from './signalable.ts';

// Leaflet's keyboard zoom-out also listens to keyCode 54, which is the `6` key - a draw tool hotkey.
L.Map.Keyboard.prototype.keyCodes.zoomOut = L.Map.Keyboard.prototype.keyCodes.zoomOut.filter((keyCode) => keyCode !== 54);

export interface DrawTool {
    /** Unique per editor; the Leaflet.draw handler type for draw tools */
    id: string;
    /** 'draw' (default), 'pather', 'edit' or 'remove' */
    kind?: string;
    /** Tools sharing a group are rendered in one flyout */
    group?: string | null;
    /** Rendered invisibly, only activated programmatically */
    hidden?: boolean;
    /** Font Awesome class */
    icon?: string;
    /** Translation key of the button label */
    label?: string;
    /** Translation key of the tooltip, receives :hotkey */
    title?: string;
    /** Chord strings such as `1` or `shift+u`; the first one is shown on the button */
    keys?: string[];
    /** Bootstrap button class, defaults to btn-info */
    btnType?: string;
    /** Leaflet.draw handler class (draw tools only) */
    handler?: new (map: L.Map, options?: any) => any;
    /** Leaflet.draw handler options (draw tools only) */
    options?: object;
}

type ChordModifier = 'ctrl' | 'alt' | 'meta' | 'shift';

export class Hotkeys extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        HOTKEY_PRESSED: 'hotkey:pressed',
    });

    declare map: DungeonMap;
    declare tools: DrawTool[];

    constructor(map: DungeonMap) {
        super();
        this.map = map;

        this.map.register(DungeonMap.SIGNALS.MAP_REFRESH, this, (this._mapRefreshed).bind(this));
        this.tools = [];
    }

    /**
     * Called whenever leaflet map has been refreshed.
     * @private
     */
    _mapRefreshed(refreshEvent: object) {
        console.assert(this instanceof Hotkeys, 'this is not an instance of Hotkeys', this);

        $(document).off('keydown.hotkeys').on('keydown.hotkeys', (this.onKeyPressed).bind(this));
    }

    /**
     * Replaces the tools whose keys are listened to.
     */
    setTools(tools: DrawTool[]) {
        this.tools = tools.filter((tool) => Array.isArray(tool.keys) && tool.keys.length > 0);
    }

    /**
     * Whether a keyboard event should be left alone because the user is typing or has a dialog open.
     * @private
     */
    _shouldIgnoreKeyEvent(keyEvent: KeyboardEvent | JQuery.KeyDownEvent): boolean {
        if ($(keyEvent.target as HTMLElement).closest('input, textarea, select, [contenteditable]').length > 0) {
            return true;
        }

        return $('.modal.show').length > 0 || this.map.hasPopupOpen();
    }

    /**
     * Called whenever a key was pressed anywhere on the page.
     */
    onKeyPressed(keyEvent: KeyboardEvent | JQuery.KeyDownEvent) {
        console.assert(this instanceof Hotkeys, 'this is not an instance of Hotkeys', this);

        if (typeof keyEvent.key !== 'string' || this._shouldIgnoreKeyEvent(keyEvent)) {
            return;
        }

        let tool = Hotkeys.findToolForKeyEvent(this.tools, keyEvent);
        if (tool !== null) {
            keyEvent.preventDefault();

            let button = document.querySelector(`[data-draw-tool="${tool.id}"]`);
            if (button !== null) {
                button.dispatchEvent(new MouseEvent('click', {bubbles: true, cancelable: true}));
            }

            this.signal(Hotkeys.SIGNALS.HOTKEY_PRESSED, {
                tool: tool,
                event: keyEvent
            });
        } else if (keyEvent.key === 'Escape') {
            // Provide a way to cancel the current map state always
            getState().getDungeonMap().setMapState(null);
        }
    }

    /**
     * @param chord E.g. `1`, `p` or `shift+u`
     */
    static parseChord(chord: string): {key: string, shift: boolean, ctrl: boolean, alt: boolean, meta: boolean} {
        let parts = chord.toLowerCase().split('+');
        // A chord on the plus key itself ends in an empty part
        let key = parts.pop() || '+';

        return {
            key: key,
            shift: parts.includes('shift'),
            ctrl: parts.includes('ctrl'),
            alt: parts.includes('alt'),
            meta: parts.includes('meta'),
        };
    }

    /**
     * Modifiers must match exactly, so Ctrl+1 does not trigger a tool bound to `1`.
     */
    static matchesChord(chord: string, keyEvent: KeyboardEvent | JQuery.KeyDownEvent): boolean {
        let parsed = Hotkeys.parseChord(chord);

        return parsed.key === keyEvent.key.toLowerCase() &&
            parsed.shift === !!keyEvent.shiftKey &&
            parsed.ctrl === !!keyEvent.ctrlKey &&
            parsed.alt === !!keyEvent.altKey &&
            parsed.meta === !!keyEvent.metaKey;
    }

    static findToolForKeyEvent(tools: DrawTool[], keyEvent: KeyboardEvent | JQuery.KeyDownEvent): DrawTool | null {
        return tools.find((tool) => (tool.keys ?? []).some((chord) => Hotkeys.matchesChord(chord, keyEvent))) ?? null;
    }

    /**
     * @returns E.g. `Shift+U`
     */
    static formatChord(chord: string): string {
        let parsed = Hotkeys.parseChord(chord);
        let parts = [];
        for (let modifier of ['ctrl', 'alt', 'meta', 'shift'] as ChordModifier[]) {
            if (parsed[modifier]) {
                parts.push(modifier.charAt(0).toUpperCase() + modifier.slice(1));
            }
        }
        parts.push(parsed.key.toUpperCase());

        return parts.join('+');
    }
}
