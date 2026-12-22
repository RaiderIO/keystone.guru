import {copyToClipboard} from '../../util.ts';
import {InlineCode} from '../inlinecode.ts';

export interface CollectionViewOptions {
    copyLinkButtonSelector: string;
}

export class CollectionView extends InlineCode {
    declare options: CollectionViewOptions;

    activate() {
        super.activate();

        let $copyLinkButton = $(this.options.copyLinkButtonSelector);
        $copyLinkButton.unbind('click').bind('click', function () {
            copyToClipboard($copyLinkButton.data('url'));
        });
    }
}
