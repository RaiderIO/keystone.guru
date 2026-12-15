// @ts-nocheck
import {AFFIX_FORTIFIED, AFFIX_TYRANNICAL, c, cookieDefaultAttributes} from '../../../constants.js';
import {InlineCode} from '../../inlinecode.js';

/**
 * @typedef {Object} AdminNpcHealthEditOptions
 * @property {string} healthSelector
 * @property {string} scaledHealthSelector
 * @property {string} scaledHealthToBaseHealthApplyBtnSelector
 * @property {string} scaledHealthPercentageSelector
 * @property {string} scaledHealthLevelSelector
 * @property {string} scaledHealthTypeSelector
 * @property {string} healthPercentageSelector
 */

/**
 * @property {AdminNpcHealthEditOptions} options
 */
export class AdminNpchealthEdit extends InlineCode {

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
                onFinish: function (data) {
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
            let scaledHealth = parseInt($(self.options.scaledHealthSelector).val().replaceAll(',', ''));

            if (scaledHealth <= 0) {
                return;
            }

            let percentage = $(self.options.scaledHealthPercentageSelector).val() || 100;

            let affixes = [];
            if (self._isFortified()) {
                affixes.push(AFFIX_FORTIFIED);
            }
            if (self._isTyrannical()) {
                affixes.push(AFFIX_TYRANNICAL);
            }

            $(self.options.healthSelector).val(
                c.map.enemy.calculateBaseHealthForKey(
                    (scaledHealth / percentage) * 100, $scaledHealthLevelInput.val(), affixes
                )
            );
        });
    }

    /**
     * @returns {boolean}
     * @private
     */
    _isFortified() {
        return $(this.options.scaledHealthTypeSelector).val() === 'fortified';
    }

    /**
     * @returns {boolean}
     * @private
     */
    _isTyrannical() {
        return $(this.options.scaledHealthTypeSelector).val() === 'tyrannical';
    }
}
