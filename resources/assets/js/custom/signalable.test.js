const {Signalable} = require('./signalable.js');

describe('Signalable.signal', () => {
    test('signal_givenListenerUnregistersItselfDuringDispatch_returnsNextListenerStillCalled', () => {
        // Arrange
        const emitter = new Signalable();
        const first = {};
        const second = {};
        const calls = [];
        emitter.register('thing:changed', first, () => {
            calls.push('first');
            emitter.unregister('thing:changed', first);
        });
        emitter.register('thing:changed', second, () => calls.push('second'));

        // Act
        emitter.signal('thing:changed');

        // Assert
        expect(calls).toEqual(['first', 'second']);
    });

    test('signal_givenListenerUnregistersALaterListenerDuringDispatch_returnsLaterListenerNotCalled', () => {
        // Arrange
        const emitter = new Signalable();
        const first = {};
        const second = {};
        const calls = [];
        emitter.register('thing:changed', first, () => {
            calls.push('first');
            emitter.unregister('thing:changed', second);
        });
        emitter.register('thing:changed', second, () => calls.push('second'));

        // Act
        emitter.signal('thing:changed');

        // Assert
        expect(calls).toEqual(['first']);
    });

    test('signal_givenListenerClearsAllSignalsDuringDispatch_returnsLaterListenerNotCalled', () => {
        // Arrange
        const emitter = new Signalable();
        const first = {};
        const second = {};
        const calls = [];
        emitter.register('thing:changed', first, () => {
            calls.push('first');
            emitter._cleanupSignals();
        });
        emitter.register('thing:changed', second, () => calls.push('second'));

        // Act
        emitter.signal('thing:changed');

        // Assert
        expect(calls).toEqual(['first']);
    });

    test('signal_givenListenerRegistersAnotherDuringDispatch_returnsNewListenerCalledFromNextDispatchOnly', () => {
        // Arrange
        const emitter = new Signalable();
        const first = {};
        const late = {};
        const calls = [];
        let lateRegistered = false;
        emitter.register('thing:changed', first, () => {
            calls.push('first');
            if (!lateRegistered) {
                lateRegistered = true;
                emitter.register('thing:changed', late, () => calls.push('late'));
            }
        });

        // Act
        emitter.signal('thing:changed');
        const callsAfterFirstDispatch = [...calls];
        emitter.signal('thing:changed');

        // Assert
        expect(callsAfterFirstDispatch).toEqual(['first']);
        expect(calls).toEqual(['first', 'first', 'late']);
    });

    test('signal_givenListenersForOtherNames_returnsOnlyMatchingListenersCalled', () => {
        // Arrange
        const emitter = new Signalable();
        const listener = {};
        const calls = [];
        emitter.register('thing:changed', listener, event => calls.push(event.name));
        emitter.register('thing:deleted', listener, event => calls.push(event.name));

        // Act
        emitter.signal('thing:changed', {value: 1});

        // Assert
        expect(calls).toEqual(['thing:changed']);
    });
});
