import {CommonModalLegal} from './legal.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('CommonModalLegal', () => {
    /** @type {{show: import('vitest').Mock, hide: import('vitest').Mock}} */
    let modal;

    beforeEach(() => {
        modal = {show: vi.fn(), hide: vi.fn()};
        globalThis.bootstrap = {Modal: {getOrCreateInstance: () => modal}};
        vi.spyOn($, 'ajax').mockImplementation(() => undefined);
        document.body.innerHTML = '<div id="legal"><button id="agree"></button></div>';
        new CommonModalLegal('id', 'common/modal/legal', {modalSelector: '#legal', confirmSelector: '#agree', agreeUrl: '/ajax/profile/legal'}).activate();
    });

    afterEach(() => {
        vi.restoreAllMocks();
        delete globalThis.bootstrap;
        document.body.innerHTML = '';
    });

    it('activate_givenPageLoad_showsTheModal', () => {
        expect(modal.show).toHaveBeenCalledOnce();
        expect(modal.hide).not.toHaveBeenCalled();
    });

    it('activate_givenAgreement_savesItAndHidesTheModal', () => {
        $('#agree').trigger('click');
        const request = $.ajax.mock.calls[0][0];
        request.success();

        expect(request).toMatchObject({type: 'POST', url: '/ajax/profile/legal'});
        expect(modal.hide).toHaveBeenCalledOnce();
    });
});
