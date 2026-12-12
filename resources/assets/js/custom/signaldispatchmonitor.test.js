const {SignalDispatchMonitor} = require('./signaldispatchmonitor.js');
const {Signalable} = require('./signalable.js');

class KillZone extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        CHANGED: 'killzone:changed',
    });
}

class Enemy extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        SELECTED: 'enemy:selected',
    });
}

class EnemyListener {
}

describe('SignalDispatchMonitor', () => {
    let originalMonitor;

    beforeEach(() => {
        originalMonitor = globalThis.signalDispatchMonitor;
    });

    afterEach(() => {
        globalThis.signalDispatchMonitor = originalMonitor;
    });

    test('signal_givenSameInstanceReentersItsOwnEvent_returnsLoopWarning', () => {
        // Arrange
        globalThis.signalDispatchMonitor = new SignalDispatchMonitor(true);
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {
        });
        const killZone = new KillZone();
        let calls = 0;
        killZone.register('killzone:changed', {}, () => {
            calls++;
            if (calls === 1) {
                killZone.signal('killzone:changed');
            }
        });

        // Act
        killZone.signal('killzone:changed');

        // Assert
        expect(calls).toBe(2);
        expect(warn).toHaveBeenCalledTimes(1);
        expect(warn.mock.calls[0][0]).toBe('Signal loop: KillZone.killzone:changed → KillZone.killzone:changed');
    });

    test('signal_givenOtherInstanceSignalsTheSameEvent_returnsNoLoopWarning', () => {
        // Arrange
        globalThis.signalDispatchMonitor = new SignalDispatchMonitor(true);
        const warn = vi.spyOn(console, 'warn').mockImplementation(() => {
        });
        const first = new KillZone();
        const second = new KillZone();
        const calls = [];
        first.register('killzone:changed', {}, () => {
            calls.push('first');
            second.signal('killzone:changed');
        });
        second.register('killzone:changed', {}, () => calls.push('second'));

        // Act
        first.signal('killzone:changed');

        // Assert
        expect(calls).toEqual(['first', 'second']);
        expect(warn).not.toHaveBeenCalled();
    });

    test('signal_givenChainDeeperThanTheCap_returnsDispatchStoppedAtTheCap', () => {
        // Arrange
        globalThis.signalDispatchMonitor = new SignalDispatchMonitor(false);
        const error = vi.spyOn(console, 'error').mockImplementation(() => {
        });
        const killZone = new KillZone();
        const limit = SignalDispatchMonitor.MAX_DEPTH + 50;
        let calls = 0;
        killZone.register('killzone:changed', {}, () => {
            calls++;
            if (calls < limit) {
                killZone.signal('killzone:changed');
            }
        });

        // Act
        killZone.signal('killzone:changed');

        // Assert
        expect(calls).toBe(SignalDispatchMonitor.MAX_DEPTH);
        expect(error).toHaveBeenCalledTimes(1);
    });

    test('signal_givenListenerThrows_returnsDepthReleasedForTheNextDispatch', () => {
        // Arrange
        const monitor = new SignalDispatchMonitor(false);
        globalThis.signalDispatchMonitor = monitor;
        const killZone = new KillZone();
        killZone.register('killzone:changed', {}, () => {
            throw new Error('listener failed');
        });

        // Act
        expect(() => killZone.signal('killzone:changed')).toThrow('listener failed');

        // Assert
        expect(monitor._depth).toBe(0);
    });

    test('stopTrace_givenNestedDispatches_returnsTreeOfDispatchesAndListeners', () => {
        // Arrange
        const monitor = new SignalDispatchMonitor(false);
        globalThis.signalDispatchMonitor = monitor;
        const outer = new KillZone();
        const inner = new Enemy();
        inner.register('enemy:selected', new EnemyListener(), () => {
        });
        inner.register('enemy:selected', {}, () => {
        });
        outer.register('killzone:changed', new EnemyListener(), () => inner.signal('enemy:selected'));
        monitor.startTrace();

        // Act
        outer.signal('killzone:changed');
        inner.signal('enemy:selected');
        const roots = monitor.stopTrace();

        // Assert
        expect(roots).toMatchObject([
            {
                name: 'killzone:changed',
                emitter: 'KillZone',
                listenerCount: 1,
                listeners: [
                    {
                        listener: 'EnemyListener',
                        dispatches: [
                            {
                                name: 'enemy:selected',
                                emitter: 'Enemy',
                                listenerCount: 2,
                                listeners: [
                                    {listener: 'EnemyListener', dispatches: []},
                                    {listener: 'Object', dispatches: []},
                                ],
                            },
                        ],
                    },
                ],
            },
            {name: 'enemy:selected', emitter: 'Enemy', listenerCount: 2},
        ]);
        expect(roots).toHaveLength(2);
        expect(roots[0].total).toBeGreaterThanOrEqual(roots[0].listeners[0].total);
    });

    test('signal_givenTraceStoppedInsideAListener_returnsRemainingListenersCalled', () => {
        // Arrange
        const monitor = new SignalDispatchMonitor(false);
        globalThis.signalDispatchMonitor = monitor;
        const killZone = new KillZone();
        const calls = [];
        killZone.register('killzone:changed', {}, () => {
            calls.push('first');
            monitor.stopTrace();
        });
        killZone.register('killzone:changed', {}, () => calls.push('second'));
        monitor.startTrace();

        // Act
        const act = () => killZone.signal('killzone:changed');

        // Assert
        expect(act).not.toThrow();
        expect(calls).toEqual(['first', 'second']);
        expect(monitor._depth).toBe(0);
    });

    test('stopTrace_givenStoppedInsideNestedListeners_returnsOpenDispatchesClosed', () => {
        // Arrange
        const monitor = new SignalDispatchMonitor(false);
        globalThis.signalDispatchMonitor = monitor;
        const outer = new KillZone();
        const inner = new Enemy();
        let roots = null;
        inner.register('enemy:selected', {}, () => {
            const start = performance.now();
            while (performance.now() - start < 2) {
                // Busy-wait so the open dispatches have a measurable duration
            }
            roots = monitor.stopTrace();
        });
        outer.register('killzone:changed', {}, () => inner.signal('enemy:selected'));
        monitor.startTrace();

        // Act
        outer.signal('killzone:changed');

        // Assert
        const innerNode = roots[0].listeners[0].dispatches[0];
        expect(roots[0].total).toBeGreaterThan(0);
        expect(roots[0].listeners[0].total).toBeGreaterThan(0);
        expect(innerNode.total).toBeGreaterThan(0);
        expect(innerNode.listeners[0].total).toBeGreaterThan(0);
        expect(Object.keys(innerNode.listeners[0])).toEqual(['listener', 'total', 'self', 'dispatches']);
    });

    test('stopTrace_givenTracingWasNeverStarted_returnsNoDispatches', () => {
        // Arrange
        const monitor = new SignalDispatchMonitor(false);
        globalThis.signalDispatchMonitor = monitor;
        const killZone = new KillZone();
        let calls = 0;
        killZone.register('killzone:changed', {}, () => calls++);

        // Act
        killZone.signal('killzone:changed');
        const roots = monitor.stopTrace();

        // Assert
        expect(calls).toBe(1);
        expect(roots).toEqual([]);
    });

    test('summarize_givenRecordedChains_returnsCallCountsAndDeepestChain', () => {
        // Arrange
        const monitor = new SignalDispatchMonitor(false);
        globalThis.signalDispatchMonitor = monitor;
        const outer = new KillZone();
        const inner = new Enemy();
        inner.register('enemy:selected', {}, () => {
        });
        outer.register('killzone:changed', {}, () => {
            inner.signal('enemy:selected');
            inner.signal('enemy:selected');
        });
        monitor.startTrace();
        outer.signal('killzone:changed');
        const roots = monitor.stopTrace();

        // Act
        const summary = monitor.summarize(roots);

        // Assert
        expect(summary.dispatches).toBe(3);
        expect(summary.callCounts.map(row => [row.event, row.calls])).toEqual([
            ['Enemy.enemy:selected', 2],
            ['KillZone.killzone:changed', 1],
        ]);
        expect(summary.deepestChains).toMatchObject([
            {root: 'KillZone.killzone:changed', depth: 2, dispatches: 3, path: 'KillZone.killzone:changed → Enemy.enemy:selected'},
        ]);
    });
});
