import {readFileSync} from 'node:fs';
import {resolve} from 'node:path';
import {
    countMapTextIcons, createMapTextContent, getMapTextPlainText, parseMapText, serializeMapText, sliceMapText
} from './maptextmarkup.ts';

const ICON = 'https://assets.test/';
const PIPES = JSON.parse(readFileSync(resolve(process.cwd(), 'tests/Fixtures/map_text_pipes.json'), 'utf8'));
const UNKNOWN_ICON = `${ICON}unknown.png`;

let originalGetState;

beforeAll(() => {
    originalGetState = global.getState;

    const spells = {2825: {icon_url: `${ICON}bloodlust.jpg`}};
    const mapIconTypeKeys = [
        ...['star', 'circle', 'diamond', 'triangle', 'moon', 'square', 'cross', 'skull'].map((name) => `raid_marker_${name}`),
        ...['tank', 'healer', 'dps'].map((name) => `role_${name}`),
    ];
    const mapContext = {
        findSpellById: (spellId) => spells[spellId] ?? null,
        findStaticMapTextSpellById: (spellId) => spellId === 53480 ? {icon_url: `${ICON}sacrifice.jpg`} : null,
        getMapIconTypeByKey: (key) => ({icon_url: mapIconTypeKeys.includes(key) ? `${ICON}${key}.png` : UNKNOWN_ICON}),
        getStaticCharacterClasses: () => [{key: 'mage', icon_url: `${ICON}mage.png`}, {key: 'death_knight', icon_url: `${ICON}deathknight.png`}],
        getStaticCharacterClassSpecializations: () => [{specialization_id: 250, icon_url: `${ICON}blood.png`}],
    };
    global.getState = () => ({getMapContext: () => mapContext});
});

afterAll(() => {
    global.getState = originalGetState;
});

/** @returns {Array} Per node: its text, [text, colour] for a colour run, or {icon, alt} for an icon */
function describeNodes(parent) {
    return [...parent.childNodes].map((node) => {
        if (node instanceof Text) {
            return node.data;
        }
        if (node instanceof HTMLImageElement) {
            return {icon: node.src, alt: node.alt};
        }

        return [describeNodes(node), node.style.color];
    });
}

describe('createMapTextContent', () => {
    it.each([
        ['no markup', 'Wait here\nthen go', ['Wait here\nthen go']],
        ['nothing', '', []],
        ['a colour run', 'a |cffff3030red|r b', ['a ', [['red'], 'rgb(255, 48, 48)'], ' b']],
        ['a colour run in upper case digits', '|cFFFF3030red|r', [[['red'], 'rgb(255, 48, 48)']]],
        ['a colour run without an end', '|cff00ff00go', [[['go'], 'rgb(0, 255, 0)']]],
        ['a colour run in a colour run', '|cffff0000a|cff0000ffb|rc', [[['a'], 'rgb(255, 0, 0)'], [['b'], 'rgb(0, 0, 255)'], 'c']],
        ['an icon in a colour run', '|cffff0000a{tank}|r', [[['a', {icon: `${ICON}role_tank.png`, alt: '{tank}'}], 'rgb(255, 0, 0)']]],
        ['an escaped pipe', 'left || right', ['left | right']],
        ['an escaped pipe before a colour', '||cffff3030', ['|cffff3030']],
    ])('createMapTextContent_given_%s_returnsItsNodes', (name, text, expected) => {
        expect(describeNodes(createMapTextContent(text))).toEqual(expected);
    });

    it.each([
        ['{spell:2825}', 'bloodlust.jpg'],
        ['{spell:2825:16}', 'bloodlust.jpg'],
        ['{SPELL:2825}', 'bloodlust.jpg'],
        ['{spell:53480}', 'sacrifice.jpg'],
        ['{spec:250}', 'blood.png'],
        ['{rt1}', 'raid_marker_star.png'],
        ['{rt8}', 'raid_marker_skull.png'],
        ['{Skull}', 'raid_marker_skull.png'],
        ['{x}', 'raid_marker_cross.png'],
        ['{healer}', 'role_healer.png'],
        ['{Mage}', 'mage.png'],
        ['{Death Knight}', 'deathknight.png'],
    ])('createMapTextContent_givenTheTag_%s_returnsItsIcon', (tag, icon) => {
        expect(describeNodes(createMapTextContent(tag))).toEqual([{icon: `${ICON}${icon}`, alt: tag}]);
    });

    it.each([
        '{spell:1}', '{spell:abc}', '{spell:}', '{spell}', '{spell:28251234567}', '{spec:1}', '{spec}', '{icon:134400}', '{rt0}', '{rt9}',
        '{tank:1}', '{Mage:2}', '{foo}', '{constructor}', '{__proto__}', '{:}', '{}', '{tank', 'tank}', '{a{b}',
        '|cff12', '|cffzz0000red', '|r', '|', '|T1:2|t', '|Hspell:1|h', '|cffff303', '<img src=x onerror="alert(1)">', '&lt;b&gt;',
    ])('createMapTextContent_givenBrokenOrUnknownMarkup_%s_keepsItReadable', (text) => {
        // Act
        const content = createMapTextContent(`a ${text} b`);

        // Assert
        expect(content.textContent).toBe(`a ${text} b`);
        expect(content.children).toHaveLength(0);
    });

    // The same table as in MapTextExporterTest.php
    it.each(PIPES)('createMapTextContent_givenPipes_$name_showsTheSameAsItsExport', ({text, mdt, shown}) => {
        expect(createMapTextContent(text).textContent).toBe(shown);
        expect(createMapTextContent(mdt).textContent).toBe(shown);
    });

    it('createMapTextContent_givenMoreIconsThanTheMaximum_leavesTheRestAsWritten', () => {
        // Act
        const content = createMapTextContent('{foo}'.repeat(5) + '{tank}'.repeat(103));

        // Assert
        expect(content.querySelectorAll('img')).toHaveLength(100);
        expect(content.textContent).toBe('{foo}'.repeat(5) + '{tank}'.repeat(3));
    });

    it('createMapTextContent_givenHtmlAroundMarkup_createsOnlyRunsAndIcons', () => {
        // Act
        const content = createMapTextContent('<b>|cffff0000<script>alert(1)</script>{tank}<img src=x>|r{spell:"><svg onload=alert(1)>}');

        // Assert
        expect([...content.querySelectorAll('*')].map((element) => element.tagName)).toEqual(['SPAN', 'IMG']);
        expect(content.textContent).toBe('<b><script>alert(1)</script><img src=x>{spell:"><svg onload=alert(1)>}');
    });

    it('createMapTextContent_givenAnIconThatDoesNotLoad_showsTheTagInstead', () => {
        // Arrange
        const label = document.createElement('div');
        label.append(createMapTextContent('go {healer}'));

        // Act
        label.querySelector('img').dispatchEvent(new Event('error'));

        // Assert
        expect(label.textContent).toBe('go {healer}');
        expect(createMapTextContent('{healer}').textContent).toBe('{healer}');
    });

    it('createMapTextContent_givenALongTextOfOpenMarkup_takesNoTimeToSpeakOf', () => {
        // Arrange
        const text = '{|c||{'.repeat(20000);

        // Act
        const start = performance.now();
        const content = createMapTextContent(text);

        // Assert
        expect(performance.now() - start).toBeLessThan(2000);
        expect(content.textContent.length).toBeGreaterThan(0);
    });
});

describe('serializeMapText', () => {
    it.each([
        ['no markup', 'Wait here\nthen go'],
        ['nothing', ''],
        ['colour runs next to each other', 'a |cffff3030red|r|cff00ff00green|r b'],
        ['an icon in a colour run', '|cffff0000a {spell:2825}|r{tank}'],
        ['an unknown tag', '{foo} {icon:134400} {spell:1}'],
        ['an escaped pipe', 'left || right |cffff0000||cff|r'],
    ])('serializeMapText_given_%s_returnsTheMarkupItWasParsedFrom', (name, markup) => {
        expect(serializeMapText(parseMapText(markup))).toBe(markup);
    });

    it.each(PIPES)('serializeMapText_givenPipes_$name_showsTheSame', ({text, shown}) => {
        expect(getMapTextPlainText(parseMapText(serializeMapText(parseMapText(text))))).toBe(shown);
    });

    it('serializeMapText_givenTextThatReadsAsMarkup_escapesIt', () => {
        // Arrange
        const runs = [{text: '|cffff0000red|r', color: null}];

        // Act
        const markup = serializeMapText(runs);

        // Assert
        expect(markup).toBe('||cffff0000red||r');
        expect(parseMapText(markup)).toEqual(runs);
    });

    it('serializeMapText_givenRunsOfTheSameColor_writesOneRun', () => {
        expect(serializeMapText([{text: 'a', color: '#ff0000'}, {text: '', color: null}, {text: 'b', color: '#ff0000'}, {text: 'c', color: null}]))
            .toBe('|cffff0000ab|rc');
    });
});

describe('sliceMapText', () => {
    it.each([
        ['within a run', 2, 3, [{text: 'c', color: '#ff0000'}]],
        ['across runs', 1, 5, [{text: 'b', color: null}, {text: 'cd', color: '#ff0000'}, {text: 'e', color: null}]],
        ['to the end', 3, undefined, [{text: 'd', color: '#ff0000'}, {text: 'ef', color: null}]],
        ['nothing', 2, 2, []],
    ])('sliceMapText_givenARange_%s_returnsThatPart', (name, start, end, expected) => {
        expect(sliceMapText(parseMapText('ab|cffff0000cd|ref'), start, end)).toEqual(expected);
    });
});

describe('countMapTextIcons', () => {
    it('countMapTextIcons_givenKnownAndUnknownTags_countsTheKnownOnes', () => {
        expect(countMapTextIcons(parseMapText('{tank}|cffff0000{Mage}|r{foo}{spell:1}'))).toBe(2);
    });
});
