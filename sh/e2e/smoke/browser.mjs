import puppeteer from 'puppeteer';

const VIEWPORT = {width: 1600, height: 1000};
const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0 Safari/537.36';

/**
 * Chrome accepts the Secure cookies the map writes on http://localhost and on no other plain http host, so the browser
 * runs next to the published port rather than in a container of its own.
 *
 * @returns {Promise<import('puppeteer').Browser>}
 */
export function openBrowser() {
    return puppeteer.launch({
        headless: 'shell',
        executablePath: process.env.CHROME_BIN || undefined,
        args: ['--no-sandbox', '--disable-dev-shm-usage'],
    });
}

/**
 * A page of its own in the given context, set up like a desktop visitor who dismissed the cookie banner.
 *
 * @param {import('puppeteer').BrowserContext} context
 * @param {string} baseUrl
 * @returns {Promise<import('puppeteer').Page>}
 */
export async function openPage(context, baseUrl) {
    const page = await context.newPage();
    await page.setViewport(VIEWPORT);
    // Without a desktop user agent the server renders the mobile layout, which has no map sidebars
    await page.setUserAgent({userAgent: USER_AGENT});
    await context.setCookie({name: 'cookieconsent_status', value: 'dismiss', domain: new URL(baseUrl).hostname, path: '/'});

    return page;
}
