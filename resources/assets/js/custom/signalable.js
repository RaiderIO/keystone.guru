// @ts-nocheck
class Signalable {
    /**
     * The signals instances of this class may send, as {KEY: 'event:name'}. A subclass spreads its parent's
     * SIGNALS into its own, so every constant is reachable through the most specific class.
     * @type {Object<string, string>}
     */
    static SIGNALS = Object.freeze({});

    /**
     * Name, declaration and duplicate checks only run when this is on. The page sets `appDebug` from APP_DEBUG.
     * @type {boolean}
     */
    static debug = typeof appDebug !== 'undefined' && appDebug === true;

    /**
     * Subscriptions of listeners that are not a Signalable themselves; a Signalable keeps its own.
     * @type {WeakMap<object, Map<Signalable, number>>}
     * @private
     */
    static _listenerSubscriptions = new WeakMap();

    /**
     * @type {WeakMap<Function, Set<string>>}
     * @private
     */
    static _declaredSignalsCache = new WeakMap();

    constructor() {
        /**
         * Listeners by event name. Arrays are replaced rather than mutated, so a dispatch iterates a stable snapshot.
         * @type {Map<string, Array<{name: string, listener: *, callback: Function, removed: boolean}>>}
         */
        this._signals = new Map();
        /**
         * The emitters this instance registered on, with the number of registrations on each.
         * @type {Map<Signalable, number>}
         */
        this._subscriptions = new Map();
        this._cleanedUp = false;
    }

    /**
     * Registers for listening to a signal sent by this Signalable.
     * @param {string|array} name The name of the event you want to listen for, one of this class' SIGNALS.
     * @param {object} listener Who are you? Pass this.
     * @param {function(*): void} fn The function that should be triggered.
     */
    register(name, listener, fn) {
        let names = Array.isArray(name) ? name : [name];

        if (Signalable.debug) {
            console.assert(typeof listener !== 'function', 'listener should not be a function! You probably forgot to pass reference to this/self', listener);
            console.assert(typeof fn === 'function', 'fn should be a function', listener);

            for (let i = 0; i < names.length; i++) {
                this._assertDeclared(names[i], 'register');
            }
        }

        for (let i = 0; i < names.length; i++) {
            let callers = this._signals.get(names[i]) ?? [];

            if (this._isDuplicate(callers, names[i], listener, fn)) {
                continue;
            }

            this._signals.set(names[i], [...callers, {
                name: names[i],
                listener: listener,
                callback: fn,
                removed: false
            }]);
            this._trackSubscription(listener, 1);
        }
    }

    /**
     * Stop listening to a signal.
     * @param {string|array} name The name of the event you want to stop listening to.
     * @param {object} listener Whoever you are and what you used to register yourself with.
     * @param {callable|null} fn The function you wish to unregister. Null to remove everything.
     */
    unregister(name, listener, fn = null) {
        let names = Array.isArray(name) ? name : [name];

        if (Signalable.debug) {
            for (let i = 0; i < names.length; i++) {
                this._assertDeclared(names[i], 'unregister');
            }
        }

        for (let i = 0; i < names.length; i++) {
            this._removeCallers(names[i], caller => caller.listener === listener && (fn === null || caller.callback === fn));
        }
    }

    /**
     * Signals to listeners that something has happened.
     * @param {string} name The name of the signal you're sending, one of this class' SIGNALS.
     * @param {object} data Any data you wish to pass, optional.
     */
    signal(name, data = {}) {
        if (Signalable.debug) {
            this._assertDeclared(name, 'signal');
        }

        let callers = this._signals.get(name);
        if (callers === undefined) {
            return;
        }

        let traceNode = signalDispatchMonitor.enter(this, name, callers.length);
        if (traceNode === false) {
            return;
        }

        try {
            for (let i = 0; i < callers.length; i++) {
                let caller = callers[i];

                if (caller.removed) {
                    continue;
                }

                if (traceNode === null) {
                    caller.callback({name: name, context: this, data: data});
                } else {
                    signalDispatchMonitor.listenerStart(traceNode, caller.listener);
                    try {
                        caller.callback({name: name, context: this, data: data});
                    } finally {
                        signalDispatchMonitor.listenerEnd();
                    }
                }
            }
        } finally {
            signalDispatchMonitor.exit(traceNode);
        }
    }

    /**
     * Drops every listener of every signal of this instance.
     * @protected
     */
    _cleanupSignals() {
        let signals = this._signals;
        this._signals = new Map();

        for (let callers of signals.values()) {
            for (let i = 0; i < callers.length; i++) {
                callers[i].removed = true;
                this._trackSubscription(callers[i].listener, -1);
            }
        }
    }

    /**
     * Drops this instance's own listeners and every registration it still holds on other Signalables.
     */
    cleanup() {
        this._cleanedUp = true;

        this._cleanupSignals();
        Signalable.unregisterAll(this);
    }

    /**
     * Removes every registration `listener` holds on any Signalable. In debug mode, logs each one that was left.
     * @param {object} listener
     */
    static unregisterAll(listener) {
        let subscriptions = Signalable._getSubscriptions(listener, false);
        if (subscriptions === null) {
            return;
        }

        for (let emitter of [...subscriptions.keys()]) {
            let removedNames = emitter._removeListener(listener);

            if (Signalable.debug) {
                for (let i = 0; i < removedNames.length; i++) {
                    console.debug(`${listener.constructor.name} was still registered for '${removedNames[i]}' on ${emitter.constructor.name} when it was cleaned up`);
                }
            }
        }
    }

    /**
     * Every event name the class and its parents declare.
     * @param {Function} signalableClass
     * @returns {Set<string>}
     */
    static getDeclaredSignals(signalableClass) {
        let declared = Signalable._declaredSignalsCache.get(signalableClass);

        if (declared === undefined) {
            declared = new Set();
            for (let candidate = signalableClass; candidate !== null && candidate !== Function.prototype; candidate = Object.getPrototypeOf(candidate)) {
                if (Object.prototype.hasOwnProperty.call(candidate, 'SIGNALS')) {
                    Object.values(candidate.SIGNALS).forEach(declared.add, declared);
                }
            }
            Signalable._declaredSignalsCache.set(signalableClass, declared);
        }

        return declared;
    }

    /**
     * @param {*} listener
     * @param {boolean} create
     * @returns {Map<Signalable, number>|null} Null for a listener that cannot be tracked, such as null or a string.
     * @private
     */
    static _getSubscriptions(listener, create) {
        if (listener instanceof Signalable) {
            return listener._subscriptions;
        }

        if (listener === null || (typeof listener !== 'object' && typeof listener !== 'function')) {
            return null;
        }

        let subscriptions = Signalable._listenerSubscriptions.get(listener) ?? null;
        if (subscriptions === null && create) {
            subscriptions = new Map();
            Signalable._listenerSubscriptions.set(listener, subscriptions);
        }

        return subscriptions;
    }

    /**
     * @param {*} name
     * @param {string} action
     * @private
     */
    _assertDeclared(name, action) {
        if (typeof name !== 'string' || !Signalable.getDeclaredSignals(this.constructor).has(name)) {
            throw new Error(`Unable to ${action} signal '${name}': ${this.constructor.name} does not declare it in its SIGNALS`);
        }
    }

    /**
     * @param {Array} callers
     * @param {string} name
     * @param {*} listener
     * @param {Function} fn
     * @returns {boolean}
     * @private
     */
    _isDuplicate(callers, name, listener, fn) {
        // An object may subscribe to its own signals from several levels of its class chain, and a null listener
        // has no identity to compare
        let checkListener = Signalable.debug && listener !== this && listener !== null && listener !== undefined;

        for (let i = 0; i < callers.length; i++) {
            if (callers[i].listener !== listener) {
                continue;
            }

            if (callers[i].callback === fn) {
                if (Signalable.debug) {
                    console.error(`Already registered for '${name}' with this callback, ignoring the second registration`, listener);
                }
                return true;
            }

            if (checkListener) {
                console.error(`${listener.constructor?.name ?? listener} is already registered for '${name}' on ${this.constructor.name}, ignoring the second registration`, listener);
                return true;
            }
        }

        return false;
    }

    /**
     * @param {string} name
     * @param {function(object): boolean} predicate
     * @returns {boolean} True if any caller matched the predicate.
     * @private
     */
    _removeCallers(name, predicate) {
        let callers = this._signals.get(name);
        if (callers === undefined) {
            return false;
        }

        let kept = [];
        for (let i = 0; i < callers.length; i++) {
            if (predicate(callers[i])) {
                callers[i].removed = true;
                this._trackSubscription(callers[i].listener, -1);
            } else {
                kept.push(callers[i]);
            }
        }

        if (kept.length === callers.length) {
            return false;
        }

        if (kept.length === 0) {
            this._signals.delete(name);
        } else {
            this._signals.set(name, kept);
        }

        return true;
    }

    /**
     * @param {*} listener
     * @returns {string[]} The names the listener was still registered for.
     * @private
     */
    _removeListener(listener) {
        let removedNames = [];

        for (let name of [...this._signals.keys()]) {
            if (this._removeCallers(name, caller => caller.listener === listener)) {
                removedNames.push(name);
            }
        }

        return removedNames;
    }

    /**
     * @param {*} listener
     * @param {number} delta
     * @private
     */
    _trackSubscription(listener, delta) {
        let subscriptions = Signalable._getSubscriptions(listener, delta > 0);
        if (subscriptions === null) {
            return;
        }

        let count = (subscriptions.get(this) ?? 0) + delta;
        if (count > 0) {
            subscriptions.set(this, count);
        } else {
            subscriptions.delete(this);
        }
    }
}

// Guarded export for the test runner (Vitest). This is a no-op in the browser,
// where `module` is undefined, so it does not affect the concatenated bundle.
if (typeof module !== 'undefined' && module.exports) {
    Object.assign(module.exports, {
        Signalable,
    });
}
