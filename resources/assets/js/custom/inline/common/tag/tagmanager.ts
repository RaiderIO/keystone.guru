import {InlineCode} from '../../inlinecode.ts';
import type {InlineCodeOptions} from '../../inlinecode.ts';

export class CommonTagTagManager extends InlineCode {
    declare options: InlineCodeOptions;

    activate() {
        super.activate();

        let $saveTag = $('.tag_save');
        $saveTag.unbind('click').bind('click', this._onTagSaveClicked);

        let $deleteTag = $('.tag_delete');
        $deleteTag.unbind('click').bind('click', this._onTagDeleteClicked);
    }

    /**
     * @private
     */
    _onTagSaveClicked(this: HTMLElement) {
        let id = $(this).data('id');

        guardedAjaxClick(this, {
            type: 'PUT',
            url: `/ajax/tag/${id}/all`,
            data: {
                name: $(`#tag_name_${id}`).val(),
                color: $(`#tag_color_${id}`).val()
            },
            dataType: 'json',
            success: function (json) {
                showSuccessNotification(lang.get('js.save_tag_success'));
            }
        });
    }

    /**
     * @private
     */
    _onTagDeleteClicked(this: HTMLElement) {
        let id = $(this).data('id');

        guardedAjaxClick(this, {
            type: 'POST',
            url: `/ajax/tag/${id}/all`,
            data: {
                _method: 'DELETE'
            },
            dataType: 'json',
            success: function (json) {
                $(`#tag_row_${id}`).fadeOut();

                showSuccessNotification(lang.get('js.delete_tag_success'));
            }
        });
    }
}
