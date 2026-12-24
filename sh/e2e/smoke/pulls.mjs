const PULL_ROW = '#killzones_container .map_killzonessidebar_killzone';
const TIMEOUT_MS = 15_000;

/**
 * Creates a pull on the route edit page and deletes it again, checking after each step both what the sidebar shows and
 * what a reload brings back from the server.
 *
 * @param {import('puppeteer').Page} page
 * @param {() => Promise<void>} openEditPage
 */
export async function createAndDeletePull(page, openEditPage) {
    await openEditPage();
    const originalIds = await getPullIds(page);
    if (originalIds.length === 0) {
        throw new Error('The route has no pulls to begin with, so a missing sidebar would go unnoticed');
    }

    await page.click('#killzones_new_pull');
    await page.waitForFunction(
        (selector, count) => document.querySelectorAll(selector).length === count,
        {timeout: TIMEOUT_MS},
        PULL_ROW,
        originalIds.length + 1,
    ).catch(() => fail(page, 'Creating a pull did not add a row to the sidebar'));
    const [newId, ...others] = (await getPullIds(page)).filter(id => !originalIds.includes(id));
    if (newId === undefined || others.length > 0) {
        await fail(page, 'Creating a pull did not add exactly one new pull');
    }

    await openEditPage();
    await assertPullIds(page, [...originalIds, newId], 'after creating a pull and reloading');

    await page.click(`#map_killzonessidebar_killzone_${newId}_edit`);
    await page.waitForSelector('#map_killzonessidebar_killzone_delete', {visible: true, timeout: TIMEOUT_MS});
    await page.click('#map_killzonessidebar_killzone_delete');
    await page.waitForSelector(`#map_killzonessidebar_killzone_${newId}`, {hidden: true, timeout: TIMEOUT_MS})
        .catch(() => fail(page, 'Deleting the pull did not remove its row from the sidebar'));
    await assertPullIds(page, originalIds, 'after deleting the pull');

    await openEditPage();
    await assertPullIds(page, originalIds, 'after deleting the pull and reloading');
}

/**
 * @param {import('puppeteer').Page} page
 * @returns {Promise<string[]>}
 */
function getPullIds(page) {
    return page.$$eval(PULL_ROW, rows => rows.map(row => row.dataset.id));
}

/**
 * @param {import('puppeteer').Page} page
 * @param {string[]} expectedIds
 * @param {string} when
 */
async function assertPullIds(page, expectedIds, when) {
    const actualIds = await getPullIds(page);
    if (actualIds.toSorted().join() !== expectedIds.toSorted().join()) {
        throw new Error(`Expected pulls ${expectedIds.join(', ')} ${when}, the sidebar shows ${actualIds.join(', ') || 'none'}`);
    }
}

/**
 * @param {import('puppeteer').Page} page
 * @param {string} message
 * @returns {Promise<never>}
 */
async function fail(page, message) {
    throw new Error(`${message}, it shows pulls ${(await getPullIds(page)).join(', ') || 'none'}`);
}
