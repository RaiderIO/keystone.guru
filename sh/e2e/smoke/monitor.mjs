/**
 * @typedef {{kind: 'pageerror'|'console'|'response'|'requestfailed', text: string}} Problem
 * @typedef {{kind: Problem['kind'], pattern: RegExp, pages?: string[], reason: string}} AllowlistEntry
 * @typedef {{path: string, body: Object}} Stub
 */

const TRANSPARENT_GIF = Buffer.from('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7', 'base64');

/**
 * What to do with a request: the browser only ever reaches the site under test.
 *
 * @param {{url: string, resourceType: string}} request
 * @param {string} origin
 * @param {Stub[]} stubs
 * @returns {{action: 'continue'|'abort'|'image'}|{action: 'stub', body: Object}}
 */
export function decideRequest({url, resourceType}, origin, stubs) {
    if (!/^https?:/.test(url)) {
        return {action: 'continue'};
    }

    const {origin: requestOrigin, pathname} = new URL(url);
    if (requestOrigin !== origin) {
        // Answering images keeps the thousands of map tiles and icons out of the error handlers
        return {action: resourceType === 'image' ? 'image' : 'abort'};
    }

    const stub = stubs.find(({path}) => path === pathname);

    return stub === undefined ? {action: 'continue'} : {action: 'stub', body: stub.body};
}

/**
 * @param {Problem[]} problems
 * @param {AllowlistEntry[]} allowlist
 * @param {string} pageName
 * @returns {{failures: Problem[], allowed: {problem: Problem, entry: AllowlistEntry}[]}}
 */
export function splitProblems(problems, allowlist, pageName) {
    const failures = [];
    const allowed = [];
    for (const problem of problems) {
        const entry = allowlist.find(({kind, pattern, pages}) => kind === problem.kind
            && pattern.test(problem.text)
            && (pages === undefined || pages.includes(pageName)));
        if (entry === undefined) {
            failures.push(problem);
        } else {
            allowed.push({problem, entry});
        }
    }

    return {failures, allowed};
}

/**
 * Whether the browser ended up on the page that was asked for. Several pages redirect to their own first floor, so a
 * longer path passes; a redirect to the login page or the homepage does not.
 *
 * @param {string} actualUrl
 * @param {string} expectedPath
 * @returns {boolean}
 */
export function isExpectedUrl(actualUrl, expectedPath) {
    const actual = new URL(actualUrl).pathname;
    const expected = new URL(expectedPath, actualUrl).pathname;

    return actual === expected || actual.startsWith(`${expected}/`);
}

/**
 * Confines the page to the site under test and records everything that goes wrong on it.
 *
 * @param {import('puppeteer').Page} page
 * @param {string} baseUrl
 * @param {Stub[]} stubs
 * @returns {Promise<Problem[]>} Fills up while the page is used
 */
export async function monitorPage(page, baseUrl, stubs) {
    const {origin} = new URL(baseUrl);
    const isOwn = url => url.startsWith(`${origin}/`);
    /** @type {Problem[]} */
    const problems = [];

    page.on('pageerror', error => problems.push({kind: 'pageerror', text: error?.stack ?? String(error)}));
    page.on('console', message => {
        // Chrome's own line for a failed request; the two request handlers below report those with their URL
        const isRequestNoise = message.text().startsWith('Failed to load resource:');
        if (['error', 'assert'].includes(message.type()) && !isRequestNoise) {
            problems.push({kind: 'console', text: message.text()});
        }
    });
    page.on('response', response => {
        if (isOwn(response.url()) && response.status() >= 400) {
            problems.push({kind: 'response', text: `HTTP ${response.status()} ${response.request().method()} ${response.url()}`});
        }
    });
    page.on('requestfailed', request => {
        const error = request.failure()?.errorText ?? 'unknown error';
        // The browser cancels what is still in flight when the page navigates
        if (isOwn(request.url()) && error !== 'net::ERR_ABORTED') {
            problems.push({kind: 'requestfailed', text: `${error} ${request.method()} ${request.url()}`});
        }
    });

    await page.setRequestInterception(true);
    page.on('request', request => {
        const decision = decideRequest({url: request.url(), resourceType: request.resourceType()}, origin, stubs);
        switch (decision.action) {
            case 'continue':
                return request.continue();
            case 'image':
                return request.respond({status: 200, contentType: 'image/gif', body: TRANSPARENT_GIF});
            case 'stub':
                return request.respond({status: 200, contentType: 'application/json', body: JSON.stringify(decision.body)});
            default:
                return request.abort();
        }
    });

    return problems;
}
