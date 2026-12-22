import {InlineCode} from '../../inlinecode.ts';

export class CommonGeneralMenuItemsAnchor extends InlineCode {
    activate() {
        super.activate();

        const anchor = window.location.hash;
        if (anchor !== '') {
            let tabTrigger = document.querySelector(`a[href="${anchor}"]`);
            if (tabTrigger !== null) {
                bootstrap.Tab.getOrCreateInstance(tabTrigger).show();
            }
        }

        // When you click a nav, update the hash without scrolling the page to the anchor
        $('ul.nav li a').unbind('click').bind('click', function () {
            history.replaceState(undefined, undefined, $(this).attr('href'));
        });
    }
}
