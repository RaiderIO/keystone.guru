const {Signalable} = require('./signalable.js');

class TestEmitter extends Signalable {
    static SIGNALS = Object.freeze({
        ...Signalable.SIGNALS,
        THING_CHANGED: 'thing:changed',
        THING_DELETED: 'thing:deleted',
    });
}

class TestChildEmitter extends TestEmitter {
    static SIGNALS = Object.freeze({
        ...TestEmitter.SIGNALS,
        CHILD_ADDED: 'child:added',
    });
}

class TestUnspreadChildEmitter extends TestEmitter {
    static SIGNALS = Object.freeze({
        CHILD_ADDED: 'child:added',
    });
}

class TestListener extends Signalable {
}

describe('Signalable.signal', () => {
    test('signal_givenListenerUnregistersItselfDuringDispatch_returnsNextListenerStillCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const first = {};
        const second = {};
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, first, () => {
            calls.push('first');
            emitter.unregister(TestEmitter.SIGNALS.THING_CHANGED, first);
        });
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, second, () => calls.push('second'));

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['first', 'second']);
    });

    test('signal_givenListenerUnregistersALaterListenerDuringDispatch_returnsLaterListenerNotCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const first = {};
        const second = {};
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, first, () => {
            calls.push('first');
            emitter.unregister(TestEmitter.SIGNALS.THING_CHANGED, second);
        });
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, second, () => calls.push('second'));

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['first']);
    });

    test('signal_givenListenerClearsAllSignalsDuringDispatch_returnsLaterListenerNotCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const first = {};
        const second = {};
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, first, () => {
            calls.push('first');
            emitter._cleanupSignals();
        });
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, second, () => calls.push('second'));

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['first']);
    });

    test('signal_givenListenerRegistersAnotherDuringDispatch_returnsNewListenerCalledFromNextDispatchOnly', () => {
        // Arrange
        const emitter = new TestEmitter();
        const first = {};
        const late = {};
        const calls = [];
        let lateRegistered = false;
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, first, () => {
            calls.push('first');
            if (!lateRegistered) {
                lateRegistered = true;
                emitter.register(TestEmitter.SIGNALS.THING_CHANGED, late, () => calls.push('late'));
            }
        });

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);
        const callsAfterFirstDispatch = [...calls];
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(callsAfterFirstDispatch).toEqual(['first']);
        expect(calls).toEqual(['first', 'first', 'late']);
    });

    test('signal_givenListenersForOtherNames_returnsOnlyMatchingListenersCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const listener = {};
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, event => calls.push(event.name));
        emitter.register(TestEmitter.SIGNALS.THING_DELETED, listener, event => calls.push(event.name));

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED, {value: 1});

        // Assert
        expect(calls).toEqual(['thing:changed']);
    });
});

describe('Signalable declared signals', () => {
    afterEach(() => {
        Signalable.debug = true;
    });

    test('register_givenANameTheEmitterDoesNotDeclare_throws', () => {
        // Arrange
        const emitter = new TestEmitter();

        // Act
        const act = () => emitter.register('thing:renamed', {}, () => {
        });

        // Assert
        expect(act).toThrow(/TestEmitter does not declare it/);
    });

    test('register_givenAMisspelledConstant_throws', () => {
        // Arrange
        const emitter = new TestEmitter();

        // Act
        const act = () => emitter.register(TestEmitter.SIGNALS.THING_CHANGD, {}, () => {
        });

        // Assert
        expect(act).toThrow(/signal 'undefined'/);
    });

    test('register_givenANameOnlyAParentClassDeclares_returnsTheListenerCalled', () => {
        // Arrange
        const emitter = new TestUnspreadChildEmitter();
        const calls = [];

        // Act
        const act = () => {
            emitter.register(TestEmitter.SIGNALS.THING_CHANGED, {}, () => calls.push('parent'));
            emitter.register(TestUnspreadChildEmitter.SIGNALS.CHILD_ADDED, {}, () => calls.push('child'));
            emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);
            emitter.signal(TestUnspreadChildEmitter.SIGNALS.CHILD_ADDED);
        };

        // Assert
        expect(act).not.toThrow();
        expect(calls).toEqual(['parent', 'child']);
    });

    test('register_givenANameOnlyASubclassDeclares_throws', () => {
        // Arrange
        const emitter = new TestEmitter();

        // Act
        const act = () => emitter.register(TestChildEmitter.SIGNALS.CHILD_ADDED, {}, () => {
        });

        // Assert
        expect(act).toThrow(/TestEmitter does not declare it/);
    });

    test('signal_givenANameTheEmitterDoesNotDeclare_throws', () => {
        // Arrange
        const emitter = new TestEmitter();

        // Act
        const act = () => emitter.signal('thing:renamed');

        // Assert
        expect(act).toThrow(/Unable to signal signal 'thing:renamed'/);
    });

    test('register_givenAnUndeclaredNameWithDebugOff_returnsTheListenerCalled', () => {
        // Arrange
        Signalable.debug = false;
        const emitter = new TestEmitter();
        const calls = [];

        // Act
        const act = () => {
            emitter.register('thing:renamed', {}, () => calls.push('renamed'));
            emitter.signal('thing:renamed');
        };

        // Assert
        expect(act).not.toThrow();
        expect(calls).toEqual(['renamed']);
    });
});

describe('Signalable duplicate registrations', () => {
    afterEach(() => {
        Signalable.debug = true;
    });

    test('register_givenTheSameListenerTwiceWithBoundCallbacks_returnsTheFirstCallbackCalledOnce', () => {
        // Arrange
        const emitter = new TestEmitter();
        const listener = new TestListener();
        const calls = [];
        const consoleError = vi.spyOn(console, 'error').mockImplementation(() => {
        });
        const onChanged = function () {
            calls.push(this === listener);
        };
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, onChanged.bind(listener));
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, onChanged.bind(listener));

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual([true]);
        expect(consoleError).toHaveBeenCalledOnce();
    });

    test('register_givenTheEmitterListeningToItselfTwice_returnsBothCallbacksCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, emitter, () => calls.push('base'));
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, emitter, () => calls.push('subclass'));

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['base', 'subclass']);
    });

    test('register_givenTwoListenersForOneName_returnsBothCallbacksCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const calls = [];
        const onChanged = () => calls.push('changed');
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, {}, onChanged);
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, {}, onChanged);

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['changed', 'changed']);
    });

    test('register_givenTheSameListenerAndCallbackTwiceWithDebugOff_returnsTheCallbackCalledOnce', () => {
        // Arrange
        Signalable.debug = false;
        const emitter = new TestEmitter();
        const listener = {};
        const calls = [];
        const onChanged = () => calls.push('changed');
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, onChanged);
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, onChanged);

        // Act
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['changed']);
    });
});

describe('Signalable.cleanup', () => {
    test('cleanup_givenAListenerStillRegisteredOnAnEmitter_returnsItNoLongerCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const listener = new TestListener();
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, () => calls.push('listener'));
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, {}, () => calls.push('other'));

        // Act
        listener.cleanup();
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual(['other']);
    });

    test('cleanup_givenAListenerItForgotToUnregister_logsTheRegistrationInDebugMode', () => {
        // Arrange
        const emitter = new TestEmitter();
        const listener = new TestListener();
        const consoleDebug = vi.spyOn(console, 'debug').mockImplementation(() => {
        });
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, () => {
        });

        // Act
        listener.cleanup();

        // Assert
        expect(consoleDebug).toHaveBeenCalledExactlyOnceWith(
            "TestListener was still registered for 'thing:changed' on TestEmitter when it was cleaned up"
        );
    });

    test('cleanup_givenAListenerThatUnregistered_logsNothing', () => {
        // Arrange
        const emitter = new TestEmitter();
        const listener = new TestListener();
        const consoleDebug = vi.spyOn(console, 'debug').mockImplementation(() => {
        });
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, () => {
        });
        emitter.unregister(TestEmitter.SIGNALS.THING_CHANGED, listener);

        // Act
        listener.cleanup();

        // Assert
        expect(consoleDebug).not.toHaveBeenCalled();
    });

    test('cleanup_givenListenersOnTheCleanedUpEmitter_returnsNoneCalled', () => {
        // Arrange
        const emitter = new TestEmitter();
        const listener = new TestListener();
        const calls = [];
        emitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, () => calls.push('listener'));

        // Act
        emitter.cleanup();
        emitter.signal(TestEmitter.SIGNALS.THING_CHANGED);

        // Assert
        expect(calls).toEqual([]);
        expect(listener._subscriptions.size).toBe(0);
    });

    test('unregisterAll_givenAListenerThatIsNotASignalable_returnsItNoLongerCalled', () => {
        // Arrange
        const firstEmitter = new TestEmitter();
        const secondEmitter = new TestChildEmitter();
        const listener = {};
        const calls = [];
        firstEmitter.register(TestEmitter.SIGNALS.THING_CHANGED, listener, () => calls.push('first'));
        secondEmitter.register(TestChildEmitter.SIGNALS.CHILD_ADDED, listener, () => calls.push('second'));

        // Act
        Signalable.unregisterAll(listener);
        firstEmitter.signal(TestEmitter.SIGNALS.THING_CHANGED);
        secondEmitter.signal(TestChildEmitter.SIGNALS.CHILD_ADDED);

        // Assert
        expect(calls).toEqual([]);
    });
});
