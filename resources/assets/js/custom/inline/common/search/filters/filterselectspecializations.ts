import type {CharacterClassSpecializationPayload} from '../../../../../types/map-payload.d.ts';
import type {SearchFilterOptions} from './filter.ts';
import {SearchFilterSelect} from './filterselect.ts';

export class SearchFilterSpecializations extends SearchFilterSelect {
    constructor(selector: string, onChange: () => void, options: SearchFilterOptions = {}) {
        super(selector, onChange, options);
    }

    activate() {
        super.activate();

        let self = this;

        // Grouped affixes
        if (!this.passThrough) {
            $(this.selector).off('change').on('change', function () {
                self.onChange();

                refreshSelectPickers();
            });
        }
    }

    protected _getSpecializationNames(): string[] {
        let value = this.getValue();

        let specializationNames: string[] = [];

        let characterClassSpecializations = getState().getMapContext().getStaticCharacterClassSpecializations();

        for (let index in value) {
            let specializationId = parseInt(value[index]);

            let characterClassSpecialization: CharacterClassSpecializationPayload | null = null;
            for (let characterClassSpecializationsIndex in characterClassSpecializations) {
                let characterClassSpecializationCandidate = characterClassSpecializations[characterClassSpecializationsIndex];
                if (characterClassSpecializationCandidate.specialization_id === specializationId) {
                    characterClassSpecialization = characterClassSpecializationCandidate;
                    break;
                }
            }

            if (characterClassSpecialization === null) {
                console.error(`Unable to find character class specialization for ID ${specializationId}`, characterClassSpecializations);
                continue;
            }

            specializationNames.push(lang.get(characterClassSpecialization.name))
        }

        return specializationNames;
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_select_specializations_header')
            .replace(':specializations', this._getSpecializationNames().join(', '));
    }
}
