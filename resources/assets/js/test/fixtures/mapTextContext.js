import {readFileSync} from 'node:fs';
import {CLASS_NAMES} from '../../custom/models/maptextmarkup.ts';

const Handlebars = require('handlebars');

export const ICON_URL = 'https://assets.test/';

/**
 * @returns {Object} The part of the map context a text on the map and its editor use
 */
export function createMapTextContext() {
    const dungeonSpells = [{id: 9001, name: 'Shadow Bolt Volley', icon_url: `${ICON_URL}volley.jpg`}, {id: 2825, name: 'Bloodlust', icon_url: `${ICON_URL}bloodlust.jpg`}];
    const mapTextSpells = [
        {id: 2825, name: 'Kampfrausch', english_name: 'Bloodlust', category: 'groupcd', class: 'shaman', icon_url: `${ICON_URL}bloodlust.jpg`},
        {id: 80353, name: 'Time Warp', category: 'groupcd', class: 'mage', icon_url: `${ICON_URL}timewarp.jpg`},
        {id: 118, name: 'Polymorph', category: 'cc', class: 'mage', icon_url: `${ICON_URL}polymorph.jpg`},
    ];

    return {
        findSpellById: (spellId) => dungeonSpells.find(({id}) => id === spellId) ?? null,
        findStaticMapTextSpellById: (spellId) => mapTextSpells.find(({id}) => id === spellId) ?? null,
        getDungeonSpells: () => dungeonSpells,
        getMapIconTypeByKey: (key) => ({icon_url: `${ICON_URL}${key}.png`}),
        getPublicKey: () => 'abc',
        getStaticCharacterClasses: () => Object.keys(CLASS_NAMES).map((key, index) => ({
            id: index + 1, key, name: `classes.${key}`, color: '#3FC7EB', icon_url: `${ICON_URL}${key}.png`,
        })),
        getStaticCharacterClassSpecializations: () => [{
            specialization_id: 62, character_class_id: Object.keys(CLASS_NAMES).indexOf('mage') + 1, name: 'specializations.mage.arcane', icon_url: `${ICON_URL}arcane.png`,
        }],
        getStaticMapTextSpells: () => mapTextSpells,
    };
}

/**
 * Makes the template of the editor available, as the browser bundle does.
 */
export function installMapTextEditorTemplate() {
    globalThis.Handlebars = {
        ...globalThis.Handlebars,
        templates: {
            ...globalThis.Handlebars?.templates,
            map_text_editor_template: Handlebars.compile(readFileSync('resources/assets/js/handlebars/map_text_editor_template.handlebars', 'utf8')),
        },
    };
}
