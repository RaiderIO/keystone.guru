import {cookieDefaultAttributes} from '../../../constants.ts';
import {copyToClipboard, getKillZoneMapObjectGroup} from '../../../util.ts';
import {InlineCode} from '../../inlinecode.ts';

export interface SimulateOptions {
    keyLevelSelector: string;
    keyLevelMin: number;
    keyLevelMax: number;
}

interface SimulateData {
    key_level: ReturnType<JQuery['val']>;
    affix: ReturnType<JQuery['val']>;
    raid_buffs_mask: number;
    hp_percent: ReturnType<JQuery['val']>;
    ranged_pull_compensation_yards: ReturnType<JQuery['val']>;
    use_mounts: number;
}

export class CommonDungeonRouteSimulate extends InlineCode {

    declare options: SimulateOptions;
    declare _initialized: boolean;

    activate() {
        super.activate();

        this._initialized = false;

        // Copy to clipboard functionality
        $('.copy_simulationcraft_string_to_clipboard').unbind('click').bind('click', function () {
            let $exportResult = $('#simulationcraft_export_result');
            copyToClipboard($exportResult.val()!, $exportResult);
        });

        $('#simulate_get_string').unbind('click').bind('click', this._fetchSimulationCraftString.bind(this));
        $('#simulate_modal').on('show.bs.modal', this._simulateModalOpened.bind(this));

        // Whenever something changes in the screen, save the settings so that on page refresh we still remember it
        for (let key in this._getData()) {
            $(`#simulate_${key}`).on('change', this._saveSettings.bind(this));
        }
        this._loadSettings();
    }

    /**
     * @private
     */
    _getData(): SimulateData {
        let raidBuffs = $('#simulate_raid_buffs').val() as string[];
        let raidBuffsMask = 0;
        for (let i = 0; i < raidBuffs.length; i++) {
            raidBuffsMask += parseInt(raidBuffs[i]);
        }

        return {
            key_level: $(this.options.keyLevelSelector).val(),
            affix: $('#simulate_affix').val(),
            raid_buffs_mask: raidBuffsMask,
            hp_percent: $('#simulate_hp_percent').val(),
            ranged_pull_compensation_yards: $('#simulate_ranged_pull_compensation_yards').val(),
            use_mounts: $('#simulate_use_mounts').is(':checked') ? 1 : 0,
        };
    }

    /**
     * @private
     */
    _loadSettings() {
        let settingsString = Cookies.get('simulate_modal_settings');
        if (typeof settingsString === 'string') {
            let settings = JSON.parse(settingsString);
            for (let key in settings) {
                // Restore everything to how it was
                let $input = $(`#simulate_${key}`);
                // Hidden inputs should not be modified

                if (!$input.is(':hidden')) {
                    if ($input.is(':checkbox')) {
                        if (parseInt(settings[key]) === 1) {
                            $input.attr('checked', 'checked');
                        } else {
                            $input.removeAttr('checked');
                        }
                    } else {
                        $input.val(settings[key]);
                    }
                }
            }
        }
    }

    /**
     * @private
     */
    _refreshBloodlustPerPullsPullList() {

        // If not filled yet, fill the bloodlust per pull selector
        let $bloodlustPerPullSelect = $('#simulate_bloodlust_per_pull');
        let previouslySelectedPulls = $bloodlustPerPullSelect.val() as string[];

        // Remove existing options
        $bloodlustPerPullSelect.find('option').remove();
        let selectedPulls = [];
        let pullIds = [];

        let bloodlustySpellIds = getState().getMapContext().getStaticBloodlustySpellIds();
        let killZoneMapObjectGroup = getKillZoneMapObjectGroup();
        let sortedKillZones = _.sortBy(_.values(killZoneMapObjectGroup!.objects), 'index');

        for (let i = 0; i < sortedKillZones.length; i++) {
            let killZone = sortedKillZones[i];

            let $option = jQuery('<option>', {
                value: killZone.id,
                text: lang.get(`js.simulate_pull`, {'index': killZone.index})
            });

            $bloodlustPerPullSelect.append($option);
            pullIds.push(`${killZone.id}`);

            // Determine if this pull activated Bloodlust~ spells
            for (let index in killZone.spellIds) {
                let spellId = killZone.spellIds[index];

                if (bloodlustySpellIds.includes(spellId)) {
                    selectedPulls.push(killZone.id);
                    break;
                }
            }
        }

        let stillExistingSelectedPulls = previouslySelectedPulls.filter((pullId) => pullIds.includes(pullId));
        $bloodlustPerPullSelect.val(stillExistingSelectedPulls.length > 0 ? stillExistingSelectedPulls : selectedPulls);

        refreshSelectPickers();
    }

    /**
     * @private
     */
    _saveSettings() {
        Cookies.set('simulate_modal_settings', JSON.stringify(this._getData()), cookieDefaultAttributes);
    }

    /**
     * @private
     */
    _simulateModalOpened() {
        this._refreshBloodlustPerPullsPullList();

        if (this._initialized) {
            return;
        }

        $(this.options.keyLevelSelector)
            .rangeSlider({
                grid: true,
                grid_snap: true,
                type: 'single',
                min: this.options.keyLevelMin,
                max: this.options.keyLevelMax
            });

        $('#simulate_hp_percent')
            .rangeSlider({
                grid: true,
                grid_snap: true,
                type: 'single',
                min: 0,
                max: 100
            });

        $('#simulate_ranged_pull_compensation_yards')
            .rangeSlider({
                grid: true,
                grid_snap: true,
                type: 'single',
                min: 0,
                max: 50
            });

        this._initialized = true;
    }

    /**
     * @private
     */
    _fetchSimulationCraftString() {
        guardedAjaxClick('#simulate_get_string', {
            type: 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}/simulate`,
            dataType: 'json',
            data: $.extend({
                // This value is different per route - we don't want to save it to cookies nor have it be restored from cookies
                simulate_bloodlust_per_pull: $('#simulate_bloodlust_per_pull').val()
            }, this._getData()),
            beforeSend: function () {
                $('.simulationcraft_export_loader_container').show();
                $('.simulationcraft_export_result_container').hide();
            },
            success: function (json) {
                $('#simulationcraft_export_result').val(json.string);
            },
            complete: function () {
                $('.simulationcraft_export_loader_container').hide();
                $('.simulationcraft_export_result_container').show();
            }
        });
    }
}
