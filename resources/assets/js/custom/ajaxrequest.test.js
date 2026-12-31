import {ajaxRequest} from './ajaxrequest.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('ajaxRequest', () => {
    /** @type {(status: number, statusText: string, responses?: Object) => void} Answers the request that was sent last. */
    let respond;

    beforeAll(() => {
        $.ajaxTransport('+*', () => ({
            send: (headers, done) => {
                respond = done;
            },
            abort: () => {},
        }));
    });

    beforeEach(() => {
        vi.stubGlobal('defaultAjaxErrorFn', vi.fn());
        respond = undefined;
        document.body.innerHTML = '<button id="save"></button><i id="saving" style="display: none"></i>';
    });

    afterEach(() => {
        vi.unstubAllGlobals();
        document.body.innerHTML = '';
    });

    const respondOk = () => respond(200, 'OK', {text: '{"id": 7}'});
    const respondFailed = (status = 500) => respond(status, 'Failed', {text: '{"message": "No"}'});
    const loadingState = () => ({
        isSaveShown: $('#save').css('display') !== 'none',
        isSavingShown: $('#saving').css('display') !== 'none',
        isSaveDisabled: $('#save').prop('disabled'),
    });
    const IDLE = {isSaveShown: true, isSavingShown: false, isSaveDisabled: false};

    it('ajaxRequest_givenSuccess_resolvesWithTheResponse', async () => {
        const success = vi.fn();

        const request = ajaxRequest({url: '/save', dataType: 'json', success: success});
        respondOk();

        expect(await request).toEqual({id: 7});
        expect(success).toHaveBeenCalledExactlyOnceWith({id: 7}, 'success', expect.anything());
        expect(defaultAjaxErrorFn).not.toHaveBeenCalled();
    });

    it('ajaxRequest_givenFailure_showsTheStandardNotificationAfterTheOwnHandler', () => {
        const calls = [];
        defaultAjaxErrorFn.mockImplementation((xhr, textStatus, errorThrown) => calls.push(['default', xhr.status, textStatus, errorThrown]));

        ajaxRequest({url: '/save', error: (xhr) => calls.push(['own', xhr.status])});
        respondFailed();

        expect(calls).toEqual([['own', 500], ['default', 500, 'error', 'Failed']]);
    });

    it('ajaxRequest_givenFailureAndNotifyErrorFalse_callsOnlyTheOwnHandler', () => {
        const error = vi.fn();

        ajaxRequest({url: '/save', notifyError: false, error: error});
        respondFailed();

        expect(error).toHaveBeenCalledOnce();
        expect(defaultAjaxErrorFn).not.toHaveBeenCalled();
    });

    it.each([
        [422, 0],
        [500, 1],
    ])('ajaxRequest_givenStatus%sAndACallerThatHandles422_notifies%sTimes', (status, expectedNotifications) => {
        ajaxRequest({url: '/save', notifyError: (xhr) => xhr.status !== 422});
        respondFailed(status);

        expect(defaultAjaxErrorFn).toHaveBeenCalledTimes(expectedNotifications);
    });

    it.each([
        ['Success', respondOk],
        ['Failure', respondFailed],
    ])('ajaxRequest_given%s_showsTheLoadingStateUntilTheRequestEnds', (_, answer) => {
        let duringCallback = null;
        const recordState = () => {
            duringCallback = loadingState();
        };

        ajaxRequest({
            url: '/save',
            loading: {hide: '#save', show: '#saving', disable: '#save'},
            success: recordState,
            error: recordState,
        });
        const whileRunning = loadingState();
        answer();

        const loading = {isSaveShown: false, isSavingShown: true, isSaveDisabled: true};
        expect(whileRunning).toEqual(loading);
        expect(duringCallback).toEqual(loading);
        expect(loadingState()).toEqual(IDLE);
    });

    it('ajaxRequest_givenBeforeSendCancels_sendsNothingAndLeavesTheLoadingStateAlone', () => {
        ajaxRequest({url: '/save', loading: {hide: '#save', show: '#saving'}, beforeSend: () => false});

        expect(respond).toBeUndefined();
        expect(loadingState()).toEqual(IDLE);
    });

    it('ajaxRequest_givenAbort_endsTheLoadingStateAndCompletes', () => {
        const complete = vi.fn();
        const request = ajaxRequest({url: '/save', loading: {disable: '#save'}, complete: complete});

        request.abort();

        expect(complete).toHaveBeenCalledExactlyOnceWith(expect.anything(), 'abort');
        expect(loadingState()).toEqual(IDLE);
    });
});
