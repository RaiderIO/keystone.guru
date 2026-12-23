import {SearchFilterSelect} from './filterselect.ts';

export class SearchFilterClasses extends SearchFilterSelect {
    constructor(selector, onChange, options = {}) {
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

    /**
     *
     * @returns {*[]}
     * @protected
     */
    _getClassNames() {
        let value = this.getValue();

        let classNames = [];

        let characterClasses = /** @type {{class_id: Number, name: string}[]} */ (getState().getMapContext().getStaticCharacterClasses());

        for (let index in value) {
            let classId = parseInt(value[index]);

            let characterClass = null;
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
