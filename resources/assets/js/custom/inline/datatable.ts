import type {Api, Config} from 'datatables.net';

/** For a table that gets its rows page by page from an `ajax` endpoint. */
const SERVER_SIDE_DEFAULTS: Config = {
    processing: true,
    serverSide: true,
    lengthMenu: [25],
    lengthChange: false,
    order: [[0, 'asc']],
};

/**
 * Turns the table(s) into a DataTable in the user's language. Everything in `options` goes over the defaults; a
 * `language` adds to the translations.
 */
export function initDataTable(selector: string, options: Config = {}): Api {
    return $(selector).DataTable({
        ...(options.ajax === undefined ? {} : SERVER_SIDE_DEFAULTS),
        ...options,
        language: {...lang.messages[`${lang.locale}.datatables`], ...options.language},
    });
}
