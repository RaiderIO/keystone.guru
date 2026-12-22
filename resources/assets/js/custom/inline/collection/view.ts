import {copyToClipboard} from '../../util.ts';
import {InlineCode} from '../inlinecode.ts';

/**
 * @typedef {Object} CollectionViewOptions
 * @property {string} copyLinkButtonSelector
 */

/**
 * @property {CollectionViewOptions} options
 */
export class CollectionView extends InlineCode {

    activate() {
        super.activate();

        let $copyLinkButton = $(this.options.copyLinkButtonSelector);
        $copyLinkButton.unbind('click').bind('click', function () {
            copyToClipboard($copyLinkButton.data('url'));
        });
    }
}
