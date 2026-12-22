import {c} from '../constants.ts';
import {AdminEnemy} from './adminenemy.ts';

// The mapping editor's enemy tooltip, rendered from the real map_enemy_tooltip_template the way AdminEnemy#bindTooltip()
// fills it.
const fs = require('fs');
const path = require('path');
const Handlebars = require('handlebars');

const template = Handlebars.compile(
    fs.readFileSync(path.join(__dirname, '../../handlebars/map_enemy_tooltip_template.handlebars'), 'utf8')
);

describe('map_enemy_tooltip_template worth score', () => {
    test('render_givenAWorthScore_showsItsRow', () => {
        // Arrange
        const data = {
            npc_name: 'Bribed Guard',
            healths: [],
            worth_score_label: 'Worth score (+7-11)',
            worth_score: '<span class="fw-bold text-success">+3.1</span> &middot; 80% killed',
        };

        // Act
        const html = template(data);

        // Assert
        expect(html).toContain('Worth score (+7-11)');
        expect(html).toContain('<span class="fw-bold text-success">+3.1</span> &middot; 80% killed');
    });

    test('render_givenNoWorthScore_leavesTheRowOut', () => {
        // Arrange
        const data = {npc_name: 'Bribed Guard', healths: [], worth_score_label: 'Worth score (+7-11)', worth_score: null};

        // Act
        const html = template(data);

        // Assert
        expect(html).toContain('Bribed Guard');
        expect(html).not.toContain('Worth score (+7-11)');
    });
});

describe('AdminEnemy.bindTooltip', () => {
    let previousHandlebars;
    let previousGetState;
    let previousLang;

    beforeEach(() => {
        previousHandlebars = globalThis.Handlebars;
        previousGetState = globalThis.getState;
        previousLang = globalThis.lang;
    });

    afterEach(() => {
        globalThis.Handlebars = previousHandlebars;
        globalThis.getState = previousGetState;
        globalThis.lang = previousLang;
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
    });

    test('bindTooltip_givenAnNpcWithThousandsOfHealth_showsTheSizeOfThatHealth', () => {
        // Arrange
        const tooltipTemplate = vi.fn(() => '');
        globalThis.Handlebars = {templates: {map_enemy_tooltip_template: tooltipTemplate}};
        globalThis.lang = {get: (key) => key};
        vi.stubGlobal('isUserAdmin', true);
        vi.stubGlobal('csrfToken', '');
        globalThis.getState = () => ({
            isMapAdmin: () => true,
            getMapZoomLevel: () => 2,
            getMapContext: () => ({
                getNpcHealth: () => 6000,
                getNpcsMinHealth: () => 1000,
                getNpcsMaxHealth: () => 11000,
                getNpcWorthScore: () => null,
            }),
        });
        vi.spyOn(c.map.enemy, 'minSize').mockReturnValue(10);
        vi.spyOn(c.map.enemy, 'maxSize').mockReturnValue(30);
        const enemy = Object.assign(Object.create(AdminEnemy.prototype), {
            npc: {id: 1, name: 'npcs.1.name', npc_healths: []},
            map: {mapObjectGroupManager: {getEnemyMapObjectGroup: () => ({isCanvasRendered: () => false})}},
            layer: {bindTooltip: vi.fn(), unbindTooltip: vi.fn()},
            enemy_forces: 0,
            enemy_forces_override: null,
            enemy_pack_id: null,
            enemy_patrol_id: null,
            visual: null,
        });

        // Act
        enemy.bindTooltip();

        // Assert
        expect(tooltipTemplate.mock.calls[0][0].size).toBe(20);
    });
});
