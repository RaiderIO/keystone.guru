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

/**
 * @typedef {Object} SettingsTabRouteOptions
 * @property {{level_min: number, level_max: number}} dungeonroute
 * @property {number} levelMin
 * @property {number} levelMax
 * @property {string} teamSelector
 * @property {string} titleSelector
 * @property {string} descriptionSelector
 * @property {string} vanityKeySelector
 * @property {string} levelSelector
 * @property {string} attributesSelector
 * @property {string} seasonalIndexSelector
 * @property {string} dungeonStartSelector
 * @property {string} dungeonDifficultySelector
 * @property {string} demoSelector
 * @property {string} affixesSelector
 * @property {string} factionSelector
 * @property {string} classSelector
 * @property {string} specializationSelector
 * @property {string} raceSelector
 * @property {string} undoPartySelector
 * @property {string} saveSelector
 * @property {string} savingSelector
 */

export class SettingsTabRoute extends SettingsTab {

    /**
     * @param {SettingsTabRouteOptions} options
     */
    constructor(options) {
        super(options);

        /** @type {SettingsTabRouteOptions} */
        this.options = options;

        /** @type {VanityKeyField|null} */
        this.vanityKeyField = null;

        this.partyChangedByUser = false;
        this.teamChangedByUser = false;
        this.affixesChangedByUser = false;
    }

    activate() {

        if (this.options.hasOwnProperty('dungeonroute') && this.options.dungeonroute !== null) {
            // Level
            (new KeyLevelHandler(this.options.levelMin, this.options.levelMax)
                .apply(this.options.levelSelector, {
                    from: this.options.dungeonroute.level_min,
                    to: this.options.dungeonroute.level_max,
                }));

            let vanityKeyInput = /** @type {HTMLInputElement|null} */ (document.querySelector(this.options.vanityKeySelector));
            if (vanityKeyInput !== null) {
                this.vanityKeyField = new VanityKeyField(vanityKeyInput);
                this.vanityKeyField.bind();
            }

            // The form only shows the route's party once the advanced options are opened, and loading it triggers changes
            // through jQuery, without an originalEvent. Only a choice of the user may replace the stored party
            $([
                this.options.factionSelector,
                this.options.classSelector,
                this.options.specializationSelector,
                this.options.raceSelector,
            ].join(', ')).on('change', (changeEvent) => {
                if (changeEvent.originalEvent) {
                    this.partyChangedByUser = true;
                }
            });
            $(this.options.undoPartySelector).on('click', () => {
                this.partyChangedByUser = true;
            });

            // The select shows no team when the route is on a team of somebody else, which is not a choice to take it off
            $(this.options.teamSelector).on('change', (changeEvent) => {
                if (changeEvent.originalEvent) {
                    this.teamChangedByUser = true;
                }
            });

            $(`${this.options.affixesSelector}_list_custom`).on('click', '.affix_list_row', () => {
                this.affixesChangedByUser = true;
            });

            // Save settings in the modal
            $(this.options.saveSelector).unbind('click').bind('click', this._saveRouteSettings.bind(this));
        }
    }

    /**
     * @returns {RouteParty}
     * @private
     */
    _readParty() {
        const values = (/** @type {string} */ selector) => $(selector).get()
            .map((select) => /** @type {HTMLSelectElement} */ (select).value);

        return {
            faction_id: /** @type {string} */ ($(this.options.factionSelector).val()),
            class: values(this.options.classSelector),
            specialization: values(this.options.specializationSelector),
            race: values(this.options.raceSelector),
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

        let affixes = /** @type {string[]|undefined} */ ($(this.options.affixesSelector).val());
        // jQuery leaves an empty list out, so the server would keep the affixes that were just taken away
        if (this.affixesChangedByUser && affixes?.length === 0) {
            showErrorNotification(lang.get('js.affixes_required'));
            return;
        }

        let attributes = /** @type {string[]|undefined} */ ($(this.options.attributesSelector).val());

        /** @type {Object<string, any>} */
        let data = {
            dungeon_route_title: $(this.options.titleSelector).val(),
            dungeon_route_description: c.map.sanitizeText($(this.options.descriptionSelector).val()),
            dungeon_route_level: $(this.options.levelSelector).val(),
            // jQuery leaves an empty list out, which keeps the stored attributes; no attribute has id 0
            attributes: attributes?.length === 0 ? ['0'] : attributes,
            seasonal_index: $(this.options.seasonalIndexSelector).val(),
            dungeon_start_id: $(this.options.dungeonStartSelector).val(),
            // Empty while the route has no difficulty and none is chosen
            dungeon_difficulty: $(this.options.dungeonDifficultySelector).val() || undefined,
            unlisted: 0,
            demo: $(this.options.demoSelector).is(':checked') && isUserAdmin ? 1 : 0,
            route_select_affixes: affixes,
            _method: 'PATCH',
            // Left out, the server keeps the team the route is on
            ...(this.teamChangedByUser ? {team_id: $(this.options.teamSelector).val()} : {}),
            // Left out, the server keeps the party the route has
            ...(this.partyChangedByUser ? this._readParty() : {}),
        };

        // The field is only rendered for whoever may set a custom URL; sending it empty otherwise would clear it
        let $vanityKey = $(this.options.vanityKeySelector);
        if ($vanityKey.length > 0) {
            data.dungeon_route_vanity_key = $vanityKey.val();
        }

        // A select that is not rendered, or that has no options, has no value. jQuery sends that as an empty string, which
        // clears the setting
        data = Object.fromEntries(Object.entries(data).filter(([, value]) => value !== undefined && value !== null));

        $.ajax({
            type: 'POST',
            url: `/ajax/${getState().getMapContext().getPublicKey()}`,
            dataType: 'json',
            data: data,
            beforeSend: () => {
                $(this.options.saveSelector).hide();
                $(this.options.savingSelector).show();
            },
            success: (json) => {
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

                let mapContext = /** @type {MapContextDungeonRoute} */ (getState().getMapContext());

                // The enemies and required NPCs on the map are those of the difficulty the page was loaded with
                if (data.dungeon_difficulty !== undefined && parseInt(data.dungeon_difficulty) !== mapContext.getDungeonDifficulty()) {
                    window.location.reload();
                    return;
                }

                let $title = $('#route_title');
                if ($title.length > 0) {
                    $title.text(json.title);
                }

                let $seasonalIndex = $(this.options.seasonalIndexSelector);
                if ($seasonalIndex.length > 0) {
                    mapContext.setSeasonalIndex(parseInt(/** @type {string} */ ($seasonalIndex.val())));
                }

                // Only a route of a dungeon that has key levels has the field
                let level = /** @type {string|undefined} */ ($(this.options.levelSelector).val());
                if (level !== undefined) {
                    let levelSplit = level.split(';');

                    mapContext.setLevelMin(parseInt(levelSplit[0]));
                    mapContext.setLevelMax(parseInt(levelSplit[1]));
                }
                mapContext.setDescription(json.description);

                $('#killzones_description').html(json.description);
            },
            complete: () => {
                $(this.options.saveSelector).show();
                $(this.options.savingSelector).hide();
            }
        });
    }

}
