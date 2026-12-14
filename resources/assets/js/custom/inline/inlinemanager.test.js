// ---------------------------------------------------------------------------
// These files are concatenated into a bundle in the browser, so they reference
// collaborators as bare globals. InlineManager instantiates the class its registry
// maps a bladePath to; in the browser that registry is INLINE_CODE_CLASSES from
// inlineregistry.js. To exercise InlineManager in isolation:
//
//   1. Require inlinecode.js first; its guarded export makes InlineCode available,
//      and we also put it on globalThis so inlinemanager.js can reference it as a
//      bare global (as it does in the browser bundle).
//   2. Require inlinemanager.js; its guarded export makes InlineManager available.
//   3. Pass each manager a registry of minimal stub classes.
// ---------------------------------------------------------------------------

const {InlineCode}    = require('./inlinecode');
globalThis.InlineCode = InlineCode;

const {InlineManager} = require('./inlinemanager');

class SomePage extends InlineCode {}
class ParentPage extends InlineCode {}
class ChildPage extends InlineCode {}
class DungeonrouteTable extends InlineCode {}
class ProfileView extends InlineCode {}
class SourcePage extends InlineCode {}
class FirstChild extends InlineCode {}
class SecondChild extends InlineCode {}

const registry = Object.freeze({
    'some/page': SomePage,
    'parent/page': ParentPage,
    'child/page': ChildPage,
    'dungeonroute/table': DungeonrouteTable,
    'profile/view': ProfileView,
    'source/page': SourcePage,
    'first/child': FirstChild,
    'second/child': SecondChild,
});

beforeEach(() => {
    vi.spyOn(console, 'log').mockImplementation(() => {});
    vi.spyOn(console, 'warn').mockImplementation(() => {});
    vi.spyOn(console, 'error').mockImplementation(() => {});
});

afterEach(() => {
    vi.restoreAllMocks();
});

// ---------------------------------------------------------------------------

describe('InlineManager.init', () => {
    it('init_givenValidBladePath_returnsInlineCodeInstance', () => {
        const manager = new InlineManager(registry);

        const options = {foo: 'bar'};

        const result = manager.init('id1', 'some/page', options);

        expect(result).toBeInstanceOf(SomePage);
        expect(result.id).toBe('id1');
        expect(result.bladePath).toBe('some/page');
        expect(result.options).toBe(options);
        expect(result.isActivated()).toBe(false);
    });

    it('init_givenPathDependency_registersDependencyMapping', () => {
        const manager = new InlineManager(registry);

        manager.init('id-parent', 'parent/page', {});
        manager.init('id-child', 'child/page', {dependencies: ['parent/page']});

        // Verify that the dependency mapping was recorded: parent/page -> [child/page]
        expect(manager._dependencies['parent/page']).toContain('child/page');
    });

    it('init_givenUnregisteredBladePath_throws', () => {
        const manager = new InlineManager(registry);

        expect(() => manager.init('id1', 'unknown/page', {}))
            .toThrow('No inline code class registered for unknown/page');
        expect(manager.getInlineCodeById('id1')).toBeUndefined();
    });

    it('init_givenBladePathNamingAnInheritedProperty_throws', () => {
        const manager = new InlineManager(registry);

        expect(() => manager.init('id1', 'constructor', {}))
            .toThrow('No inline code class registered for constructor');
    });

    it('init_givenNoRegistryArgument_usesInlineCodeClassesGlobal', () => {
        globalThis.INLINE_CODE_CLASSES = {'global/page': SomePage};
        try {
            const manager = new InlineManager();

            expect(manager._registry).toBe(globalThis.INLINE_CODE_CLASSES);
            expect(manager.init('id1', 'global/page', {})).toBeInstanceOf(SomePage);
        } finally {
            delete globalThis.INLINE_CODE_CLASSES;
        }
    });
});

// ---------------------------------------------------------------------------

describe('InlineManager.getInlineCode', () => {
    it('getInlineCode_givenBladePath_returnsSingleInstance', () => {
        const manager = new InlineManager(registry);
        manager.init('id1', 'some/page', {});

        const result = manager.getInlineCode('some/page');

        expect(result).toBeInstanceOf(InlineCode);
        expect(Array.isArray(result)).toBe(false);
        expect(result.id).toBe('id1');
    });

    it('getInlineCode_givenBladePathWithMultipleInstances_returnsArray', () => {
        const manager = new InlineManager(registry);
        manager.init('id1', 'some/page', {});
        manager.init('id-other', 'parent/page', {});
        manager.init('id2', 'some/page', {});

        const result = manager.getInlineCode('some/page');

        expect(Array.isArray(result)).toBe(true);
        expect(result.map((code) => code.id)).toEqual(['id1', 'id2']);
    });

    it('getInlineCode_givenUnknownBladePath_returnsEmptyArray', () => {
        const manager = new InlineManager(registry);
        manager.init('id1', 'some/page', {});

        const result = manager.getInlineCode('unknown/path');

        expect(result).toEqual([]);
    });
});

// ---------------------------------------------------------------------------

describe('InlineManager.getInlineCodeById', () => {
    it('getInlineCodeById_givenKnownId_returnsInstance', () => {
        const manager = new InlineManager(registry);
        manager.init('abc123', 'some/page', {});

        const result = manager.getInlineCodeById('abc123');

        expect(result).toBeInstanceOf(InlineCode);
        expect(result.id).toBe('abc123');
    });

    it('getInlineCodeById_givenUnknownId_returnsUndefined', () => {
        const manager = new InlineManager(registry);

        const result = manager.getInlineCodeById('nonexistent');

        expect(result).toBeUndefined();
    });
});

// ---------------------------------------------------------------------------

describe('InlineManager.activate', () => {
    it('activate_givenNoDependencies_activatesCode', () => {
        const manager = new InlineManager(registry);
        manager.init('id1', 'some/page', {});

        manager.activate('id1');

        expect(manager.getInlineCodeById('id1').isActivated()).toBe(true);
    });

    it('activate_givenUnknownId_doesNotThrow', () => {
        const manager = new InlineManager(registry);

        expect(() => manager.activate('nonexistent')).not.toThrow();
        expect(console.error).toHaveBeenCalledWith('Inline code for nonexistent not found!');
    });

    it('activate_givenPathDependencyNotYetActivated_doesNotActivateChild', () => {
        const manager = new InlineManager(registry);
        manager.init('id-parent', 'parent/page', {});
        manager.init('id-child', 'child/page', {dependencies: ['parent/page']});

        // Attempt to activate child before the parent is activated
        manager.activate('id-child');

        expect(manager.getInlineCodeById('id-child').isActivated()).toBe(false);
    });

    it('activate_givenPathDependencyActivated_cascadesActivationToChild', () => {
        // Regression test: before the fix in inlinemanager.js, the cascade passed
        // the child's bladePath to activate() instead of its UUID ID, causing
        // getInlineCodeById(bladePath) to return undefined and the child to never activate.
        const manager = new InlineManager(registry);
        manager.init('id-table', 'dungeonroute/table', {});
        manager.init('id-view', 'profile/view', {dependencies: ['dungeonroute/table']});

        manager.activate('id-table');

        expect(manager.getInlineCodeById('id-table').isActivated()).toBe(true);
        expect(manager.getInlineCodeById('id-view').isActivated()).toBe(true);
    });

    it('activate_givenIdDependencyNotYetActivated_doesNotActivateChild', () => {
        const manager = new InlineManager(registry);
        manager.init('id-parent', 'parent/page', {});
        manager.init('id-child', 'child/page', {dependenciesById: ['id-parent']});

        // Attempt to activate child before its ID dependency is met
        manager.activate('id-child');

        expect(manager.getInlineCodeById('id-child').isActivated()).toBe(false);
    });

    it('activate_givenIdDependencyActivated_cascadesActivationToChildById', () => {
        const manager = new InlineManager(registry);
        manager.init('id-parent', 'parent/page', {});
        manager.init('id-child', 'child/page', {dependenciesById: ['id-parent']});

        manager.activate('id-parent');

        expect(manager.getInlineCodeById('id-parent').isActivated()).toBe(true);
        expect(manager.getInlineCodeById('id-child').isActivated()).toBe(true);
    });

    it('activate_givenOnlyOneOfTwoPathDependenciesActivated_waitsForTheOther', () => {
        const manager = new InlineManager(registry);
        manager.init('id-parent', 'parent/page', {});
        manager.init('id-source', 'source/page', {});
        manager.init('id-child', 'child/page', {dependencies: ['parent/page', 'source/page']});

        manager.activate('id-parent');
        const activatedAfterFirstDependency = manager.getInlineCodeById('id-child').isActivated();
        manager.activate('id-source');

        expect(activatedAfterFirstDependency).toBe(false);
        expect(manager.getInlineCodeById('id-child').isActivated()).toBe(true);
    });

    it('activate_givenOnlyOneOfTwoIdDependenciesActivated_waitsForTheOther', () => {
        const manager = new InlineManager(registry);
        manager.init('id-parent', 'parent/page', {});
        manager.init('id-source', 'source/page', {});
        manager.init('id-child', 'child/page', {dependenciesById: ['id-parent', 'id-source']});

        manager.activate('id-parent');
        const activatedAfterFirstDependency = manager.getInlineCodeById('id-child').isActivated();
        manager.activate('id-source');

        expect(activatedAfterFirstDependency).toBe(false);
        expect(manager.getInlineCodeById('id-child').isActivated()).toBe(true);
    });

    it('activate_givenMultipleChildrenWaitingOnSameParent_activatesAllChildren', () => {
        const manager = new InlineManager(registry);
        manager.init('id-source', 'source/page', {});
        manager.init('id-first',  'first/child',  {dependencies: ['source/page']});
        manager.init('id-second', 'second/child', {dependencies: ['source/page']});

        manager.activate('id-source');

        expect(manager.getInlineCodeById('id-source').isActivated()).toBe(true);
        expect(manager.getInlineCodeById('id-first').isActivated()).toBe(true);
        expect(manager.getInlineCodeById('id-second').isActivated()).toBe(true);
    });
});
