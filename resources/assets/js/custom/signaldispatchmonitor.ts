import type {Signalable} from './signalable.ts';

/** A dispatched signal; `start` is dropped once it ended */
export interface TraceNode {
    name: string;
    emitter: string;
    listenerCount: number;
    start?: number;
    total: number;
    self: number;
    listeners: TraceListener[];
}

/** A listener that ran during a dispatch; `start`, `parent` and `node` are dropped once it ended */
export interface TraceListener {
    listener: string;
    start?: number;
    total: number;
    self: number;
    dispatches: TraceNode[];
    parent?: TraceListener | null;
    node?: TraceNode;
}

interface EventRow {
    event: string;
    calls: number;
    totalMs: number;
    selfMs: number;
    maxMs: number;
    maxListeners: number;
}

interface ListenerRow {
    listener: string;
    calls: number;
    totalMs: number;
    selfMs: number;
}

interface ChainRow {
    root: string;
    totalMs: number;
    depth: number;
    dispatches: number;
    path: string;
}

export interface TraceSummary {
    dispatches: number;
    slowestEvents: EventRow[];
    callCounts: EventRow[];
    slowestListeners: ListenerRow[];
    deepestChains: ChainRow[];
    widestChains: ChainRow[];
}

/**
 * Watches Signalable dispatches: caps the dispatch depth, warns about loops in debug mode and records
 * a trace of every dispatch chain while tracing is on.
 *
 * Signalable.signal() calls enter() before and exit() after delivering a signal to its listeners, and
 * listenerStart()/listenerEnd() around each listener while a trace is recording.
 */
export class SignalDispatchMonitor {
    /** Deep enough for any legitimate chain, shallow enough to stop well before the call stack overflows. */
    static MAX_DEPTH = 100;
    static SUMMARY_ROWS = 15;
    static SUMMARY_CHAINS = 5;

    declare _depth: number;
    declare _debug: boolean;
    declare _tracing: boolean;
    declare _instrumented: boolean;
    declare _stack: {emitter: Signalable, name: string}[];
    declare _reportedLoops: Set<string>;
    declare _depthCapReported: boolean;
    declare _roots: TraceNode[];
    declare _currentListener: TraceListener | null;
    declare _traceStart: number;

    /**
     * @param debug Keep the dispatch stack and warn when an emitter re-enters its own event.
     */
    constructor(debug: boolean = false) {
        this._depth = 0;
        this._debug = debug;
        this._tracing = false;
        this._instrumented = debug;

        this._stack = [];
        this._reportedLoops = new Set();
        this._depthCapReported = false;

        this._roots = [];
        /** The listener entry currently running, while tracing */
        this._currentListener = null;
        this._traceStart = 0;
    }

    setDebug(debug: boolean) {
        this._debug = debug;
        this._instrumented = this._debug || this._tracing;
    }

    isTracing(): boolean {
        return this._tracing;
    }

    /**
     * Called before a signal is delivered to its listeners.
     *
     * @returns False to stop the dispatch, the trace node while tracing, null otherwise
     */
    enter(emitter: Signalable, name: string, listenerCount: number): TraceNode | null | false {
        if (this._depth >= SignalDispatchMonitor.MAX_DEPTH) {
            this._reportDepthCap(emitter, name);
            return false;
        }
        this._depth++;

        if (!this._instrumented) {
            return null;
        }

        return this._enterInstrumented(emitter, name, listenerCount);
    }

    /**
     * Called after a signal was delivered to its listeners, also when a listener threw.
     *
     * @param node What enter() returned
     */
    exit(node: TraceNode | null) {
        this._depth--;

        if (!this._instrumented) {
            return;
        }

        this._stack.pop();

        if (node !== null) {
            this._exitTraceNode(node);
        }
    }

    /**
     * @param node The trace node enter() returned
     */
    listenerStart(node: TraceNode, listener: object) {
        let entry: TraceListener = {
            listener: SignalDispatchMonitor._className(listener),
            start: performance.now(),
            total: 0,
            self: 0,
            dispatches: [],
            parent: this._currentListener,
            node: node,
        };
        node.listeners.push(entry);
        this._currentListener = entry;
    }

    /**
     * Ends the listener the last listenerStart() began.
     */
    listenerEnd() {
        let entry = this._currentListener;
        if (entry === null) {
            return;
        }
        this._currentListener = entry.parent!;
        SignalDispatchMonitor._closeListenerEntry(entry, performance.now());
    }

    /**
     * Starts recording every dispatch chain until stop() is called.
     */
    startTrace() {
        this._roots = [];
        this._currentListener = null;
        this._tracing = true;
        this._instrumented = true;
        this._traceStart = performance.now();
        performance.mark('signalTrace:start');
    }

    /**
     * Stops recording and returns the recorded trees.
     */
    stopTrace(): TraceNode[] {
        this._tracing = false;
        this._instrumented = this._debug;
        if (!this._debug) {
            this._stack = [];
        }
        let end = performance.now();
        performance.mark('signalTrace:stop');
        performance.measure('signalTrace', {start: this._traceStart, end: end});

        // Stopped from inside a listener: close the dispatches still running at the moment of stopping
        let entry: TraceListener | null = this._currentListener;
        while (entry !== null) {
            let parent: TraceListener | null = entry.parent!;
            let node = entry.node!;
            SignalDispatchMonitor._closeListenerEntry(entry, end);
            this._exitTraceNode(node, end);
            entry = parent;
        }

        let roots = this._roots;
        this._roots = [];
        this._currentListener = null;

        return roots;
    }

    /**
     * @param roots What stopTrace() returned
     */
    summarize(roots: TraceNode[]): TraceSummary {
        let events = new Map<string, EventRow>();
        let listeners = new Map<string, ListenerRow>();
        let dispatches = 0;

        let visit = function (node: TraceNode) {
            dispatches++;
            let key = `${node.emitter}.${node.name}`;
            let event = events.get(key) ?? {event: key, calls: 0, totalMs: 0, selfMs: 0, maxMs: 0, maxListeners: 0};
            event.calls++;
            event.totalMs += node.total;
            event.selfMs += node.self;
            event.maxMs = Math.max(event.maxMs, node.total);
            event.maxListeners = Math.max(event.maxListeners, node.listenerCount);
            events.set(key, event);

            for (let i = 0; i < node.listeners.length; i++) {
                let entry = node.listeners[i];
                let listenerKey = `${key} → ${entry.listener}`;
                let listener = listeners.get(listenerKey) ?? {listener: listenerKey, calls: 0, totalMs: 0, selfMs: 0};
                listener.calls++;
                listener.totalMs += entry.total;
                listener.selfMs += entry.self;
                listeners.set(listenerKey, listener);

                entry.dispatches.forEach(visit);
            }
        };
        roots.forEach(visit);

        let chains = roots.map(root => ({
            root: `${root.emitter}.${root.name}`,
            totalMs: SignalDispatchMonitor._round(root.total),
            depth: SignalDispatchMonitor._deepestPath(root).length,
            dispatches: SignalDispatchMonitor._countDispatches(root),
            path: SignalDispatchMonitor._deepestPath(root).join(' → '),
        }));

        let rows = SignalDispatchMonitor.SUMMARY_ROWS;
        let chainRows = SignalDispatchMonitor.SUMMARY_CHAINS;
        let rounded = <T extends object>(row: T) => Object.fromEntries(Object.entries(row).map(
            ([key, value]) => [key, typeof value === 'number' ? SignalDispatchMonitor._round(value) : value]
        )) as T;
        let eventRows = [...events.values()].map(rounded);
        let listenerRows = [...listeners.values()].map(rounded);

        return {
            dispatches: dispatches,
            slowestEvents: [...eventRows].sort((a, b) => b.totalMs - a.totalMs).slice(0, rows),
            callCounts: [...eventRows].sort((a, b) => b.calls - a.calls).slice(0, rows),
            slowestListeners: listenerRows.sort((a, b) => b.selfMs - a.selfMs).slice(0, rows),
            deepestChains: [...chains].sort((a, b) => b.depth - a.depth).slice(0, chainRows),
            widestChains: [...chains].sort((a, b) => b.dispatches - a.dispatches).slice(0, chainRows),
        };
    }

    /**
     * @param summary What summarize() returned
     */
    printSummary(summary: TraceSummary) {
        console.log(`signalTrace: ${summary.dispatches} dispatches`);
        console.log('signalTrace: slowest events');
        console.table(summary.slowestEvents);
        console.log('signalTrace: call counts');
        console.table(summary.callCounts);
        console.log('signalTrace: slowest listeners (self time)');
        console.table(summary.slowestListeners);
        console.log('signalTrace: deepest chains');
        console.table(summary.deepestChains);
        console.log('signalTrace: widest chains');
        console.table(summary.widestChains);
    }

    /**
     * @private
     */
    _enterInstrumented(emitter: Signalable, name: string, listenerCount: number): TraceNode | null {
        if (this._debug) {
            this._checkForLoop(emitter, name);
        }
        this._stack.push({emitter: emitter, name: name});

        if (!this._tracing) {
            return null;
        }

        let node: TraceNode = {
            name: name,
            emitter: SignalDispatchMonitor._className(emitter),
            listenerCount: listenerCount,
            start: performance.now(),
            total: 0,
            self: 0,
            listeners: [],
        };

        if (this._currentListener === null) {
            this._roots.push(node);
        } else {
            this._currentListener.dispatches.push(node);
        }

        return node;
    }

    /**
     * @private
     */
    _exitTraceNode(node: TraceNode, end = performance.now()) {
        if (node.start === undefined) {
            return;
        }
        node.total = end - node.start;
        node.self = node.total - node.listeners.reduce((sum, entry) => sum + entry.total, 0);
        performance.measure(`signal ${node.emitter}.${node.name}`, {start: node.start, end: end});
        delete node.start;
    }

    /**
     * @private
     */
    _checkForLoop(emitter: Signalable, name: string) {
        let loopStart = this._stack.findIndex(frame => frame.emitter === emitter && frame.name === name);
        if (loopStart === -1) {
            return;
        }

        let chain = this._stack.slice(loopStart).concat([{emitter: emitter, name: name}])
            .map(frame => `${SignalDispatchMonitor._className(frame.emitter)}.${frame.name}`)
            .join(' → ');

        if (this._reportedLoops.has(chain)) {
            return;
        }
        this._reportedLoops.add(chain);

        console.warn(`Signal loop: ${chain}`, emitter);
    }

    /**
     * @private
     */
    _reportDepthCap(emitter: Signalable, name: string) {
        if (this._depthCapReported) {
            return;
        }
        this._depthCapReported = true;

        let chain = this._stack.map(frame => `${SignalDispatchMonitor._className(frame.emitter)}.${frame.name}`).join(' → ');
        console.error(
            `Signal dispatch depth exceeded ${SignalDispatchMonitor.MAX_DEPTH}, not dispatching ${SignalDispatchMonitor._className(emitter)}.${name}`,
            chain
        );
    }

    /**
     * @private
     */
    static _className(object: object): string {
        return object?.constructor?.name ?? typeof object;
    }

    /**
     * @private
     */
    static _closeListenerEntry(entry: TraceListener, end: number) {
        entry.total = end - entry.start!;
        entry.self = entry.total - entry.dispatches.reduce((sum, dispatch) => sum + dispatch.total, 0);
        delete entry.parent;
        delete entry.node;
        delete entry.start;
    }

    /**
     * @private
     */
    static _round(value: number): number {
        return Math.round(value * 100) / 100;
    }

    /**
     * @private
     */
    static _deepestPath(node: TraceNode): string[] {
        let deepest: string[] = [];
        for (let i = 0; i < node.listeners.length; i++) {
            for (let j = 0; j < node.listeners[i].dispatches.length; j++) {
                let path = SignalDispatchMonitor._deepestPath(node.listeners[i].dispatches[j]);
                if (path.length > deepest.length) {
                    deepest = path;
                }
            }
        }

        return [`${node.emitter}.${node.name}`].concat(deepest);
    }

    /**
     * @private
     */
    static _countDispatches(node: TraceNode): number {
        let count = 1;
        for (let i = 0; i < node.listeners.length; i++) {
            for (let j = 0; j < node.listeners[i].dispatches.length; j++) {
                count += SignalDispatchMonitor._countDispatches(node.listeners[i].dispatches[j]);
            }
        }

        return count;
    }
}

export const signalDispatchMonitor = new SignalDispatchMonitor(typeof appDebug !== 'undefined' && appDebug === true);

if (typeof window !== 'undefined') {
    /** Console switch for the dispatch tracer: signalTrace.start(), do something, signalTrace.stop(). */
    window.signalTrace = {
        start() {
            signalDispatchMonitor.startTrace();
            console.log('signalTrace: recording, call signalTrace.stop() to print the summary');
        },
        stop() {
            let roots = signalDispatchMonitor.stopTrace();
            let summary = signalDispatchMonitor.summarize(roots);
            signalDispatchMonitor.printSummary(summary);
            window.signalTrace.lastRoots = roots;
            window.signalTrace.lastSummary = summary;

            return summary;
        },
        lastRoots: null,
        lastSummary: null,
    };
}
