import {ajaxRequest} from '../../../../ajaxrequest.ts';
import {c} from '../../../../constants.ts';
import {VanityKeyField} from '../../../../vanitykeyfield.ts';
import {KeyLevelHandler} from '../../dungeonroute/handlers/keylevelhandler.ts';
import {SettingsTab} from './settingstab.ts';
import type {MapContextDungeonRoute} from '../../../../mapcontext/mapcontextdungeonroute.ts';

export interface RouteParty {
    faction_id: string;
    class: string[];
    specialization: string[];
    race: string[];
}

interface SavedRouteSettings {
    public_key: string;
    vanity_key: string | null;
    title: string;
    description: string;
}

export interface SettingsTabRouteOptions {
    dungeonroute: {level_min: number, level_max: number};
    levelMin: number;
    levelMax: number;
    teamSelector: string;
    titleSelector: string;
    descriptionSelector: string;
    vanityKeySelector: string;
    levelSelector: string;
    attributesSelector: string;
    seasonalIndexSelector: string;
    dungeonStartSelector: string;
    dungeonDifficultySelector: string;
    demoSelector: string;
    affixesSelector: string;
    factionSelector: string;
    classSelector: string;
    specializationSelector: string;
    raceSelector: string;
    undoPartySelector: string;
    saveSelector: string;
    savingSelector: string;
    saveUrl: string;
}

export class SettingsTabRoute extends SettingsTab {

    declare options: SettingsTabRouteOptions;
    declare vanityKeyField: VanityKeyField | null;
    declare partyChangedByUser: boolean;
    declare teamChangedByUser: boolean;
    declare affixesChangedByUser: boolean;

    constructor(options: SettingsTabRouteOptions) {
        super(options);

        this.options = options;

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

            let vanityKeyInput = document.querySelector(this.options.vanityKeySelector) as HTMLInputElement | null;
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
     * @private
     */
    _readParty(): RouteParty {
        const values = (selector: string) => $(selector).get()
            .map((select) => (select as HTMLSelectElement).value);

        return {
            faction_id: $(this.options.factionSelector).val() as string,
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

        let affixes = $(this.options.affixesSelector).val() as string[] | undefined;
        // jQuery leaves an empty list out, so the server would keep the affixes that were just taken away
        if (this.affixesChangedByUser && affixes?.length === 0) {
            showErrorNotification(lang.get('js.affixes_required'));
            return;
        }

        let attributes = $(this.options.attributesSelector).val() as string[] | undefined;

        let data: Record<string, any> = {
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

        ajaxRequest<SavedRouteSettings>({
            type: 'POST',
            url: this.options.saveUrl,
            dataType: 'json',
            data: data,
            loading: {
                hide: this.options.saveSelector,
                show: this.options.savingSelector,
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

                let mapContext = getState().getMapContext() as MapContextDungeonRoute;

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
                    mapContext.setSeasonalIndex(parseInt($seasonalIndex.val() as string));
                }

                // Only a route of a dungeon that has key levels has the field
                let level = $(this.options.levelSelector).val() as string | undefined;
                if (level !== undefined) {
                    let levelSplit = level.split(';');

                    mapContext.setLevelMin(parseInt(levelSplit[0]));
                    mapContext.setLevelMax(parseInt(levelSplit[1]));
                }
                mapContext.setDescription(json.description);

                $('#killzones_description').html(json.description);
            }
        });
    }

}
