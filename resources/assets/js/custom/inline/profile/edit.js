// @ts-nocheck
import {copyToClipboard} from '../../util.js';
import {InlineCode} from '../inlinecode.js';
import {defaultAjaxErrorFn, showSuccessNotification} from '../layouts/app.js';

/**
 * @typedef {Object} ProfileEditOptions
 * @property {string} userReportsTableSelector
 * @property {string} adFreeGiveawayTableSelector
 * @property {string} adFreeGiveawayCheckboxSelector
 * @property {string} echoColorSelector
 * @property {string} classColorSelector
 * @property {string} publicProfileUrlSelector
 * @property {string} publicProfileUrlCopyToClipboardSelector
 * @property {string} subscriptionsTableSelector
 * @property {string} subscriptionsEmptySelector
 * @property {string} subscriptionUnfollowSelector
 */

/**
 * @property {ProfileEditOptions} options
 */
export class ProfileEdit extends InlineCode {

    activate() {
        super.activate();

        let self = this;

        let $classColors = $(this.options.classColorSelector);
        $classColors.unbind('click').bind('click', function () {
            $(self.options.echoColorSelector).val($(this).data('color'));
        });

        $(this.options.publicProfileUrlCopyToClipboardSelector).unbind('click').bind('click', function () {
            let $publicProfileUrl = $(self.options.publicProfileUrlSelector);
            copyToClipboard($publicProfileUrl.val(), $publicProfileUrl);
        });

        this._setupSubscriptions();

        $(this.options.userReportsTableSelector).DataTable({
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {})
        });

        $(this.options.adFreeGiveawayTableSelector).on('draw.dt', function (e, settings, json, xhr) {
            $(self.options.adFreeGiveawayCheckboxSelector).unbind('change').bind('change', function () {
                let $this = $(this);
                let userPublicKey = $this.data('publickey');
                let isChecked = $this.is(':checked');

                $.ajax({
                    type: isChecked ? 'POST' : 'DELETE',
                    url: `/ajax/profile/adfree/${userPublicKey}`,
                    dataType: 'json',
                    success: function (json) {
                        showSuccessNotification(isChecked ?
                            lang.get('js.ad_free_giveaway_add_success') :
                            lang.get('js.ad_free_giveaway_remove_success')
                        );
                    },
                    error: function (xhr, textStatus, errorThrown) {
                        // Revert the checkbox
                        $this.prop('checked', !isChecked);

                        defaultAjaxErrorFn(xhr, textStatus, errorThrown);
                    }
                });
            });
        }).DataTable({
            'language': $.extend({}, lang.messages[`${lang.locale}.datatables`], {})
        });
    }

    /**
     * Unfollowing a creator from the subscriptions tab drops their row; the last one gone shows the empty state.
     */
    _setupSubscriptions() {
        let self = this;

        $(this.options.subscriptionUnfollowSelector).unbind('click').bind('click', function () {
            let $button = $(this);
            $button.prop('disabled', true);

            $.ajax({
                type: 'DELETE',
                url: $button.data('unfollow-url'),
                dataType: 'json',
                success: function () {
                    $button.closest('tr').remove();

                    let $table = $(self.options.subscriptionsTableSelector);
                    if ($table.find('tbody tr').length === 0) {
                        $table.hide();
                        $(self.options.subscriptionsEmptySelector).show();
                    }

                    showSuccessNotification(lang.get('js.creator_follow_removed_success'));
                },
                error: function (xhr, textStatus, errorThrown) {
                    $button.prop('disabled', false);

                    defaultAjaxErrorFn(xhr, textStatus, errorThrown);
                }
            });
        });
    }
}
