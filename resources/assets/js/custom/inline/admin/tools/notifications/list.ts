import {InlineCode} from '../../../inlinecode.ts';

/**
 * @typedef {Object} AdminToolsNotificationsListOptions
 * @property {string} audienceSelector
 * @property {string} filterAudience
 * @property {string} filtersSelector
 * @property {string} previewButtonSelector
 * @property {string} previewResultSelector
 * @property {string} previewUrl
 */

/**
 * @property {AdminToolsNotificationsListOptions} options
 */
export class AdminToolsNotificationsList extends InlineCode {

    activate() {
        super.activate();

        let self = this;

        $(this.options.audienceSelector).on('change', function () {
            $(self.options.filtersSelector).toggle($(this).val() === self.options.filterAudience);
        });

        $(this.options.filtersSelector).find(':input').on('change', function () {
            $(self.options.previewResultSelector).text('');
        });

        $(this.options.previewButtonSelector).on('click', this._preview.bind(this));
    }

    /**
     * @private
     */
    _preview() {
        let self = this;
        let $result = $(this.options.previewResultSelector);

        let data = {};
        $(this.options.filtersSelector).find(':input[name]').each(function () {
            let $input = $(this);
            // An empty field is left out rather than sent as `name=`, so it reads as "no filter"
            if ($input.is(':checkbox') ? $input.is(':checked') : $input.val() !== '') {
                data[$input.attr('name')] = $input.val();
            }
        });

        $.ajax({
            type: 'GET',
            url: this.options.previewUrl,
            dataType: 'json',
            data: data,
            success: function (json) {
                $result.removeClass('text-danger').text(lang.get('js.admin_notification_filter_preview_count', {count: json.count}));
            },
            error: function (xhr) {
                let errors = xhr.responseJSON && xhr.responseJSON.errors ? Object.values(xhr.responseJSON.errors).flat() : [];
                $result.addClass('text-danger').text(errors.length > 0 ? errors.join(' ') : lang.get('js.admin_notification_filter_preview_error'));
            }
        });
    }
}
