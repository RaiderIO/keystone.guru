import {AFFIX_FORTIFIED, AFFIX_TYRANNICAL, c, cookieDefaultAttributes} from '../../../constants.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface AdminNpcHealthEditOptions {
    healthSelector: string;
    scaledHealthSelector: string;
    scaledHealthToBaseHealthApplyBtnSelector: string;
    scaledHealthPercentageSelector: string;
    scaledHealthLevelSelector: string;
    scaledHealthTypeSelector: string;
    healthPercentageSelector: string;
}

export class AdminNpcHealthEdit extends InlineCode {
    declare options: AdminNpcHealthEditOptions;

    activate() {
        let self = this;

        let $scaledHealthLevelInput = $(this.options.scaledHealthLevelSelector)
            .val(Cookies.get('npc_edit_key_level', '15'))
            .rangeSlider({
                grid: true,
                grid_snap: true,
                type: 'single',
                min: 1,
                max: 40,
                onFinish: function (data: object) {
                    Cookies.set('npc_edit_key_level', $scaledHealthLevelInput.val(), cookieDefaultAttributes);
                }
            });

        $(this.options.healthPercentageSelector)
            .rangeSlider({
                grid: true,
                grid_snap: true,
                type: 'single',
                min: 1,
                max: 100
            });

        // Restore previously set fortified/tyrannical values
        $(this.options.scaledHealthTypeSelector)
            .val(Cookies.get('npc_edit_scaled_type', 'none'))
            .on('change', function () {
                Cookies.set('npc_edit_scaled_type', $(this).val(), cookieDefaultAttributes);
            });

        $(this.options.scaledHealthToBaseHealthApplyBtnSelector).on('click', function () {
            let scaledHealth = parseInt(($(self.options.scaledHealthSelector).val() as string).replaceAll(',', ''));

            if (scaledHealth <= 0) {
                return;
            }

            let percentage = $(self.options.scaledHealthPercentageSelector).val() as number || 100;

            let affixes: string[] = [];
            if (self._isFortified()) {
                affixes.push(AFFIX_FORTIFIED);
            }
            if (self._isTyrannical()) {
                affixes.push(AFFIX_TYRANNICAL);
            }

            $(self.options.healthSelector).val(
                c.map.enemy.calculateBaseHealthForKey(
                    (scaledHealth / percentage) * 100, $scaledHealthLevelInput.val() as number, affixes
                )
            );
        });
    }

    /**
     * @private
     */
    _isFortified(): boolean {
        return $(this.options.scaledHealthTypeSelector).val() === 'fortified';
    }

    /**
     * @private
     */
    _isTyrannical(): boolean {
        return $(this.options.scaledHealthTypeSelector).val() === 'tyrannical';
    }
}
