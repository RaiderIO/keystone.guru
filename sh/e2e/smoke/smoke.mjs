/**
 * Loads the key pages of a running site in a real headless Chrome and fails on what unit tests and the type check can
 * not see: an uncaught error, a console error, a failed request to the site itself, or a page that is not the page
 * asked for. Then creates and deletes a pull on the route edit page.
 *
 * Usage: node sh/e2e/smoke/smoke.mjs --state <state.json> [--base-url http://localhost:8008] [--only page,page]
 *            [--screenshots <dir>] [--summary <file.md>]
 *
 * The state file comes from `php tests/Browser/fixtures.php create <state.json>`; `delete` removes the rows again. The
 * browser comes from `npx puppeteer browsers install chrome-headless-shell`, or from CHROME_BIN. Exits 1 when anything
 * failed.
 */
import fs from 'node:fs';
import path from 'node:path';
import {parseArgs} from 'node:util';
import {ALLOWLIST} from './allowlist.mjs';
import {openBrowser, openPage} from './browser.mjs';
import {isExpectedUrl, monitorPage, splitProblems} from './monitor.mjs';
import {PAGES, STUBS} from './pages.mjs';
import {createAndDeletePull} from './pulls.mjs';

const LOAD_TIMEOUT_MS = 60_000;
const SELECTOR_TIMEOUT_MS = 30_000;
const IDLE_TIMEOUT_MS = 15_000;

const {values: options} = parseArgs({
    options: {
        'state': {type: 'string'},
        'base-url': {type: 'string', default: 'http://localhost:8008'},
        'only': {type: 'string'},
        'screenshots': {type: 'string'},
        'summary': {type: 'string'},
    },
});
if (options.state === undefined) {
    console.error('usage: node sh/e2e/smoke/smoke.mjs --state <state.json> [--base-url <url>] [--only page,page] [--screenshots <dir>] [--summary <file.md>]');
    process.exit(2);
}

const baseUrl = options['base-url'].replace(/\/$/, '');
const state = JSON.parse(fs.readFileSync(options.state, 'utf8'));

/** @type {{name: string, run: (page: import('puppeteer').Page) => Promise<void>, signedIn: boolean}[]} */
const checks = [
    ...PAGES.map(({name, signedIn, selectors}) => ({
        name,
        signedIn,
        run: page => visit(page, state.paths[name], selectors),
    })),
    {
        name: 'pull create and delete',
        signedIn: true,
        run: async page => {
            const {selectors} = PAGES.find(({name}) => name === 'routeEdit');
            await createAndDeletePull(page, () => visit(page, state.paths.routeEdit, selectors));
        },
    },
];
const only = options.only?.split(',');
const selectedChecks = checks.filter(({name}) => only === undefined || only.includes(name));
if (selectedChecks.length === 0) {
    console.error(`No page matches --only ${options.only}`);
    process.exit(2);
}

const browser = await openBrowser();
const results = [];
try {
    const guestContext = await browser.createBrowserContext();
    const userContext = await browser.createBrowserContext();

    if (selectedChecks.some(({signedIn}) => signedIn)) {
        await runCheck({name: 'login', run: page => logIn(page, state.login)}, userContext);
    }
    for (const check of selectedChecks) {
        await runCheck(check, check.signedIn ? userContext : guestContext);
    }
} finally {
    await browser.close();
}

report(results);
process.exit(results.some(({failures}) => failures.length > 0) ? 1 : 0);

/**
 * @param {{name: string, run: (page: import('puppeteer').Page) => Promise<void>}} check
 * @param {import('puppeteer').BrowserContext} context
 */
async function runCheck({name, run}, context) {
    const startedAt = performance.now();
    const page = await openPage(context, baseUrl);
    const problems = await monitorPage(page, baseUrl, STUBS);
    let thrown = null;
    try {
        await run(page);
    } catch (error) {
        thrown = `${error.message} (at ${page.url()})`;
    }

    const {failures, allowed} = splitProblems(problems, ALLOWLIST, name);
    // An uncaught error is why a selector never appeared, so it goes first
    const texts = failures.map(({kind, text}) => `${kind}: ${text}`);
    if (thrown !== null) {
        texts.push(thrown);
    }

    if (options.screenshots !== undefined) {
        fs.mkdirSync(options.screenshots, {recursive: true});
        await page.screenshot({path: path.join(options.screenshots, `${name.replaceAll(' ', '-')}.png`)}).catch(() => {});
    }
    await page.close();

    results.push({name, failures: [...new Set(texts)], allowed, seconds: (performance.now() - startedAt) / 1000});
    console.log(`${texts.length === 0 ? 'ok  ' : 'FAIL'} ${name} (${results.at(-1).seconds.toFixed(1)}s)`);
    results.at(-1).failures.forEach(text => console.log(`       ${text.replaceAll('\n', '\n       ')}`));
}

/**
 * @param {import('puppeteer').Page} page
 * @param {string} pagePath
 * @param {string[]} selectors
 */
async function visit(page, pagePath, selectors) {
    const response = await page.goto(`${baseUrl}${pagePath}`, {waitUntil: 'load', timeout: LOAD_TIMEOUT_MS});
    if (response === null || response.status() >= 400) {
        throw new Error(`HTTP ${response?.status()} for ${pagePath}`);
    }
    if (!isExpectedUrl(page.url(), pagePath)) {
        throw new Error(`Expected ${pagePath}, ended up on another page`);
    }
    for (const selector of selectors) {
        await page.waitForSelector(selector, {timeout: SELECTOR_TIMEOUT_MS});
    }
    // Errors from what the page requests after loading belong to this page too
    await page.waitForNetworkIdle({idleTime: 500, timeout: IDLE_TIMEOUT_MS});
}

/**
 * @param {import('puppeteer').Page} page
 * @param {{email: string, password: string}} login
 */
async function logIn(page, {email, password}) {
    await visit(page, '/login', ['#login_form']);
    await page.type('#login_form', email);
    await page.type('#login_form input[name="password"]', password);
    await Promise.all([
        page.waitForNavigation({waitUntil: 'load', timeout: LOAD_TIMEOUT_MS}),
        page.click('#login_form [type="submit"]'),
    ]);
    if (isExpectedUrl(page.url(), '/login')) {
        throw new Error('The login form did not sign the user in');
    }
}

/**
 * @param {{name: string, failures: string[], allowed: {entry: Object}[], seconds: number}[]} results
 */
function report(results) {
    const failed = results.filter(({failures}) => failures.length > 0);
    console.log(`\n${results.length - failed.length} of ${results.length} checks passed`);

    const usedEntries = new Set(results.flatMap(({allowed}) => allowed.map(({entry}) => entry)));
    if (only === undefined) {
        ALLOWLIST.filter(entry => !usedEntries.has(entry))
            .forEach(({pattern}) => console.log(`Allowlist entry ${pattern} matched nothing in this run`));
    }

    if (options.summary !== undefined) {
        const rows = results.map(({name, failures, seconds}) => `| ${name} | ${failures.length === 0 ? 'ok' : 'failed'} | ${seconds.toFixed(1)}s |`);
        const details = failed.map(({name, failures}) => `#### ${name}\n\n\`\`\`\n${failures.join('\n')}\n\`\`\``);
        fs.appendFileSync(options.summary, ['### Browser smoke test', '', '| Check | Result | Time |', '|---|---|---|', ...rows, '', ...details, ''].join('\n'));
    }
}
