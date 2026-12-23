import {c} from '../../../../constants.ts';
import {VanityKeyField} from '../../../../vanitykeyfield.ts';
import {KeyLevelHandler} from '../../dungeonroute/handlers/keylevelhandler.ts';
import {SettingsTab} from './settingstab.ts';

/**
 * @typedef {Object} RouteParty
 * @property {string} faction_id
 * @property {string[]} class
 * @property {string[]} specialization
 * @property {string[]} race
 */

// A page can also hold the create route modal, with the same form and the same ids
const SETTINGS_MODAL_SELECTOR = '#edit_route_settings_modal';

export class SettingsTabRoute extends SettingsTab {

    constructor(options) {
        super(options);

        /** @type {VanityKeyField|null} */
        this.vanityKeyField = null;

        this.partyChangedByUser = false;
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

            // The form only shows the route's party once the advanced options are opened, and loading it triggers changes
            // through jQuery, without an originalEvent. Only a choice of the user may replace the stored party
            $(SETTINGS_MODAL_SELECTOR)
                .on(
                    'change',
                    '#faction_id, select.classselect, select.specializationselect, select.raceselect',
                    (changeEvent) => {
                        if (changeEvent.originalEvent) {
                            this.partyChangedByUser = true;
                        }
                    },
                )
                .on('click', '#reload_button', () => {
                    this.partyChangedByUser = true;
                });

            // Save settings in the modal
            $('#save_route_settings').unbind('click').bind('click', this._saveRouteSettings.bind(this));
        }
    }

    /**
     * @returns {RouteParty}
     * @private
     */
    _readParty() {
        const $modal = $(SETTINGS_MODAL_SELECTOR);
        const values = (/** @type {string} */ selector) => $modal.find(selector).get()
            .map((select) => /** @type {HTMLSelectElement} */ (select).value);

        return {
            faction_id: /** @type {string} */ ($modal.find('#faction_id').val()),
            class: values('select.classselect'),
            specialization: values('select.specializationselect'),
            race: values('select.raceselect'),
        };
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

        /** @type {Object<string, any>} */
        let data = {
            team_id: $('#team_id_select').val(),
            dungeon_route_title: $('#dungeon_route_title').val(),
            dungeon_route_description: c.map.sanitizeText($('#dungeon_route_description').val()),
            dungeon_route_level: $('#dungeon_route_level').val(),
            // teeming: $('#teeming').is(':checked') ? 1 : 0,
            attributes: $('#attributes').val(),
            seasonal_index: $('#seasonal_index').val(),
            dungeon_start_id: $('#dungeon_start_id').val(),
            unlisted: $('#unlisted').is(':checked') ? 1 : 0,
            demo: $('#demo').is(':checked') && isUserAdmin ? 1 : 0,
            route_select_affixes: $('#route_select_affixes').val(),
            _method: 'PATCH',
            // Left out, the server keeps the party the route has
            ...(this.partyChangedByUser ? this._readParty() : {}),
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
