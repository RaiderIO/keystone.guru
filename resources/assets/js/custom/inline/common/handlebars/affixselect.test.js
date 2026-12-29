import {CommonHandlebarsAffixGroupsSelect} from './affixgroupsselect.ts';
import {CommonHandlebarsAffixWeekSelect} from './affixweekselect.ts';

globalThis.$ = globalThis.jQuery = require('jquery');
globalThis.isUserAdmin = false;
globalThis.csrfToken = 'token';

describe('affix selects', () => {
    beforeEach(() => {
        const icons = ({affixes}) => affixes.map(affix => affix.class).join(',');
        globalThis.Handlebars = {
            templates: {
                affixgroup_select_option_template: icons,
                weekly_affix_group_select_option_template: data => `${data.week}: ${icons(data)}`,
            },
        };
        globalThis.refreshSelectPickers = vi.fn();
    });

    afterEach(() => {
        delete globalThis.Handlebars;
        delete globalThis.refreshSelectPickers;
        document.body.innerHTML = '';
    });

    function optionContents() {
        return [...document.querySelectorAll('#affixes option')].map(option => option.getAttribute('data-content'));
    }

    it('affixGroupsSelect_givenAffixGroups_putsTheIconsOnTheirOptions', () => {
        document.body.innerHTML = '<select id="affixes"><option value="8"></option><option value="9"></option></select>';

        new CommonHandlebarsAffixGroupsSelect('id', 'common/handlebars/affixgroupsselect', {
            selectSelector: '#affixes',
            affixGroups: [{id: 9, affixes: [{image_name: 'tyrannical', name: 'Tyrannical'}]}],
        }).activate();

        expect(optionContents()).toEqual([null, 'tyrannical']);
        expect(document.querySelectorAll('#affixes option:disabled')).toHaveLength(0);
        expect(refreshSelectPickers).toHaveBeenCalledOnce();
    });

    it('affixGroupsSelect_givenReadonlySelect_disablesTheOptions', () => {
        document.body.innerHTML = '<select id="affixes" readonly><option value="8"></option><option value="9"></option></select>';

        new CommonHandlebarsAffixGroupsSelect('id', 'common/handlebars/affixgroupsselect', {
            selectSelector: '#affixes',
            affixGroups: [],
        }).activate();

        expect(document.querySelectorAll('#affixes option:disabled')).toHaveLength(2);
    });

    it('affixWeekSelect_givenWeeks_putsTheDateAndTheIconsOnTheirOptions', () => {
        document.body.innerHTML = '<select id="affixes"><option value="1"></option><option value="2"></option></select>';

        new CommonHandlebarsAffixWeekSelect('id', 'common/handlebars/affixweekselect', {
            selectSelector: '#affixes',
            weeklyAffixGroups: [{week: 2, date: '2026-03-04T12:00:00', affixGroup: {affixes: [{image_name: 'fortified', name: 'Fortified'}]}}],
        }).activate();

        expect(optionContents()).toEqual([null, '2: fortified']);
        expect(document.querySelector('#affixes option[value="2"]').getAttribute('data-date')).toContain('26');
    });
});
