export interface DrawerDialogOptions {
    /** The .offcanvas element of the drawer. */
    drawerSelector: string;
    /** Clicking any matching element opens the drawer. */
    openButtonSelector: string | null;
    confirmButtonSelector: string;
    /** Polite live region. */
    statusSelector: string;
}

/**
 * A side drawer used as a dialog: it opens, the user does something in its body, and confirms or dismisses it. The
 * drawer's markup and what happens in its body belong to whoever creates one; this only runs the dialog around it.
 */
export class DrawerDialog {

    declare options: DrawerDialogOptions;
    declare _shownBefore: boolean;
    declare _onFirstShowCallbacks: (() => void)[];
    declare _onShowCallbacks: (() => void)[];
    declare _onConfirmCallbacks: (() => void)[];

    constructor(options: DrawerDialogOptions) {
        this.options = options;

        this._shownBefore = false;
        this._onFirstShowCallbacks = [];
        this._onShowCallbacks = [];
        this._onConfirmCallbacks = [];
    }

    activate() {
        let self = this;

        if (this.options.openButtonSelector) {
            $(document).on('click', this.options.openButtonSelector, function (event) {
                event.preventDefault();
                self.open();
            });
        }

        $(this.options.drawerSelector).on('show.bs.offcanvas', function () {
            if (!self._shownBefore) {
                self._shownBefore = true;
                self._onFirstShowCallbacks.forEach(callback => callback());

                return;
            }

            self._onShowCallbacks.forEach(callback => callback());
        });

        $(this.options.confirmButtonSelector).on('click', function () {
            self._onConfirmCallbacks.forEach(callback => callback());
        });
    }

    open() {
        bootstrap.Offcanvas.getOrCreateInstance($(this.options.drawerSelector)[0]).show();
    }

    close() {
        bootstrap.Offcanvas.getOrCreateInstance($(this.options.drawerSelector)[0]).hide();
    }

    hasBeenShown(): boolean {
        return this._shownBefore;
    }

    /**
     * @param callback Called once, when the drawer opens for the first time.
     */
    onFirstShow(callback: () => void) {
        this._onFirstShowCallbacks.push(callback);
    }

    /**
     * @param callback Called every time the drawer opens after the first time.
     */
    onShow(callback: () => void) {
        this._onShowCallbacks.push(callback);
    }

    /**
     * @param callback Called when the user confirms the dialog; closing it is left to the callback.
     */
    onConfirm(callback: () => void) {
        this._onConfirmCallbacks.push(callback);
    }

    setConfirmButton(text: string, enabled: boolean) {
        $(this.options.confirmButtonSelector).text(text).prop('disabled', !enabled);
    }

    /**
     * @param text Announced to screen readers.
     */
    setStatus(text: string) {
        $(this.options.statusSelector).text(text);
    }

    /**
     * Fires an event on the drawer element, for a host page that only knows the drawer's selector.
     */
    trigger(name: string, parameters: any[]) {
        $(this.options.drawerSelector).trigger(name, parameters);
    }
}
