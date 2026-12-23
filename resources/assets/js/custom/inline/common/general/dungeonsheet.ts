/**
 * The mobile dungeon sheet in the header: the filter narrows the rows and hides the sections it empties, Enter
 * follows the first row left, and opening the sheet brings the selected dungeon into view. Switching game version
 * reloads the page, so the sheet reopens itself afterwards on the new version's dungeons.
 */
export class DungeonSheet {
    /**
     * Matches Bootstrap's `lg` breakpoint, from which the sheet is display: none (`d-lg-none`).
     */
    static DESKTOP_MEDIA_QUERY = '(min-width: 992px)';

    static REOPEN_STORAGE_KEY = 'dungeon_sheet_reopen_at';

    /**
     * A switch that takes longer than this never reopens the sheet - it was abandoned, and the visitor would not
     * expect a sheet on whatever page they reach next.
     */
    static REOPEN_MAX_AGE_MS = 30000;

    declare element: HTMLElement;
    declare body: HTMLElement;
    declare input: HTMLInputElement;
    declare rows: HTMLAnchorElement[];
    declare groups: HTMLElement[];
    declare empty: HTMLElement;
    declare desktopMediaQuery: MediaQueryList;

    /**
     * @param element The #dungeon_sheet
     */
    constructor(element: HTMLElement) {
        this.element = element;
        this.body = element.querySelector('.dungeon_sheet_body') as HTMLElement;
        this.input = element.querySelector('.dungeon_sheet_filter_input') as HTMLInputElement;
        this.rows = [...element.querySelectorAll('.dungeon_sheet_row')] as HTMLAnchorElement[];
        this.groups = [...element.querySelectorAll('.dungeon_sheet_group')] as HTMLElement[];
        this.empty = element.querySelector('.dungeon_sheet_empty') as HTMLElement;
        this.desktopMediaQuery = window.matchMedia(DungeonSheet.DESKTOP_MEDIA_QUERY);

        // The sticky header is a stacking context below Bootstrap's body-level backdrop
        document.body.appendChild(element);

        this.input.addEventListener('input', () => this.filter(this.input.value));
        this.input.addEventListener('keydown', this._onInputKeyDown.bind(this));
        element.addEventListener('show.bs.offcanvas', this._onShow.bind(this));
        element.addEventListener('hidden.bs.offcanvas', this._onHidden.bind(this));
        element.querySelectorAll<HTMLElement>('.game_version_segment').forEach(
            segment => segment.addEventListener('click', this._onGameVersionClick.bind(this))
        );

        // Bootstrap only dismisses an offcanvas on resize once it stops being position: fixed, so an open sheet
        // hidden by d-lg-none would leave its backdrop, scroll lock and focus trap behind
        this.desktopMediaQuery.addEventListener('change', event => {
            if (event.matches) {
                this.hide();
            }
        });

        // Back from the version's page restores this one from the bfcache as it was left: mid-switch
        window.addEventListener('pageshow', event => {
            if (event.persisted) {
                this._endGameVersionSwitch();
            }
        });

        this._reopenAfterGameVersionSwitch();
    }

    show() {
        bootstrap.Offcanvas.getOrCreateInstance(this.element).show();
    }

    hide() {
        bootstrap.Offcanvas.getInstance(this.element)?.hide();
    }

    /**
     * The tapped version takes the selection at once and the list dims, so the tap reads as taken while the
     * page reloads.
     */
    _onGameVersionClick(event: MouseEvent) {
        // A modified click opens the version elsewhere - this page is not reloading
        if (event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }

        const segment = event.currentTarget as HTMLElement;
        if (segment.hasAttribute('aria-current')) {
            return;
        }

        sessionStorage.setItem(DungeonSheet.REOPEN_STORAGE_KEY, `${Date.now()}`);

        this.element.querySelectorAll('.game_version_segment').forEach(other => {
            other.classList.remove('border-accent');
            other.removeAttribute('aria-current');
        });
        segment.classList.add('border-accent');
        segment.setAttribute('aria-current', 'true');
        this.element.classList.add('is-switching');
        this.body.setAttribute('aria-busy', 'true');
    }

    _endGameVersionSwitch() {
        this.element.classList.remove('is-switching');
        this.body.removeAttribute('aria-busy');
        this.element.querySelectorAll<HTMLElement>('.game_version_segment').forEach((segment) => {
            const isCurrent = segment.dataset.current === 'true';
            segment.classList.toggle('border-accent', isCurrent);
            if (isCurrent) {
                segment.setAttribute('aria-current', 'true');
            } else {
                segment.removeAttribute('aria-current');
            }
        });
    }

    _reopenAfterGameVersionSwitch() {
        const reopenAt = parseInt(sessionStorage.getItem(DungeonSheet.REOPEN_STORAGE_KEY) ?? '', 10);
        sessionStorage.removeItem(DungeonSheet.REOPEN_STORAGE_KEY);

        if (Number.isNaN(reopenAt) || Date.now() - reopenAt > DungeonSheet.REOPEN_MAX_AGE_MS || this.desktopMediaQuery.matches) {
            return;
        }

        this.show();
    }

    filter(query: string) {
        for (const row of this.rows) {
            row.parentElement!.hidden = !DungeonSheet.rowMatches(row.dataset.filterText ?? '', query);
        }

        for (const group of this.groups) {
            group.hidden = group.querySelector('li:not([hidden])') === null;
        }

        this.empty.hidden = this.visibleRows().length > 0;
    }

    visibleRows(): HTMLAnchorElement[] {
        return this.rows.filter(row => !row.parentElement!.hidden);
    }

    _onInputKeyDown(event: KeyboardEvent) {
        // Enter also confirms an IME composition, which must not navigate away
        if (event.key !== 'Enter' || event.isComposing) {
            return;
        }

        event.preventDefault();
        this.visibleRows()[0]?.click();
    }

    /**
     * Centres the selected dungeon in the list. The sheet is still off-screen but laid out here, so the scroll
     * lands before it slides in rather than visibly after.
     */
    _onShow() {
        const selected = this.element.querySelector('.dungeon_sheet_row[aria-current]');
        if (selected === null) {
            return;
        }

        const bodyRect = this.body.getBoundingClientRect();
        const rowRect = selected.getBoundingClientRect();
        this.body.scrollTop += rowRect.top - bodyRect.top - (bodyRect.height - rowRect.height) / 2;
    }

    _onHidden() {
        if (this.input.value === '') {
            return;
        }

        this.input.value = '';
        this.filter('');
    }

    /**
     * Whether every term of the filter occurs somewhere in a row's filter text, in any order and ignoring case and
     * accents - "zul g" finds Zul'Gurub, "brd" finds Blackrock Depths by its abbreviation.
     *
     * @param filterText The row's lowercase name and abbreviation
     * @param query What the visitor typed
     */
    static rowMatches(filterText: string, query: string): boolean {
        const haystack = DungeonSheet.foldForFilter(filterText);

        return DungeonSheet.foldForFilter(query).split(/\s+/)
            .filter(term => term !== '')
            .every(term => haystack.includes(term));
    }

    static foldForFilter(text: string): string {
        return text.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
    }
}
