const fs = require('fs');
const path = require('path');
const {
    MAP_OBJECT_GROUP_NAMES,
    MAP_OBJECT_GROUP_USER_MOUSE_POSITION,
    MAP_OBJECT_GROUP_PLAYER_POSITION,
} = require('./constants');

// map.js labels every user-toggleable group in the Show/hide dropdown with
// lang.get(`js.${name}_map_object_group_label`); a missing key renders raw.
const NOT_USER_TOGGLEABLE = [
    MAP_OBJECT_GROUP_USER_MOUSE_POSITION,
    MAP_OBJECT_GROUP_PLAYER_POSITION,
];

const jsTranslations = fs.readFileSync(path.join(__dirname, '../../../../lang/en_US/js.php'), 'utf8');

describe('MAP_OBJECT_GROUP_NAMES visibility dropdown labels', () => {
    const toggleableNames = MAP_OBJECT_GROUP_NAMES.filter((name) => !NOT_USER_TOGGLEABLE.includes(name));

    it('has user-toggleable groups to check', () => {
        expect(toggleableNames.length).toBeGreaterThan(0);
    });

    it.each(toggleableNames)('has an en_US js label for the %s group', (name) => {
        expect(jsTranslations).toContain(`'${name}_map_object_group_label'`);
    });
});
