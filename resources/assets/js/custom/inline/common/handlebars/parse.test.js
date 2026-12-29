import {handlebarsAffixGroupsParse} from './affixgroups.ts';
import {handlebarsGroupSetupParse} from './groupsetup.ts';
import {handlebarsThumbnailCarouselParse} from './thumbnailcarousel.ts';

globalThis.$ = globalThis.jQuery = require('jquery');
globalThis.isUserAdmin = false;
globalThis.csrfToken = 'token';

describe('handlebars parse functions', () => {
    afterEach(() => {
        delete globalThis.Handlebars;
        delete globalThis.bootstrap;
        delete globalThis.thumbnailCarouselImageBaseUrl;
    });

    /**
     * @param {string} name
     * @param {(data: any) => string} template
     */
    function stubTemplate(name, template) {
        const mock = vi.fn(template);
        globalThis.Handlebars = {templates: {[name]: mock}};
        globalThis.bootstrap = {Tooltip: {getOrCreateInstance: vi.fn()}};

        return mock;
    }

    it('handlebarsAffixGroupsParse_givenOneAffixGroup_countsTheSeasonalIndexFromOne', () => {
        const template = stubTemplate('affixgroups_single', () => '<b>icons</b>');

        const result = handlebarsAffixGroupsParse([{seasonal_index: 0, affixes: [{name: 'affixes.tyrannical', image_name: 'tyrannical'}]}]);

        expect(result).toBe('<b>icons</b>');
        expect(template.mock.calls[0][0]).toMatchObject({
            count: 1,
            affixgroups: [{seasonal_index: 1, affixes: [{name: 'affixes.tyrannical', class: 'tyrannical'}]}],
        });
    });

    const COMPLEX = '<p><i class="target_tooltip"></i><span class="affix_list_row_container"><b>icons</b></span></p>';

    it('handlebarsAffixGroupsParse_givenMoreAffixGroups_movesTheIconsToTheTooltip', () => {
        stubTemplate('affixgroups_complex', () => COMPLEX);

        const $result = $(handlebarsAffixGroupsParse([{affixes: []}, {affixes: []}]));

        expect($result.find('.target_tooltip').attr('title')).toBe('<b>icons</b>');
        expect($result.find('.affix_list_row_container')).toHaveLength(0);
    });

    it('handlebarsAffixGroupsParse_givenNoSummary_leavesTheIconsInPlace', () => {
        stubTemplate('affixgroups_complex', () => COMPLEX);

        const $result = $(handlebarsAffixGroupsParse([{affixes: []}, {affixes: []}], false));

        expect($result.find('.target_tooltip')).toHaveLength(0);
        expect($result.find('.affix_list_row_container').html()).toBe('<b>icons</b>');
    });

    it('handlebarsGroupSetupParse_givenMemberWithoutARace_matchesTheOthersByPartySlot', () => {
        const template = stubTemplate('group_setup_template', () => '');

        handlebarsGroupSetupParse({
            faction: {key: 'horde', name: 'Horde'},
            specializations: {0: {key: 'blood', name: 'Blood'}, 2: {key: 'beast_mastery', name: 'Beast Mastery'}},
            classes: {0: {key: 'death_knight', name: 'Death Knight'}, 2: {key: 'hunter', name: 'Hunter'}},
            races: {2: {name: 'Orc'}},
        });

        expect(template.mock.calls[0][0].classes).toEqual([
            {css_class: 'spec_icon_deathknight-blood', title: 'Blood Death Knight'},
            {css_class: 'spec_icon_hunter-beastmastery', title: 'Orc Beast Mastery Hunter'},
        ]);
    });

    it('handlebarsThumbnailCarouselParse_givenNoThumbnails_showsTheDungeon', () => {
        const template = stubTemplate('thumbnail_carousel', () => '');
        globalThis.thumbnailCarouselImageBaseUrl = '/images';

        handlebarsThumbnailCarouselParse({has_thumbnail: false, thumbnails: [], dungeon: {key: 'arcway', expansion: {key: 'legion'}}});

        expect(template).toHaveBeenCalledExactlyOnceWith({items: [{src: '/images/dungeons/legion/arcway_3-2.jpg'}]});
    });
});
