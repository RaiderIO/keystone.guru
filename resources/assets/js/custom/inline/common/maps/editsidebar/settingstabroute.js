import {c} from '../../../../constants.ts';
import {VanityKeyField} from '../../../../vanitykeyfield.ts';
import {KeyLevelHandler} from '../../dungeonroute/handlers/keylevelhandler.ts';
import {SettingsTab} from './settingstab.ts';

export class SettingsTabRoute extends SettingsTab {

    constructor(options) {
        super(options);

        /** @type {VanityKeyField|null} */
        this.vanityKeyField = null;
    }

    activate() {

        if (this.options.hasOwnProperty('dungeonroute') && this.options.dungeonroute !== null) {
            // Level
            (new KeyLevelHandler(this.options.levelMin, this.options.levelMax)
                .apply('#dungeon_route_level', {
                    from: this.options.dungeonroute.level_min,
                    to: this.options.dungeonroute.level_max,
                }));

            let vanityKeyInput = /** @type {HTMLInputElement|null} */ (document.getElementById('dungeon_route_vanity_key'));
            if (vanityKeyInput !== null) {
                this.vanityKeyField = new VanityKeyField(vanityKeyInput);
                this.vanityKeyField.bind();
            }

            // Save settings in the modal
            $('#save_route_settings').unbind('click').bind('click', this._saveRouteSettings.bind(this));
        }
    }

    /**
     *
     * @private
     */
    _saveRouteSettings() {
        if (this.vanityKeyField !== null && !this.vanityKeyField.validate()) {
            this.vanityKeyField.input.focus();
            return;
        }

        let data = {
            team_id: $('#team_id_select').val(),
            dungeon_route_title: $('#dungeon_route_title').val(),
            dungeon_route_description: c.map.sanitizeText($('#dungeon_route_description').val()),
            dungeon_route_level: $('#dungeon_route_level').val(),
            // teeming: $('#teeming').is(':checked') ? 1 : 0,
            attributes: $('#attributes').val(),
            faction_id: $('#faction_id').val(),
            seasonal_index: $('#seasonal_index').val(),
            class:
                $('.classselect select').map(function () {
                    return $(this).val();
                }).get()
            ,
            specialization:
                $('.specializationselect select').map(function () {
                    return $(this).val();
                }).get()
            ,
            race:
                $('.raceselect select').map(function () {
                    return $(this).val();
                }).get()
            ,
            dungeon_start_id: $('#dungeon_start_id').val(),
            unlisted: $('#unlisted').is(':checked') ? 1 : 0,
            demo: $('#demo').is(':checked') && isUserAdmin ? 1 : 0,
            route_select_affixes: $('#route_select_affixes').val(),
            _method: 'PATCH'
        };

        // The field is only rendered for whoever may set a custom URL; sending it empty otherwise would clear it
        let $vanityKey = $('#dungeon_route_vanity_key');
        if ($vanityKey.length > 0) {
            data.dungeon_route_vanity_key = $vanityKey.val();
        }

        $.ajax({
            type: 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}`,
            dataType: 'json',
            data: data,
            beforeSend: function () {
                $('#save_route_settings').hide();
                $('#save_route_settings_saving').show();
            },
            success: function (json) {
                showSuccessNotification(lang.get('js.settings_saved'));

                // Every server-rendered link on this page still carries the old route key, so continue on the new URL
                if ($vanityKey.length > 0) {
                    let newPath = VanityKeyField.replaceRouteKeyInPath(
                        window.location.pathname,
                        [json.public_key, $vanityKey.prop('defaultValue')],
                        json.vanity_key ?? json.public_key,
                    );

                    if (newPath !== null) {
                        window.location.assign(newPath + window.location.search + window.location.hash);
                        return;
                    }
                }

                let $title = $('#route_title');
                if ($title.length > 0) {
                    $title.text(json.title);
                }

                let mapContext = /** @type {MapContextDungeonRoute} */ (getState().getMapContext());

                let $seasonalIndex = $('#seasonal_index');
                if ($seasonalIndex.length > 0) {
                    mapContext.setSeasonalIndex(parseInt(/** @type {string} */ ($seasonalIndex.val())));
                }
                let $teeming = $('#teeming');
                if ($teeming.length > 0) {
                    mapContext.setTeeming($teeming.is(':checked'));
                }

                let levelSplit = /** @type {string} */ ($('#dungeon_route_level').val()).split(';');

                mapContext.setLevelMin(parseInt(levelSplit[0]));
                mapContext.setLevelMax(parseInt(levelSplit[1]));
                mapContext.setDescription(json.description);

                $('#killzones_description').html(json.description);
            },
            complete: function () {
                $('#save_route_settings').show();
                $('#save_route_settings_saving').hide();
            }
        });
    }

}
