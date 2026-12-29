import {InlineCode} from '../../inlinecode.ts';

export class CommonGeneralMenuItemsAnchor extends InlineCode {
    activate() {
        super.activate();

        const anchor = window.location.hash;
        if (anchor !== '') {
            let tabTrigger = document.querySelector(`a[href="${anchor}"]`);
            if (tabTrigger !== null) {
                bootstrap.Tab.getOrCreateInstance(tabTrigger).show();
            } else {
                this._showTabAround(document.getElementById(anchor.substring(1)));
            }
        }

        // When you click a nav, update the hash without scrolling the page to the anchor
        $('ul.nav li a').unbind('click').bind('click', function () {
            history.replaceState(undefined, undefined, $(this).attr('href'));
        });
    }

    /**
     * Shows the tab that holds the element, and scrolls to the element once it is on screen.
     *
     * @param {HTMLElement|null} element
     * @private
     */
    _showTabAround(element) {
        let pane = element?.closest('.tab-pane') ?? null;
        let tabTrigger = pane === null ? null : document.querySelector(`a[data-bs-toggle="tab"][href="#${pane.id}"]`);
        if (tabTrigger === null) {
            return;
        }

        tabTrigger.addEventListener('shown.bs.tab', () => element.scrollIntoView(), {once: true});
        bootstrap.Tab.getOrCreateInstance(tabTrigger).show();
    }
}
