import {InlineCode} from '../../inlinecode.ts';
import {CharacterPicker} from './characterpicker.ts';
import type {CharacterClass, CharacterClassSpecialization, Faction} from '../../../../types/mapping.d.ts';
import type {PartyCharacter} from './characterpicker.ts';

export interface CompositionClass extends CharacterClass {
    specializations: CharacterClassSpecialization[];
}

export interface CompositionRace {
    id: number;
    race_id: number;
    faction_id: number;
    key: string;
    name: string;
    classes: {id: number}[];
}

/** What a party member has of a class, specialization or race; id 0 for none. */
export interface CompositionChoice {
    /** Text when it was submitted with a form that did not validate */
    id: number | string;
}

export interface CompositionDefaults {
    faction: string;
    classes: CompositionChoice[];
    specializations: CompositionChoice[];
    races: CompositionChoice[];
}

interface CompositionItem {
    id: number;
    key: string;
    name: string;
}

export interface CommonGroupCompositionOptions {
    rootSelector: string;
    factionSelector: string;
    undoSelector: string;
    unspecifiedFactionId: number;
    factions: Faction[];
    classDetails: CompositionClass[];
    specializations: CharacterClassSpecialization[];
    races: CompositionRace[];
    /** The user's own characters, empty when they cannot pick one */
    characters: PartyCharacter[];
    defaults: CompositionDefaults | null;
    /** The collapse the form is in, null when it is visible right away */
    collapseSelector: string | null;
}

export class CommonGroupComposition extends InlineCode {
    declare options: CommonGroupCompositionOptions;
    declare $root: JQuery;
    declare _updatingInBulk: boolean;
    declare _oldFaction: string | null;
    declare _oldClasses: CompositionChoice[] | null;
    declare _oldSpecializations: CompositionChoice[] | null;
    declare _oldRaces: CompositionChoice[] | null;
    /** Null for a user without characters */
    declare _characterPicker: CharacterPicker | null;

    activate() {
        super.activate();

        let self = this;
        // A page can hold two route forms
        this.$root = $(this.options.rootSelector);
        this._updatingInBulk = false;
        this._oldFaction = null;
        this._oldClasses = null;
        this._oldSpecializations = null;
        this._oldRaces = null;
        this._characterPicker = null;

        $(this.options.factionSelector).bind('change', function (changeEvent) {
            self._factionChanged();

            self._selectionChanged();
        });

        this.$root.find('.classselect').bind('change', function (changeEvent) {
            self._classChanged(changeEvent);

            self._selectionChanged();
        });

        this.$root.find('.specializationselect').bind('change', function (changeEvent) {
            self._specializationChanged(changeEvent);

            self._selectionChanged();
        });

        this.$root.find('.raceselect').bind('change', function (changeEvent) {
            self._raceChanged(changeEvent);

            self._selectionChanged();
        });

        $(this.options.undoSelector).unbind('click').bind('click', function (e) {
            e.preventDefault();
            self._loadDungeonRouteDefaults();
        });

        this._fillFactions();
        this._fillSpecializations();
        this._fillClasses();
        this._fillRaces();

        if (this.options.characters.length > 0) {
            this._characterPicker = new CharacterPicker(this.$root[0], {
                factionSelector: this.options.factionSelector,
                characters: this.options.characters,
                classDetails: this.options.classDetails,
                races: this.options.races,
                unspecifiedFactionId: this.options.unspecifiedFactionId,
                isClassPartOfRace: this._isClassPartOfRace.bind(this),
            }, this._fillSlot.bind(this));
        }

        if (this.options.defaults !== null) {
            let {faction, classes, specializations, races} = this.options.defaults;
            this.setDefaults(faction, classes, specializations, races);

            // Filling the selects is slow, so a collapsed form waits until it is opened
            if (this.options.collapseSelector === null) {
                this._loadDungeonRouteDefaults();
            } else {
                $(this.options.collapseSelector).on('shown.bs.collapse', this._loadDungeonRouteDefaults.bind(this));
            }
        }
    }

    /**
     * Applies the choices on the form to the select pickers, unless more changes are about to follow.
     *
     * @private
     */
    _selectionChanged() {
        if (this._updatingInBulk) {
            return;
        }

        this._characterPicker?.sync();
        refreshSelectPickers();
    }

    /**
     * Gives a party member the class and race of a character, as if the user chose both by hand. The race brings its
     * faction along. A class and race the form cannot hold together leave the party member as it was.
     *
     * @private
     */
    _fillSlot(slotId: string, character: PartyCharacter | null) {
        if (character !== null && this._isClassPartOfRace(character.character_race_id, character.character_class_id)) {
            this._updatingInBulk = true;
            // Cleared first: the filters of the previous class and race would otherwise apply to the new ones
            this._choose('specializationselect', slotId, 0);
            this._choose('raceselect', slotId, 0);
            this._choose('classselect', slotId, character.character_class_id);
            this._choose('raceselect', slotId, character.character_race_id);
            this._updatingInBulk = false;
        }

        this._selectionChanged();
    }

    /**
     * @private
     */
    _choose(selectClass: string, slotId: string, value: number) {
        const select = this.$root.find(`select.${selectClass}[data-id='${slotId}']`)[0] as HTMLSelectElement;
        select.value = String(value);
        // Native: the change handlers skip most of the filters for an event without an originalEvent
        select.dispatchEvent(new Event('change', {bubbles: true}));
    }

    setDefaults(oldFaction: string, oldClasses: CompositionChoice[], oldSpecializations: CompositionChoice[], oldRaces: CompositionChoice[]) {
        this._oldFaction = oldFaction;
        this._oldClasses = oldClasses;
        this._oldSpecializations = oldSpecializations;
        this._oldRaces = oldRaces;

        this._fillFactions();
        this._fillSpecializations();
        this._fillClasses();
        this._fillRaces();
    }

    /**
     * Finds a faction by its ID.
     * @private
     */
    _findFactionById(id: number): Faction | null {
        let faction = null;

        for (let i = 0; i < this.options.factions.length; i++) {
            if (this.options.factions[i].id === id) {
                faction = this.options.factions[i];
                break;
            }
        }

        return faction;
    }

    /**
     * Finds a race by its ID.
     * @private
     */
    _findRaceById(id: number): CompositionRace | null {
        let race = null;

        for (let i = 0; i < this.options.races.length; i++) {
            if (this.options.races[i].id === id) {
                race = this.options.races[i];
                break;
            }
        }

        return race;
    }

    /**
     * Finds a class by its ID.
     * @private
     */
    _findClassById(id: number): CompositionClass | null {
        let classDetail = null;

        for (let i = 0; i < this.options.classDetails.length; i++) {
            if (this.options.classDetails[i].id === id) {
                classDetail = this.options.classDetails[i];
                break;
            }
        }

        return classDetail;
    }

    /**
     * Finds a spec by its ID.
     * @private
     */
    _findSpecById(id: number): CharacterClassSpecialization | null {
        let spec = null;

        for (let i = 0; i < this.options.specializations.length; i++) {
            if (this.options.specializations[i].id === id) {
                spec = this.options.specializations[i];
                break;
            }
        }

        return spec;
    }

    /**
     * Checks if a class is part of a race.
     * @private
     */
    _isClassPartOfRace(raceId: number, classId: number): boolean {
        let race = this._findRaceById(raceId);

        let result = false;
        for (let i = 0; i < race!.classes.length; i++) {
            let classDetail = race!.classes[i];

            if (classDetail.id === classId) {
                result = true;
                break;
            }
        }

        return result;
    }

    /**
     * Checks if a spec is part of a class or not.
     * @private
     */
    _isSpecPartOfClass(classId: number, specId: number): boolean {
        let classDetail = this._findClassById(classId);

        let result = false;
        for (let i = 0; i < classDetail!.specializations.length; i++) {
            let specialization = classDetail!.specializations[i];

            if (specialization.id === specId) {
                result = true;
                break;
            }
        }

        return result;
    }

    /**
     * Triggered whenever the user has changed the faction.
     *
     * @private
     */
    _factionChanged() {
        // console.log('>> _factionChanged');
        let newFactionId = parseInt($(this.options.factionSelector).val() as string);

        // Keep a list of classselects
        let $classSelects = this.$root.find('select.classselect');

        let self = this;

        // For each race select there is ..
        $.each(this.$root.find('select.raceselect'), function (index, select) {
            let $select = $(select);
            let $classSelect = $($classSelects[index]);
            let currentClassId = parseInt($classSelect.val() as string);

            // Adjust current selections in race if the faction changed, if faction was Alliance with a bunch
            // of Alliance races, faction switched to Horde, put all those selects to -1
            let currentRaceId = parseInt($select.val() as string);
            let currentRace = self._findRaceById(currentRaceId);
            // Check on null in case nothing was selected yet
            if (currentRace !== null && currentRace.faction_id !== newFactionId && newFactionId !== 1) {
                // select the 'Race...' option instead.
                $select.val(0);
            }

            $.each($select.find('option'), function (index, option) {
                // Hide those options that aren't part of the faction
                let $option = $(option);

                let optionRaceId = parseInt($option.attr('value')!);
                // If not the Race... option
                if (optionRaceId > 0 &&
                    // If the race candidate cannot support the selected class..
                    ((currentClassId > 0 && !self._isClassPartOfRace(optionRaceId, currentClassId)) ||
                        // Race does not belong to the new faction, or new faction was unspecified
                        self._findRaceById(optionRaceId)!.faction_id !== newFactionId && newFactionId !== 1)) {
                    $option.hide();
                } else {
                    $option.show();
                }
            });
        });
        // console.log('OK _factionChanged');
    }

    /**
     *
     * @private
     */
    _raceChanged(changeEvent: JQuery.TriggeredEvent) {
        // console.log('>> _raceChanged');
        let self = this;

        // Changed by user
        if (changeEvent.originalEvent) {
            let $raceSelect = $(changeEvent.target);
            let newRaceId = parseInt($raceSelect.val() as string);

            let $classSelect = this.$root.find(`select.classselect[data-id='${$raceSelect.data('id')}']`);

            if (newRaceId > 0) {
                // Check if the current class we've selected is still valid with this new race
                let currentClassId = parseInt($classSelect.val() as string);

                if (currentClassId > 0 && currentClassId !== 0 && !self._isClassPartOfRace(newRaceId, currentClassId)) {
                    // select the 'Class...' option instead.
                    $classSelect.val(0);
                }
            }

            // For each class select there is ..
            $.each($classSelect.find('option'), function (index, value) {
                // Hide those options that aren't part of the race
                let $option = $(value);

                let optionClassId = parseInt($option.attr('value')!);
                // If it's not the first entry (Class...), this class does not belong to the new race
                if (newRaceId > 0 && optionClassId > 0 && !self._isClassPartOfRace(newRaceId, parseInt(String(optionClassId)))) {
                    $option.hide();
                } else {
                    $option.show();
                }
            });

            // Change faction to appropriate faction based on faction of race
            if (newRaceId > 0) {
                let race = self._findRaceById(newRaceId);
                let raceFactionId = race!.faction_id;

                let $faction = $(this.options.factionSelector);
                if (parseInt($faction.val() as string) !== raceFactionId) {
                    // Trigger change event
                    $faction.val(raceFactionId).change();
                }
            }
        }
        // console.log('OK _raceChanged');
    }

    /**
     *
     * @private
     */
    _classChanged(changeEvent: JQuery.TriggeredEvent) {
        // console.log('>> _classChanged');
        // Changed by user
        let $classSelect = $(changeEvent.target);
        let newClassId = parseInt($classSelect.val() as string);

        let $raceSelect = this.$root.find(`select.raceselect[data-id='${$classSelect.data('id')}']`);
        let self = this;

        // For each race select there is ..
        $.each($raceSelect.find('option').filter(function () {
            // Hide the `Class...` option
            return parseInt($(this).val() as string, 10) > 0;
        }), function (index, value) {
            // Hide those options that aren't part of the faction
            let $option = $(value);

            let optionRaceId = parseInt($option.attr('value')!);
            let optionRace = self._findRaceById(optionRaceId);

            let currentFactionId = parseInt($(self.options.factionSelector).val() as string);
            if ((newClassId > 0 && !self._isClassPartOfRace(optionRaceId, newClassId)) ||
                // Hide it if not part of the selected faction, but not if we have selected Unspecified as a faction
                (currentFactionId !== optionRace!.faction_id && currentFactionId !== self.options.unspecifiedFactionId)
            ) {
                $option.hide();
            } else {
                $option.show();
            }
        });

        // Only update specs when updated by user, otherwise this event originated from changing a spec in the first place
        if (changeEvent.originalEvent) {
            let $specSelect = this.$root.find(`select.specializationselect[data-id='${$classSelect.data('id')}']`);

            if (newClassId > 0) {
                // Adjust current selections in spec if the class changed, if spec was set to Enhancement, and the class was changed
                // to something other than shaman, that is no longer a valid selection. Revert spec back to 'Specialization...' instead.
                let currentSpecId = parseInt($specSelect.val() as string);

                // Check on null in case nothing was selected yet
                if (currentSpecId > 0 && newClassId !== 0 && !self._isSpecPartOfClass(newClassId, currentSpecId)) {
                    // select the 'Specialization...' option instead.
                    $specSelect.val(0);
                }
            }

            // For each spec select there is ..
            $.each($specSelect.find('option'), function (index, value) {
                // Hide those options that aren't part of the class
                let $option = $(value);

                let optionSpecId = parseInt($option.attr('value')!);
                // If it's not the first entry (Class...), this class does not belong to the new race
                if (newClassId > 0 && optionSpecId > 0 && !self._isSpecPartOfClass(newClassId, parseInt(String(optionSpecId)))) {
                    $option.hide();
                } else {
                    $option.show();
                }
            });
        }
        // console.log('OK _classChanged');
    }

    /**
     *
     * @private
     */
    _specializationChanged(changeEvent: JQuery.TriggeredEvent) {
        // console.log('>> _specializationChanged');
        let self = this;
        let $specSelect = $(changeEvent.target);
        let newSpecId = parseInt($specSelect.val() as string);

        let $classSelect = this.$root.find(`select.classselect[data-id='${$specSelect.data('id')}']`);
        // For each race select there is ..
        $.each($classSelect.find('option'), function (index, value) {
            // Hide the classes that do not have this spec (all but one)
            let $option = $(value);

            let optionClassId = parseInt($option.attr('value')!);
            // Hide everything but the spec's own class: also the Class... entry, and the empty-value option
            // Tom Select's clear() leaves behind in the <select>
            if (newSpecId > 0 && !(optionClassId > 0 && self._isSpecPartOfClass(optionClassId, newSpecId))) {
                $option.hide();
            } else {
                $option.show();
                // Don't trigger all this when the user has unselected a spec
                if (newSpecId > 0) {
                    // Exception here, a spec only belongs to one class, force the change here.
                    $classSelect.val(optionClassId);
                    $classSelect.change();
                }
            }
        });
        // console.log('OK _specializationChanged');
    }

    /**
     * Fills the factions dropdown with all factions.
     * @private
     */
    _fillFactions() {
        let $factionSelect = $(this.options.factionSelector);

        // Remove existing options
        $factionSelect.find('option').remove();

        this._addIconOptionToSelect($factionSelect, this.options.factions, 'faction_icon_');
    }

    /**
     * Fills the relevant specialization select boxes with all available specializations
     * @private
     */
    _fillSpecializations() {
        let self = this;

        $.each(this.$root.find('select.specializationselect'), function (index, value) {
            let $specializationSelect = $(value);

            // Remove existing options
            $specializationSelect.find('option').remove();
            // Append default option
            $specializationSelect.append(jQuery('<option>', {
                value: '0', // Laravel can then accept values that haven't been set
                text: lang.get('js.specialization_select')
            }));

            self._addIconOptionToSelect($specializationSelect, self.options.specializations, function (item) {
                let classDetails = self._findClassById(item.character_class_id);
                return `spec_icon_${classDetails!.key.replace(/_/g, '').toLowerCase()}-${item.key}`;
            });
        });
    }

    /**
     * Fills the relevant class select boxes with all available classes.
     * @private
     */
    _fillClasses() {
        let self = this;

        $.each(this.$root.find('select.classselect'), function (index, value) {
            let $classSelect = $(value);

            // Remove existing options
            $classSelect.find('option').remove();
            // Append default option
            $classSelect.append(jQuery('<option>', {
                value: '0', // Laravel can then accept values that haven't been set
                text: lang.get('js.class_select')
            }));

            self._addIconOptionToSelect($classSelect, self.options.classDetails, 'class_icon_');
        });
    }

    /**
     * Fills the relevant race select boxes with all available races.
     * @private
     */
    _fillRaces() {
        let self = this;

        $.each(this.$root.find('select.raceselect'), function (index, value) {
            let $raceSelect = $(value);

            // Remove existing options
            $raceSelect.find('option').remove();
            // Append default option
            $raceSelect.append(jQuery('<option>', {
                value: '0', // Laravel can then accept values that haven't been set
                text: lang.get('js.race_select')
            }));

            self._addIconOptionToSelect($raceSelect, self.options.races, function (item) {
                let raceDetails = self._findRaceById(item.id);
                return 'faction_icon_' + self._findFactionById(raceDetails!.faction_id)!.key;
            });
        });
    }

    /**
     * Adds a list of options to a select based on an object collection.
     * @param $select
     * @param dataCollection
     * @private
     */
// _addOptionToSelect($select, dataCollection) {
//
//     // Append the rest of the options
//     for (let i = 0; i < dataCollection.length; i++) {
//         let obj = dataCollection[i];
//
//         let option = jQuery('<option>', {
//             value: obj.id,
//             text: obj.name
//         });
//
//         $select.append($(option));
//     }
// }

    /**
     * Adds a list of icon options to a select based on an object collection.
     * @private
     */
    _addIconOptionToSelect<T extends CompositionItem>($select: JQuery, dataCollection: T[], cssPrefix: string | ((item: T) => string) = '') {
        // Append the rest of the options
        for (let i = 0; i < dataCollection.length; i++) {
            let obj = dataCollection[i];

            let template = Handlebars.templates['composition_icon_option_template'];

            let option = jQuery('<option>', {
                value: obj.id,
                text: lang.get(obj.name)
            });

            let currentCssPrefix = '';
            // Let user decide
            if (typeof cssPrefix === 'function') {
                currentCssPrefix = cssPrefix(obj);
            } else {
                // We make something up
                currentCssPrefix = cssPrefix + obj.key.replace(/_/g, '').toLowerCase();
            }

            let data = {
                name: lang.get(obj.name),
                css_class: currentCssPrefix
            };

            $select.append(
                $(option).attr('data-content', template(data))
            );
        }
    }

    /**
     * Load defaults that were set by a dungeon route.
     * @private
     */
    _loadDungeonRouteDefaults() {
        if (this._oldFaction === null ||
            this._oldRaces === null ||
            this._oldClasses === null ||
            this._oldSpecializations === null) {
            console.error('No defaults found - call setDefaults() first.');
            return;
        }

        this._updatingInBulk = true;

        let $faction = $(this.options.factionSelector);
        $faction.val(this._oldFaction);
        // Have to manually trigger change..
        $faction.trigger('change');

        let $specializationsSelects = this.$root.find('select.specializationselect');
        let $racesSelects = this.$root.find('select.raceselect');
        let $classSelects = this.$root.find('select.classselect');

        // For each class
        for (let i = 0; i < $classSelects.length; i++) {
            let characterClass = this._oldClasses[i];
            let $classSelect = $($classSelects[i]);
            $classSelect.val(characterClass?.id ?? 0);
            // Have to manually trigger change..
            $classSelect.trigger('change');
        }

        // For each specialization - applied after classes so class change events don't override the selection
        for (let i = 0; i < $specializationsSelects.length; i++) {
            let characterSpecialization = this._oldSpecializations[i];
            let $specializationSelect = $($specializationsSelects[i]);
            $specializationSelect.val(characterSpecialization?.id ?? 0);
            // Have to manually trigger change..
            $specializationSelect.trigger('change');
        }

        // For each race
        for (let i = 0; i < $racesSelects.length; i++) {
            let race = this._oldRaces[i];
            let $raceSelect = $($racesSelects[i]);
            $raceSelect.val(race?.id ?? 0);
            // Have to manually trigger change..
            $raceSelect.trigger('change');
        }

        this._updatingInBulk = false;
        this._selectionChanged();
    }
}
