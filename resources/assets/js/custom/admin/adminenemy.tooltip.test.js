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
