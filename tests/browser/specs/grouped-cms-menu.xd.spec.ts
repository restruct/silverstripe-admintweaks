import { test, expect, ADMINS } from './support';
import type { Locator, Page } from '@playwright/test';

// The CSS fixes for xddesigners/silverstripe-grouped-cms-menu 1.0.0 (#167), in the "Advanced Config"
// group that admintweaks configures for it (_config/admin.yml, admintweaks-menugroups-xd). The host
// runs that module with its Font Awesome CDN stylesheet off (fixtures/_config/groupedcmsmenu.yml), as
// sites do to keep the CDN off every CMS page:
// 1. the group toggle chevron is drawn from admintweaks' own 'FA 7 Free' font (solid), so it is
//    visible when closed (the module's <i class="fa-..."> has no glyph without its stylesheet) and
//    is not an empty box when open (the module's \f077 in the body font);
// 2. the toggle is as tall as a menu row (52px, not 44px), so chevron and title line up;
// 3. in the expanded sidebar a group item's icon and text are both indented by 24px against the
//    group's own row; the collapsed (icon-only) sidebar keeps the admin's column;
// 4. in the collapsed sidebar the toggle is hidden: it would sit on top of the group's icon there,
//    and the group's items open on hover anyway.
//
// Runs on the ss6-xd variant host only (targets.sh, playwright.config.ts: "*.xd.spec.ts").
// Two toggle markups are accepted, so a future xd release does not turn this red by itself:
// - 1.0.0: <i class="fa-sharp fa-regular fa-chevron-down">, drawn by admintweaks' FA 7 Free (1. above);
// - the pending upstream fix (xddesigners/silverstripe-grouped-cms-menu#1):
//   <span class="cms-menu__group-toggle-icon font-icon-down-open">, the admin's own icon font, which
//   the module turns upside down for an open group. admintweaks' chevron rules do not match it; the
//   glyph must still be a real one from a loaded font, and open must look different from closed.

const GROUP = 'li.cms-menu__group#Menu-Advanced_Config';

/** Open the fixture admin with the whole menu in view (the group is the last row). */
async function openMenu(page: Page): Promise<Locator> {
    await page.setViewportSize({ width: 1400, height: 1200 });
    await page.goto(ADMINS.plain.url);
    const group = page.locator(GROUP);
    await expect(group, 'admintweaks configures the Advanced Config group for grouped-cms-menu').toBeVisible();
    // The chevron's font loads on first use (font-display: block); measure once it is in
    await page.evaluate(() => document.fonts.ready);
    return group;
}

/**
 * Computed style of the toggle's chevron, drawn as ::before of the toggle's icon element: an <i>
 * (xd 1.0.0) or span.cms-menu__group-toggle-icon (the pending upstream fix, see the header).
 * `markup` says which one this host renders.
 */
async function chevron(group: Locator) {
    const icon = group.locator(':scope > .cms-menu__group-toggle').locator('i, .cms-menu__group-toggle-icon');
    await expect(icon, 'one chevron element in the toggle').toHaveCount(1);
    return icon.evaluate((el) => {
        const before = getComputedStyle(el, '::before');
        const box = el.getBoundingClientRect();
        // The family the glyph is drawn in, without quotes ("FA 7 Free", "silverstripe")
        const family = before.fontFamily.split(',')[0].trim().replace(/^"|"$/g, '');
        const weight = before.fontWeight;
        // The glyph must be in the font, not a fallback box: a canvas measures the same character
        // in that font with a fallback and in that fallback alone. If the font lacked the glyph,
        // both would draw the fallback's box and measure the same.
        const ctx = document.createElement('canvas').getContext('2d')!;
        const ch = before.content.replace(/^"|"$/g, '');
        ctx.font = `${weight} 20px "${family}", serif`;
        const inFont = ctx.measureText(ch).width;
        ctx.font = `${weight} 20px serif`;
        const inFallback = ctx.measureText(ch).width;
        const face = [...document.fonts].find(
            (f) => f.family.replace(/"/g, '') === family && (f.weight === weight || (f.weight === 'normal' && weight === '400')),
        );
        return {
            markup: el.tagName === 'I' ? 'fa-i' : 'admin-font-span',
            content: before.content,
            fontFamily: before.fontFamily,
            fontWeight: weight,
            // The upstream fix turns the icon upside down for an open group instead of swapping the glyph
            transform: getComputedStyle(el).transform,
            width: box.width,
            height: box.height,
            glyphInFont: inFont !== inFallback,
            faceStatus: face?.status ?? 'missing',
        };
    });
}

/** Left edge of a row's icon and text, for the indent checks. */
async function edges(row: Locator) {
    const icon = await row.locator('.menu__icon').boundingBox();
    const text = await row.locator('.text').boundingBox();
    return { icon: icon!.x, text: text?.x ?? 0 };
}

/** Collapse the sidebar with the admin's own button and move the mouse off the menu. */
async function collapseSidebar(page: Page) {
    await page.locator('.cms-panel-toggle__button').click();
    await expect(page.locator('.cms-menu')).toHaveClass(/(^|\s)collapsed(\s|$)/);
    await page.mouse.move(800, 600);
}

test('the CDN stylesheet of grouped-cms-menu is off on this host', async ({ page }) => {
    // Fixture sanity: with that stylesheet on, its own Font Awesome would draw the chevron and the
    // checks below would prove nothing about admintweaks' font.
    await openMenu(page);
    const sheets = await page.locator('link[rel="stylesheet"]').evaluateAll((ls) => ls.map((l) => (l as HTMLLinkElement).href));
    expect(sheets.filter((h) => /fontawesome/i.test(h)), 'no Font Awesome stylesheet in the CMS').toEqual([]);
    expect(
        sheets.some((h) => h.includes('silverstripe-admintweaks/client/dist/css/admintweaks-grouped-cms-menu.css')),
        'admintweaks requires its grouped-cms-menu stylesheet while that module is installed',
    ).toBe(true);
});

test('closed group: the chevron-down glyph is drawn from FA 7 Free', async ({ page }) => {
    const group = await openMenu(page);
    // The fixture admin is not in the group, so the group starts closed
    await expect(group).not.toHaveClass(/(^|\s)opened(\s|$)/);
    const c = await chevron(group);
    if (c.markup === 'fa-i') {
        // xd 1.0.0: admintweaks draws the chevron
        expect(c.content, 'chevron-down').toBe('"\uf078"');
        expect(c.fontFamily).toMatch(/^"?FA 7 Free"?$/);
        expect(c.fontWeight, 'the solid face: chevrons are solid-only in Font Awesome Free').toBe('900');
        expect(c.faceStatus, "admintweaks' FA 7 Free solid face is loaded").toBe('loaded');
    } else {
        // The upstream fix: the admin's own icon font draws it
        expect(c.content, 'a glyph, not an empty ::before').not.toMatch(/^(none|normal|""|)$/);
        expect(c.fontFamily).toMatch(/^"?silverstripe"?/);
        expect(c.faceStatus, "the admin's icon font is loaded").toBe('loaded');
    }
    expect(c.glyphInFont, 'the font has the glyph (not a fallback box)').toBe(true);
    expect(c.width, 'the chevron has a width').toBeGreaterThan(4);
    expect(c.height, 'the chevron has a height').toBeGreaterThan(4);
});

test('open group: the chevron-up glyph is drawn from FA 7 Free, not an empty box', async ({ page }) => {
    const group = await openMenu(page);
    const closed = await chevron(group);
    await group.locator(':scope > .cms-menu__group-toggle').click();
    await expect(group).toHaveClass(/(^|\s)opened(\s|$)/);
    const c = await chevron(group);
    if (c.markup === 'fa-i') {
        // xd 1.0.0: admintweaks swaps in chevron-up from FA 7 Free
        expect(c.content, 'chevron-up').toBe('"\uf077"');
        expect(c.fontFamily).toMatch(/^"?FA 7 Free"?$/);
        expect(c.fontWeight).toBe('900');
        expect(c.faceStatus).toBe('loaded');
    } else {
        // The upstream fix: the same glyph, turned upside down (polled: a .15s transition)
        expect(c.fontFamily).toMatch(/^"?silverstripe"?/);
        expect(c.faceStatus).toBe('loaded');
        await expect
            .poll(async () => (await chevron(group)).transform, { message: 'the open chevron is turned, unlike the closed one' })
            .not.toBe(closed.transform);
    }
    expect(c.glyphInFont, 'the font has the glyph (not a fallback box)').toBe(true);
    expect(c.width).toBeGreaterThan(4);
    expect(c.height).toBeGreaterThan(4);
});

test('the toggle is as tall as a menu row (52px)', async ({ page }) => {
    const group = await openMenu(page);
    const toggle = await group.locator(':scope > .cms-menu__group-toggle').boundingBox();
    // An ungrouped single-line row: the admin's 16px + 20px line + 16px
    const row = await page.locator('.cms-menu__list > li:not(.cms-menu__group) > a').first().boundingBox();
    expect(Math.round(row!.height), 'an admin menu row').toBe(52);
    expect(Math.round(toggle!.height), 'the group toggle').toBe(52);
    // Placed at the top of the group's row, so the chevron's centre is the title's first-line centre
    const head = await group.locator(':scope > a').boundingBox();
    expect(Math.round(toggle!.y)).toBe(Math.round(head!.y));
});

test('expanded sidebar: group items indent icon and text by 24px', async ({ page }) => {
    const group = await openMenu(page);
    await group.locator(':scope > .cms-menu__group-toggle').click();
    await expect(group).toHaveClass(/(^|\s)opened(\s|$)/);
    // Against the group's own row, which sits in the same (bordered) open group. Polled: the admin
    // animates a menu row's padding (transition: padding .3s), so the open group's rows are still
    // moving right after the click.
    const head = group.locator(':scope > a');
    const item = group.locator('.cms-menu__group-items li a').first();
    const indent = async () => {
        const [h, i] = [await edges(head), await edges(item)];
        return { icon: Math.round(i.icon - h.icon), text: Math.round(i.text - h.text) };
    };
    await expect.poll(indent, { message: 'icon and text indent' }).toEqual({ icon: 24, text: 24 });
});

test('collapsed sidebar: group items keep the admin column, and the toggle is hidden', async ({ page }) => {
    const group = await openMenu(page);
    await group.locator(':scope > .cms-menu__group-toggle').click();
    await expect(group).toHaveClass(/(^|\s)opened(\s|$)/);
    await collapseSidebar(page);

    // The toggle would cover the group's icon in the 60px column; the items open on hover instead
    await expect(group.locator(':scope > .cms-menu__group-toggle')).toBeHidden();

    // Hover pops the items out (the module's own rule); they keep the admin's icon column
    await group.hover();
    const firstItem = group.locator('.cms-menu__group-items li a').first();
    await expect(firstItem).toBeVisible();
    // Polled, as above: collapsing animates the rows' padding too
    const head = group.locator(':scope > a');
    await expect
        .poll(async () => Math.round((await edges(firstItem)).icon - (await edges(head)).icon), {
            message: 'no icon indent in the collapsed sidebar',
        })
        .toBe(0);
    // The admin's collapsed values, untouched by the expanded-only indent
    expect(await firstItem.evaluate((a) => getComputedStyle(a).paddingLeft)).toBe('15px');
    expect(await firstItem.locator('.menu__icon').evaluate((s) => getComputedStyle(s).left)).toBe('19px');
});
