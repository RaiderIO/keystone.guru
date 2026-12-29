import {ajaxRequest} from '../../../ajaxrequest.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface CommonModalMappingVersionOptions {
    saveMappingVersionSelector: string;
    saveMappingVersionSavingSelector: string;
    gameVersionIdSelector: string;
    facadeEnabledSelector: string;
    enemyForcesRequiredSelector: string;
    enemyForcesRequiredTeemingSelector: string;
    enemyForcesShroudedSelector: string;
    enemyForcesShroudedZulGamuxSelector: string;
    timerMaxSecondsSelector: string;
    timerMaxMinutesSelector: string;
    /** With :id in place of the mapping version's id. */
    saveUrl: string;
}

export class CommonModalMappingVersion extends InlineCode {

    declare options: CommonModalMappingVersionOptions;

    activate() {
        // Save settings in the modal
        $(this.options.saveMappingVersionSelector).unbind('click').bind('click', this._saveMappingVersion.bind(this));
    }

    /**
     * @private
     */
    _saveMappingVersion() {
        let self = this;

        ajaxRequest({
            type: 'POST',
            url: self.options.saveUrl.replace(':id', `${getState().getMapContext().getMappingVersion().id}`),
            dataType: 'json',
            data: {
                game_version_id: $(self.options.gameVersionIdSelector).val(),
                facade_enabled: $(self.options.facadeEnabledSelector).is(':checked') ? 1 : 0,
                enemy_forces_required: $(self.options.enemyForcesRequiredSelector).val(),
                enemy_forces_required_teeming: $(self.options.enemyForcesRequiredTeemingSelector).val(),
                enemy_forces_shrouded: $(self.options.enemyForcesShroudedSelector).val(),
                enemy_forces_shrouded_zul_gamux: $(self.options.enemyForcesShroudedZulGamuxSelector).val(),
                timer_max_seconds: $(self.options.timerMaxSecondsSelector).val(),
                timer_max_minutes: $(self.options.timerMaxMinutesSelector).val(),

                _method: 'PATCH'
            },
            loading: {
                hide: self.options.saveMappingVersionSelector,
                show: self.options.saveMappingVersionSavingSelector,
            },
            success: function () {
                showSuccessNotification(lang.get('js.mapping_version_saved'));
            }
        });
    }
}
