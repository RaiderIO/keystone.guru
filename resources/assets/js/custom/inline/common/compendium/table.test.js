import {CommonCompendiumTable} from './table.ts';

globalThis.$ = globalThis.jQuery = require('jquery');
globalThis.isUserAdmin = false;
globalThis.csrfToken = 'token';

describe('CommonCompendiumTable', () => {
    /** @type {import('vitest').Mock} */
    let dataTable;
    /** @type {import('vitest').Mock} */
    let reload;
    /** @type {import('vitest').Mock} */
    let npcTemplate;
    /** @type {import('vitest').Mock} */
    let spellTemplate;

    beforeEach(() => {
        reload = vi.fn();
        dataTable = vi.fn(() => ({ajax: {reload}}));
        npcTemplate = vi.fn(({name}) => `[${name}]`);
        spellTemplate = vi.fn(({name}) => `[${name}]`);
        $.fn.DataTable = dataTable;
        globalThis.Handlebars = {templates: {npc: npcTemplate, spell_template: spellTemplate}};
        document.body.innerHTML = '<select id="dungeon"><option value="season-1"></option></select><table id="table"></table>';
    });

    afterEach(() => {
        delete $.fn.DataTable;
        delete globalThis.Handlebars;
        document.body.innerHTML = '';
    });

    /**
     * @param {'npc'|'spell'} type
     */
    function activate(type) {
        const inlineCode = new CommonCompendiumTable('id', 'common/compendium/table', {
            type,
            tableSelector: '#table',
            dungeonSelector: '#dungeon',
            dungeonId: 12,
            dungeonSlugsById: {12: 'altar-of-fangs'},
            searchUrl: '/ajax/search',
            dungeonBaseUrl: '/compendium/dungeon',
            npcShowBaseUrl: '/compendium/npc',
            spellShowBaseUrl: '/compendium/spell',
            assetsBaseUrl: 'https://assets.test',
            bossIconUrl: '/skull.png',
            bossClassificationIds: [3],
        });
        inlineCode.activate();

        return dataTable.mock.calls[0][0];
    }

    it('activate_givenNpcs_searchesInTheDungeonOfTheUrl', () => {
        const options = activate('npc');
        const data = {};

        options.ajax.data(data);

        expect(data).toEqual({dungeon_id: 12});
    });

    it('activate_givenNpcs_leavesOutSpellsHiddenOnTheMap', () => {
        const options = activate('npc');

        const result = options.columns[2].render([
            {id: 1, name: 'spells.shown', hidden_on_map: false},
            {id: 2, name: 'spells.hidden', hidden_on_map: true},
        ]);

        expect(result).toBe('[spells.shown]');
    });

    it('activate_givenBossNpc_rendersItAsABoss', () => {
        const options = activate('npc');

        options.columns[0].render('Big Boss', 'display', {id: 5, name: 'Big Boss', enemy_portrait_url: 'boss.png', classification_id: 3});

        expect(npcTemplate).toHaveBeenCalledExactlyOnceWith(expect.objectContaining({
            compendium_url: '/compendium/npc/5-big-boss',
            portrait_url: 'https://assets.test/boss.png',
            is_boss: true,
            npc_tooltip: null,
        }));
    });

    it('activate_givenSpells_listsTheirNpcs', () => {
        const options = activate('spell');

        const result = options.columns[2].render([{id: 5, name: 'npcs.add', classification_id: 1}]);

        expect(options.columns[2].data).toBe('npcs');
        expect(result).toBe('[npcs.add]');
        expect(npcTemplate.mock.calls[0][0].is_boss).toBe(false);
    });

    it('activate_givenSelectionWithoutAPage_reloadsTheTable', () => {
        activate('spell');

        $('#dungeon').val('season-1').trigger('change');

        expect(reload).toHaveBeenCalledOnce();
    });
});
