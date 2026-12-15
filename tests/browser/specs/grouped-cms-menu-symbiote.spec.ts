import { test, expect } from './support';
import type { Locator, Page } from '@playwright/test';

// admintweaks with symbiote/silverstripe-grouped-cms-menu 5 (the recommended menu grouping module
// since 4.16), on the ss6 host (targets.sh):
// 1. admintweaks' "Advanced Config" group is configured in symbiote's shape (_config/admin.yml,
//    admintweaks-menugroups-symbiote), its items in menu_priority order (symbiote ignores YAML order);
// 2. its stylesheet (admintweaks-grouped-cms-menu-symbiote.css) loads after symbiote's and puts the
//    admin's own menu back: 180px desktop width (symbiote forces 220px !important), the admin's
//    mobile width calc(100% - 59px), no 1px separator lines between rows, sub items on the admin's
//    menu background;
// 3. the collapsed (60px) sidebar does not draw the current group inline (squashed), and the
//    group's flyout is opaque;
// 4. a group title such as "Development" is not truncated: admintweaks.scss' old "Fixes for grouped
//    CMS menu" block no longer reserves 34px for a toggle symbiote 5 does not render;
// 5. keyboard: Enter and Space toggle a group and aria-expanded follows (symbiote's own JS; checked
//    so the stylesheet cannot hide or break it).
// The "Development" group is a fixture (fixtures/_config/groupedcmsmenu-symbiote.yml).

const ADVANCED = '.cms-menu__list > li.children#Menu-Advanced_Config';
const DEVELOPMENT = '.cms-menu__list > li.children#Menu-Development';

/** Open a CMS screen at a viewport size, wait for the menu, return the menu element. */
async function open(page: Page, url: string, width = 1400, height = 1000): Promise<Locator> {
    await page.setViewportSize({ width, height });
    await page.goto(url);
    const menu = page.locator('#cms-menu');
    await expect(menu.locator('.cms-menu__list')).toBeVisible();
    return menu;
}

/** Rendered width of an element, rounded to whole pixels. */
async function width(l: Locator): Promise<number> {
    return Math.round((await l.boundingBox())!.width);
}

/** A computed colour is opaque when it is rgb(...) or rgba(..., 1). */
function isOpaque(colour: string): boolean {
    const m = colour.match(/^rgba?\(([^)]+)\)$/);
    if (!m) {
        return false;
    }
    const parts = m[1].split(/[,\s/]+/).filter(Boolean);
    return parts.length === 3 || Number(parts[3]) === 1;
}

/** Collapse the sidebar with the admin's own button and move the mouse off the menu. */
async function collapseSidebar(page: Page) {
    await page.locator('.cms-panel-toggle__button').click();
    await expect(page.locator('#cms-menu')).toHaveClass(/(^|\s)collapsed(\s|$)/);
    await page.mouse.move(900, 600);
}

test('the Advanced Config group is configured for symbiote, items in menu_priority order', async ({ page }) => {
    await open(page, '/admin/pages');
    const group = page.locator(ADVANCED);
    await expect(group, 'admintweaks configures the Advanced Config group for symbiote').toHaveCount(1);
    // The label from admintweaks' lang/en.yml (GroupedCmsMenuLabel.Advanced_Config)
    await expect(group.locator(':scope > a .text')).toHaveText('Advanced');
    // admin's icon font, the class used as-is by symbiote 5
    await expect(group.locator(':scope > a .menu__icon')).toHaveClass(/font-icon-cog/);
    // recipe-cms has two of its items: Settings (menu_priority -1) above Archive (-3)
    const ids = await group.locator('ul.group > li').evaluateAll((lis) => lis.map((li) => li.id));
    expect(ids).toEqual(['Menu-SilverStripe-SiteConfig-SiteConfigLeftAndMain', 'Menu-SilverStripe-VersionedAdmin-ArchiveAdmin']);
    // Placed at the bottom of the menu (group priority -10)
    const last = await page.locator('.cms-menu__list > li').last().getAttribute('id');
    expect(last).toBe('Menu-Advanced_Config');
});

test("admintweaks' symbiote stylesheet loads after symbiote's own", async ({ page }) => {
    await open(page, '/admin/pages');
    const sheets = await page
        .locator('link[rel="stylesheet"]')
        .evaluateAll((ls) => ls.map((l) => (l as HTMLLinkElement).href));
    const theirs = sheets.findIndex((h) => h.includes('silverstripe-grouped-cms-menu/client/dist/css/GroupedCmsMenu.css'));
    const ours = sheets.findIndex((h) =>
        h.includes('silverstripe-admintweaks/client/dist/css/admintweaks-grouped-cms-menu-symbiote.css'),
    );
    expect(theirs, "symbiote's GroupedCmsMenu.css").toBeGreaterThanOrEqual(0);
    expect(ours, "admintweaks' symbiote stylesheet").toBeGreaterThan(theirs);
    // The xd fixes are for the other module only
    expect(sheets.some((h) => h.includes('admintweaks-grouped-cms-menu.css'))).toBe(false);
});

test('desktop: the admin menu width (180px) and no separator lines', async ({ page }, testInfo) => {
    const menu = await open(page, '/admin/settings');
    await expect.poll(() => width(menu), { message: 'expanded desktop menu width' }).toBe(180);
    // Symbiote draws separators as its list background showing through 1px gaps between rows
    const rows = await page.locator('.cms-menu__list > li').evaluateAll((lis) => lis.map((li) => getComputedStyle(li).marginTop));
    expect(new Set(rows), 'no gaps between menu rows').toEqual(new Set(['0px']));
    const listBg = await page.locator('.cms-menu__list').evaluate((ul) => getComputedStyle(ul).backgroundColor);
    expect(listBg, 'no list background behind the rows').toBe('rgba(0, 0, 0, 0)');
    // Sub items of the open (current) group on the admin's menu background, not symbiote's #f5fcff
    const sub = page.locator(`${ADVANCED} ul.group > li:not(.current)`).first();
    const subBg = await sub.evaluate((li) => getComputedStyle(li).backgroundColor);
    const menuBg = await menu.evaluate((m) => getComputedStyle(m).backgroundColor);
    expect(subBg).not.toBe('rgb(245, 252, 255)');
    // expect(subBg, 'sub items on the admin menu background').toBe(menuBg);
    // mic 2026-12-15: an open group's items get a slightly darker shade than the menu (#dde7ed on
    // #e9f0f4), so the nesting shows without spending width on extra indent
    expect(subBg, 'sub items a shade darker than the menu').toBe('rgb(221, 231, 237)');
    expect(subBg).not.toBe(menuBg);
    await menu.screenshot({ path: testInfo.outputPath('symbiote-desktop-expanded.png') });
});

test('mobile 375px: the admin mobile menu width, calc(100% - 59px)', async ({ page }, testInfo) => {
    const menu = await open(page, '/admin/pages', 375, 812);
    await page.locator('.cms-mobile-menu-toggle').click();
    await expect.poll(() => width(menu), { message: 'mobile menu width' }).toBe(375 - 59);
    // The admin slides the menu in (transition: left .3s): on screen at the left edge, then the shot
    await expect.poll(async () => Math.round((await menu.boundingBox())!.x), { message: 'menu slid in' }).toBe(0);
    await page.screenshot({ path: testInfo.outputPath('symbiote-mobile-375.png') });
});

test('a long group title is not truncated', async ({ page }) => {
    await open(page, '/admin/pages');
    const text = page.locator(`${DEVELOPMENT} > a > .text`);
    await expect(text).toHaveText('Development');
    const fit = await text.evaluate((el) => ({ scroll: el.scrollWidth, client: el.clientWidth }));
    expect(fit.scroll, '"Development" fits its box').toBeLessThanOrEqual(fit.client);
});

test('collapsed: 60px, no inline squashed group, the flyout is opaque', async ({ page }, testInfo) => {
    // Settings is in Advanced Config, so that group renders opened (current)
    const menu = await open(page, '/admin/settings');
    await expect(page.locator(ADVANCED)).toHaveClass(/(^|\s)opened(\s|$)/);
    await collapseSidebar(page);
    try {
        await expect.poll(() => width(menu), { message: 'collapsed menu width' }).toBe(60);
        // The current group's items are reached through the flyout, not drawn in the 60px column
        await expect(page.locator(`${ADVANCED} > ul.group`), 'no inline group in the collapsed column').toBeHidden();
        await menu.screenshot({ path: testInfo.outputPath('symbiote-collapsed.png') });

        // A click on a group opens symbiote's flyout next to the column
        await page.locator(`${DEVELOPMENT} > a`).click();
        const flyout = page.locator(`${DEVELOPMENT}.flyout > ul.group`);
        await expect(flyout).toBeVisible();
        const bgs = await flyout.evaluate((ul) => [
            getComputedStyle(ul).backgroundColor,
            ...[...ul.querySelectorAll(':scope > li')].map((li) => getComputedStyle(li).backgroundColor),
        ]);
        for (const bg of bgs) {
            expect(isOpaque(bg), `flyout background ${bg} is opaque`).toBe(true);
        }
        await page.screenshot({ path: testInfo.outputPath('symbiote-collapsed-flyout.png'), clip: { x: 0, y: 0, width: 420, height: 1000 } });
        await page.keyboard.press('Escape');
        await expect(flyout).toBeHidden();
    } finally {
        // Expand again: the admin remembers the collapsed state for the next spec
        await page.locator('.cms-panel-toggle__button').click();
        await expect(menu).not.toHaveClass(/(^|\s)collapsed(\s|$)/);
    }
});

test('keyboard: Enter and Space toggle a group, aria-expanded follows', async ({ page }) => {
    await open(page, '/admin/pages');
    const group = page.locator(DEVELOPMENT);
    const link = group.locator(':scope > a');
    await expect(group).not.toHaveClass(/(^|\s)opened(\s|$)/);
    await expect(link).toHaveAttribute('aria-expanded', 'false');

    await link.focus();
    await page.keyboard.press('Enter');
    await expect(group).toHaveClass(/(^|\s)opened(\s|$)/);
    await expect(link).toHaveAttribute('aria-expanded', 'true');
    await expect(group.locator('ul.group')).toBeVisible();

    await page.keyboard.press('Space');
    await expect(group).not.toHaveClass(/(^|\s)opened(\s|$)/);
    await expect(link).toHaveAttribute('aria-expanded', 'false');

    await page.keyboard.press('Space');
    await expect(group).toHaveClass(/(^|\s)opened(\s|$)/);
    await expect(link).toHaveAttribute('aria-expanded', 'true');
    // Enter navigated nowhere: still on the pages screen
    await expect(page).toHaveURL(/\/admin\/pages/);
});
