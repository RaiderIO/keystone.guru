import {initDataTable} from './datatable.ts';

globalThis.$ = globalThis.jQuery = require('jquery');

describe('initDataTable', () => {
    /** @type {import('vitest').Mock} */
    let dataTable;

    beforeEach(() => {
        dataTable = vi.fn(() => 'the table');
        $.fn.DataTable = dataTable;
        lang.locale = 'nl_NL';
        lang.messages['nl_NL.datatables'] = {search: 'Zoeken', emptyTable: 'Leeg'};
    });

    afterEach(() => {
        delete $.fn.DataTable;
        delete lang.locale;
        delete lang.messages['nl_NL.datatables'];
    });

    it('initDataTable_givenOnlyASelector_usesTheLanguageOfTheLocale', () => {
        const result = initDataTable('#table');

        expect(result).toBe('the table');
        expect(dataTable).toHaveBeenCalledExactlyOnceWith({language: {search: 'Zoeken', emptyTable: 'Leeg'}});
    });

    it('initDataTable_givenALanguageOption_overridesOnlyThatText', () => {
        initDataTable('#table', {language: {emptyTable: 'Geen routes'}});

        expect(dataTable.mock.calls[0][0].language).toEqual({search: 'Zoeken', emptyTable: 'Geen routes'});
    });

    it('initDataTable_givenAjax_loadsPagesFromTheServer', () => {
        initDataTable('#table', {ajax: {url: '/ajax/rows'}, order: [[2, 'desc']]});

        expect(dataTable.mock.calls[0][0]).toMatchObject({
            ajax: {url: '/ajax/rows'},
            processing: true,
            serverSide: true,
            lengthMenu: [25],
            lengthChange: false,
            order: [[2, 'desc']],
        });
    });
});
