import type {CharacterClassPayload} from '../../../../../types/map-payload.d.ts';
import type {SearchFilterOptions} from './filter.ts';
import {SearchFilterSelect} from './filterselect.ts';

export class SearchFilterClasses extends SearchFilterSelect {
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

    protected _getClassNames(): string[] {
        let value = this.getValue();

        let classNames: string[] = [];

        let characterClasses = getState().getMapContext().getStaticCharacterClasses();

        for (let index in value) {
            let classId = parseInt(value[index]);

            let characterClass: CharacterClassPayload | null = null;
            for (let characterClassesIndex in characterClasses) {
                let characterClassSpecializationCandidate = characterClasses[characterClassesIndex];
                if (characterClassSpecializationCandidate.class_id === classId) {
                    characterClass = characterClassSpecializationCandidate;
                    break;
                }
            }

            if (characterClass === null) {
                console.error(`Unable to find character class for ID ${classId}`, characterClasses);
                continue;
            }

            classNames.push(lang.get(characterClass.name))
        }

        return classNames;
    }

    getFilterHeaderText() {
        return lang.get('js.filter_input_select_classes_header')
            .replace(':classes', this._getClassNames().join(', '));
    }
}
