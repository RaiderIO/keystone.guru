import {ajaxRequest} from '../../../ajaxrequest.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonCollectionPublishRoutesConfirmOptions {
    modalSelector: string;
    yesButtonSelector: string;
    publishUrl: string;
    /** PublishedState name, e.g. "world". Also the suffix of its title translation key. */
    publishedState: string;
}

/**
 * The "make them visible too" confirmation shown after a collection's published state was raised. "Yes" raises
 * every route of the collection that is still less visible than it, computed and authorized server-side - this
 * script never posts a list of routes.
 */
export class CommonCollectionPublishRoutesConfirm extends InlineCode {

    declare options: CommonCollectionPublishRoutesConfirmOptions;

    activate() {
        super.activate();

        $(this.options.yesButtonSelector).on('click', this._onYesClicked.bind(this));
    }

    /**
     * @private
     */
    _onYesClicked() {
        let self = this;
        let $button = $(this.options.yesButtonSelector);

        $button.prop('disabled', true);

        ajaxRequest<{raised_count: number}>({
            type: 'POST',
            url: this.options.publishUrl,
            dataType: 'json',
            success: function (json) {
                bootstrap.Modal.getOrCreateInstance($(self.options.modalSelector)[0]).hide();

                if (json.raised_count > 0) {
                    let stateLabel = lang.get(`js.publish_state_title_${self.options.publishedState}`);
                    let key = json.raised_count === 1
                        ? 'js.collection_publish_routes_confirm_success_one'
                        : 'js.collection_publish_routes_confirm_success_many';

                    showSuccessNotification(lang.get(key, {count: json.raised_count, state: stateLabel}));
                } else {
                    let stateLabel = lang.get(`js.publish_state_title_${self.options.publishedState}`);

                    showInfoNotification(lang.get('js.collection_publish_routes_confirm_none_raised', {state: stateLabel}));
                }
            },
            notifyError: false,
            error: function () {
                $button.prop('disabled', false);

                let stateLabel = lang.get(`js.publish_state_title_${self.options.publishedState}`);

                showErrorNotification(lang.get('js.collection_publish_routes_confirm_save_failed', {state: stateLabel}));
            },
        });
    }
}
