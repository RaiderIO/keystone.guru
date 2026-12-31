import {ajaxRequest} from '../../../../ajaxrequest.ts';
import {InlineCode} from '../../../inlinecode.ts';

export interface AdminToolsNotificationsListOptions {
    audienceSelector: string;
    filterAudience: string;
    filtersSelector: string;
    previewButtonSelector: string;
    previewResultSelector: string;
    previewUrl: string;
}

export class AdminToolsNotificationsList extends InlineCode {
    declare options: AdminToolsNotificationsListOptions;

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

        let data: Record<string, string> = {};
        $(this.options.filtersSelector).find(':input[name]').each(function () {
            let $input = $(this);
            // An empty field is left out rather than sent as `name=`, so it reads as "no filter"
            if ($input.is(':checkbox') ? $input.is(':checked') : $input.val() !== '') {
                data[$input.attr('name')!] = $input.val() as string;
            }
        });

        ajaxRequest<{count: number}>({
            type: 'GET',
            url: this.options.previewUrl,
            dataType: 'json',
            data: data,
            success: function (json) {
                $result.removeClass('text-danger').text(lang.get('js.admin_notification_filter_preview_count', {count: json.count}));
            },
            notifyError: false,
            error: function (xhr) {
                let errors = xhr.responseJSON && xhr.responseJSON.errors ? Object.values(xhr.responseJSON.errors).flat() : [];
                $result.addClass('text-danger').text(errors.length > 0 ? errors.join(' ') : lang.get('js.admin_notification_filter_preview_error'));
            }
        });
    }
}
