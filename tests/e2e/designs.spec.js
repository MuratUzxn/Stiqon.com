import { test, expect, cli, accessibilityViolations, logInAsAdministrator } from './fixtures.js';

/**
 * The register "Design" beside "Produkte": the header names the two registers
 * on every page and marks the one a page belongs to; the list of designs
 * filters by links; a design is shown only once it is published, has its
 * preview image and is released; its media ("Werbemittel") are the shop's
 * areas. The test site has eight example designs – stickers, flyers, a poster
 * and a shirt –, one published without release ("Herbstmarkt") and one
 * released without its picture ("Kaffeepause") – see tools/dev/example-designs.php.
 */

const shown = ['Neu eröffnet', 'Große Eröffnung', 'Konfetti', 'Gartenfest', 'Prozente', 'Wochenangebot', 'Sommerkonzert', 'Eröffnungsteam'];
const shownNames = ['neu-eroeffnet', 'grosse-eroeffnung', 'konfetti', 'gartenfest', 'prozente', 'wochenangebot', 'sommerkonzert', 'eroeffnungsteam'].map((name) => `beispiel-${name}`);
const kept = ['Herbstmarkt', 'Kaffeepause'];

const cards = (page) => page.locator('section[aria-labelledby="alle-designs"] li');
const titles = (page) => cards(page).locator('h3');

/**
 * The registers as the header has them: [label, aria-current]. The bar's and
 * the phones' row below it – both "Hauptnavigation", only one exposed at a
 * width – are read both, and must agree. The phone's menu leaves them to that
 * row: none of its links is named after a register or leads where one does.
 */
async function registers(page) {
    const navigations = page.locator('header nav[aria-label="Hauptnavigation"]');
    const read = (links) => links.evaluateAll((elements) => elements.map((link) => [link.textContent.trim(), link.getAttribute('aria-current')]));

    await expect(navigations).toHaveCount(2);

    const bar = await read(navigations.nth(0).locator('a'));

    expect(await read(navigations.nth(1).locator('a'))).toEqual(bar);

    const targets = await navigations.nth(0).locator('a').evaluateAll((links) => links.map((link) => link.href));
    const menu = await page.locator('header nav[aria-label="Menü"] a').evaluateAll((links) => links.map((link) => [link.textContent.trim(), link.href]));

    expect(menu.length).toBeGreaterThan(0);
    expect(menu.filter(([label, href]) => bar.some(([register]) => register === label) || targets.includes(href))).toEqual([]);

    return bar;
}

/** Ids of the example designs, by their address. */
function designId(name) {
    return cli('post', 'list', '--post_type=stiqon_design', `--name=${name}`, '--post_status=any', '--field=ID');
}

/** Releases a design as the box in the administration does: for the picture it has now. */
function release(id) {
    cli('post', 'meta', 'update', id, '_stiqon_design_released', cli('post', 'meta', 'get', id, '_thumbnail_id'));
}

/** A number no post and no term has on the test site. */
const missing = 999999999;

/**
 * What WordPress' interface answers to a request: its status, every header but
 * the date – the methods it says the address allows, the totals of a list,
 * the addresses of its further pages – and the body: all that could tell one
 * number from another. Where the interface repeats the request – in the
 * addresses of a list's further pages ("Link"), also inside an envelope
 * (?_envelope) –, the number the request named comes back, as it does for a
 * number that does not exist; there it is put in its place.
 *
 * @param {string|number|undefined} number  the number the request named
 */
async function answer(request, method, path, number = undefined) {
    const response = await request.fetch(path, { method, maxRedirects: 0 });
    const { date, ...headers } = response.headers();
    const echoed = (value) => (number === undefined ? value : value.replace(new RegExp(`=${number}(?![0-9])`, 'g'), '=<asked>'));

    return { status: response.status(), headers: Object.fromEntries(Object.entries(headers).map(([name, value]) => [name, echoed(value)])), body: echoed(await response.text()) };
}

/**
 * A post's comments in WordPress' interface: the list – on further pages, too,
 * and in an envelope, where it repeats the request –, among other numbers, and
 * a new comment. The last two answer alike whatever the shop does – WordPress
 * refuses a visitor's comment before it reads the post, and names no methods
 * for the list (OPTIONS) – and stay as controls; a customer's new comment is
 * compared in the test of a customer.
 */
const comments = (number) => [
    ['GET', `/wp-json/wp/v2/comments?post=${number}`],
    ['GET', `/wp-json/wp/v2/comments?post=${number}&page=2`],
    ['GET', `/wp-json/wp/v2/comments?post=${number}&page=3`],
    ['GET', `/wp-json/wp/v2/comments?post=${number}&per_page=1`],
    ['GET', `/wp-json/wp/v2/comments?post=${number}&_envelope=1`],
    ['GET', `/wp-json/wp/v2/comments?post=${number}&page=2&_envelope=1`],
    ['GET', `/wp-json/wp/v2/comments?post[]=${number}&post[]=${missing - 1}&page=2`],
    ['GET', `/?rest_route=/wp/v2/comments&post=${number}&page=2`],
    ['HEAD', `/wp-json/wp/v2/comments?post=${number}&page=2`],
    ['OPTIONS', `/wp-json/wp/v2/comments?post=${number}`],
    ['POST', `/wp-json/wp/v2/comments?post=${number}`],
];

/** Every list of terms in WordPress' interface – of every taxonomy it has –, asked for the terms of a post. */
async function termsOf(request, number) {
    const taxonomies = Object.values(await (await request.get('/wp-json/wp/v2/taxonomies')).json());

    return [
        ...taxonomies.map(({ rest_namespace: space, rest_base: base }) => ['GET', `/wp-json/${space}/${base}?post=${number}`]),
        ['HEAD', `/wp-json/wp/v2/categories?post=${number}`],
        ['OPTIONS', `/wp-json/wp/v2/categories?post=${number}`],
        ['GET', `/?rest_route=/wp/v2/Tags&post=${number}`],
    ];
}

/**
 * What the shop's pages answer to a request: its status, every header but the
 * date, and the body. What the request named itself – a number, a name – may
 * come back in a header, where WordPress forwards to the address asked for,
 * tidied up; it does so for one that does not exist as well. There it is put
 * in its place, so that the answers to two requests compare.
 *
 * @param {string[]} own  what the request named, as it comes back: "=<number>" or a name
 */
async function visit(request, method, path, own, form = undefined) {
    const response = await request.fetch(path, { method, form, maxRedirects: 0 });
    const { date, ...headers } = response.headers();
    const echoed = (value) => own.reduce((text, named) => text.replaceAll(named, '<asked>'), value);

    return { status: response.status(), headers: Object.fromEntries(Object.entries(headers).map(([name, value]) => [name, echoed(value)])), body: await response.text() };
}

/**
 * Asks pairs of requests – one about what the shop keeps back, one about what
 * does not exist – all at once, as the site answers several side by side, and
 * expects the two answers of each pair to be the same. Returns the first of
 * each.
 *
 * @param {Array<[string, () => Promise<unknown>, () => Promise<unknown>]>} pairs  a label, and how to ask each
 */
async function alike(pairs) {
    const answers = await Promise.all(pairs.map(([, kept, none]) => Promise.all([kept(), none()])));

    answers.forEach(([told, unknown], index) => expect(told, pairs[index][0]).toEqual(unknown));

    return answers.map(([told]) => told);
}

// The areas of the shop in the order of the navigation (stiqon_area_definitions() in the theme).
const areas = ['Sticker', 'Flyer', 'Visitenkarten', 'Karten', 'Briefpapier', 'Broschüren', 'Plakate', 'Kalender', 'Werbetechnik', 'Verpackungen', 'Textilien', 'Werbeartikel'];

const noScroll = (page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

/** Whether what lies at the middle of an element is the element itself, and not something over it. */
const uncovered = (locator) => locator.evaluate((element) => {
    const box = element.getBoundingClientRect();
    const top = document.elementFromPoint(box.left + box.width / 2, box.top + box.height / 2);

    return top === element || element.contains(top);
});

/** The contrast of two colours as WCAG reckons it, from what the browser computed for them ("rgb(26, 22, 19)"). */
function contrast(one, other) {
    const luminance = (colour) => {
        const [red, green, blue] = colour.match(/[\d.]+/g).slice(0, 3).map((value) => {
            const channel = Number(value) / 255;

            return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
        });

        return 0.2126 * red + 0.7152 * green + 0.0722 * blue;
    };
    const [darker, lighter] = [luminance(one), luminance(other)].sort((a, b) => a - b);

    return (lighter + 0.05) / (darker + 0.05);
}

/** A ground as it shows on another, opaque one: laid over it with its alpha ("rgba(255, 255, 255, 0.08)" on white is white). */
function over(colour, ground) {
    const [red, green, blue, alpha = 1] = colour.match(/[\d.]+/g).map(Number);
    const below = ground.match(/[\d.]+/g).map(Number);

    return `rgb(${[red, green, blue].map((value, index) => Math.round(value * alpha + below[index] * (1 - alpha))).join(', ')})`;
}

/** How many of the media chips stand on each line, from the top. */
const chipLines = (page) => page.getByRole('group', { name: 'Werbemittel' }).getByRole('link').evaluateAll((links) => {
    const lines = new Map();

    for (const link of links) {
        const top = Math.round(link.getBoundingClientRect().top);

        lines.set(top, (lines.get(top) ?? 0) + 1);
    }

    return [...lines.entries()].sort(([a], [b]) => a - b).map(([, count]) => count);
});

test.describe('the registers in the header', () => {
    test.use({ expectedStatuses: [404] });

    const pages = [
        ['/', [['Design', null], ['Produkte', 'page']]],
        ['/sticker/', [['Design', null], ['Produkte', 'true']]],
        ['/produkt/runde-sticker/', [['Design', null], ['Produkte', 'true']]],
        ['/?s=folie', [['Design', null], ['Produkte', 'true']]],
        ['/warenkorb/', [['Design', null], ['Produkte', 'true']]],
        ['/kasse/', [['Design', null], ['Produkte', 'true']]],
        ['/mein-konto/', [['Design', null], ['Produkte', 'true']]],
        // A search started on the list of designs shows the shop's results page.
        ['/design/?s=Herbstmarkt', [['Design', null], ['Produkte', 'true']]],
        ['/design/', [['Design', 'page'], ['Produkte', null]]],
        // A filter nobody can choose is no filter: still the start of the register.
        ['/design/?werbemittel=plakat', [['Design', 'page'], ['Produkte', null]]],
        ['/design/?werbemittel=flyer', [['Design', 'true'], ['Produkte', null]]],
        ['/design/beispiel-neu-eroeffnet/', [['Design', 'true'], ['Produkte', null]]],
        // Pages of neither register.
        ['/impressum/', [['Design', null], ['Produkte', null]]],
        ['/gibt-es-nicht/', [['Design', null], ['Produkte', null]]],
    ];

    for (const [path, expected] of pages) {
        test(`${path} marks its register`, async ({ page }) => {
            await page.goto(path);

            expect(await registers(page)).toEqual(expected);
        });
    }

    test('are the "Hauptnavigation" at every width, and the phone\'s menu is the "Menü"', async ({ page, isMobile }) => {
        for (const width of isMobile ? [360, 390] : [1440, 820]) {
            await page.setViewportSize({ width, height: 800 });
            await page.goto('/sticker/');

            // One navigation of that name is exposed, and it is the one that holds the registers.
            const main = page.getByRole('navigation', { name: 'Hauptnavigation', exact: true });

            await expect(main, `${width} px`).toHaveCount(1);
            await expect(main.getByRole('link'), `${width} px`).toHaveText(['Design', 'Produkte']);

            if (isMobile) {
                await expect(page.getByRole('navigation', { name: 'Menü' })).toHaveCount(0);
                await page.locator('header summary').click();
                await expect(page.getByRole('navigation', { name: 'Menü', exact: true })).toBeVisible();
                await expect(page.getByRole('navigation', { name: 'Menü' }).getByRole('link', { name: 'Werbeartikel' })).toBeVisible();
            } else {
                await expect(page.locator('header nav[aria-label="Menü"]')).toBeHidden();
            }
        }
    });

    test('mark the area of a product, as its path does, inside the register', async ({ page, isMobile }) => {
        await page.goto('/produkt/runde-sticker/');
        await expect(page.getByRole('navigation', { name: 'Pfad' }).getByRole('link')).toHaveText(['Start', 'Sticker']);

        // In the row of areas – underlined like the area's own page – and in the menu, in ink, the one link
        // the menu marks. "true", not "page": the page is the product's, inside its area.
        const row = page.locator('header nav[aria-label="Bereiche"] a[aria-current]');
        const menu = page.locator('header details nav a[aria-current]');

        await expect(row).toHaveText(['Sticker']);
        await expect(row).toHaveAttribute('aria-current', 'true');
        await expect(menu).toHaveText(['Sticker']);
        await expect(menu).toHaveAttribute('aria-current', 'true');

        if (isMobile) {
            await page.locator('header summary').click();

            // The two pins hold the mark to the look's rule for a choice made – a chosen chip, the open page of the
            // account –: ink, with paper lettering. The contrast after them, on both grounds as the browser computes
            // them, checks that the panel around the mark stays 3:1 from it: it fails if the panel turns dark.
            const [ink, paper] = await page.evaluate(() => [getComputedStyle(document.body).color, getComputedStyle(document.body).backgroundColor]);
            const ground = (locator) => locator.evaluate((element) => getComputedStyle(element).backgroundColor);

            await expect(menu).toHaveCSS('background-color', ink);
            await expect(menu).toHaveCSS('color', paper);

            const [mark, panel] = [await ground(menu), await ground(page.locator('header details > div'))];

            expect(contrast(mark, panel), `the mark ${mark} on the panel ${panel}`).toBeGreaterThanOrEqual(3);
        } else {
            await expect(row).toHaveCSS('text-decoration-line', 'underline');
        }

        // On the area's own page it is the page itself.
        await page.goto('/sticker/');
        await expect(row).toHaveText(['Sticker']);
        await expect(row).toHaveAttribute('aria-current', 'page');
    });

    test('mark none on the withdrawal form, a legal page like the others', async ({ page }) => {
        // Its address is the page Germanized uses, as for the footer's button.
        const path = cli('eval', 'echo wp_make_link_relative(eu_owb_get_withdrawal_page_permalink());');

        expect(path).toMatch(/^\/[a-z-]+\/$/);
        await page.goto(path);
        expect(await registers(page)).toEqual([['Design', null], ['Produkte', null]]);
        await expect(page.locator('header nav[aria-label="Bereiche"]')).toHaveCount(0);
    });

    test('lead to the start of each register, and the areas are a click away', async ({ page, isMobile }) => {
        await page.goto('/sticker/');

        // The registers: in the bar, and on a phone in the row of their own below it, which the menu does not repeat.
        const navigation = page.getByRole('navigation', { name: 'Hauptnavigation' });
        const menu = page.getByRole('navigation', { name: 'Menü' });
        // On wide screens the areas are the second row of "Produkte"; on a phone they are in the menu, which begins with them.
        const areaLinks = isMobile ? menu.getByRole('link').filter({ hasText: new RegExp(`^(${areas.join('|')})$`) }) : page.getByRole('navigation', { name: 'Bereiche' }).getByRole('link');
        const open = async () => {
            if (isMobile) {
                await page.locator('header summary').click();
            }
        };

        await open();

        // The registers' navigation names them and nothing else.
        await expect(navigation.getByRole('link')).toHaveText(['Design', 'Produkte']);

        if (isMobile) {
            // In the menu the areas come first, then the account.
            await expect(menu.getByRole('link')).toHaveText([...areas, 'Kundenkonto']);
        }

        await expect(areaLinks).toHaveText(areas);
        await expect(areaLinks.filter({ hasText: 'Sticker' })).toHaveAttribute('aria-current', 'page');
        await areaLinks.filter({ hasText: 'Plakate' }).click();
        await expect(page).toHaveURL(/\/plakate\/$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Plakate');
        await open();
        await expect(areaLinks.filter({ hasText: 'Plakate' })).toHaveAttribute('aria-current', 'page');
        await expect(areaLinks.filter({ hasText: 'Sticker' })).not.toHaveAttribute('aria-current');

        // On a phone the menu is open here: the row above it still leads to the registers.
        await navigation.getByRole('link', { name: 'Design' }).click();
        await expect(page).toHaveURL(/\/design\/$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Designs');

        // And without opening anything.
        await navigation.getByRole('link', { name: 'Produkte' }).click();
        await expect(page.getByRole('heading', { level: 1, name: 'Werbemittel, die haften bleiben.' })).toBeVisible();
    });

    // The row and the phone menu's title over the areas are each other's counterpart: where the row names the areas
    // of "Produkte", the menu has them under no title – the register stands in ink right above the open menu –;
    // where there is no row, the menu sets "Produkte" over them (the next test). Read open or closed, at any width.
    test('have the areas as the second row of "Produkte" only', async ({ page, isMobile }) => {
        const menu = page.locator('header nav[aria-label="Menü"]');
        const title = menu.getByRole('heading', { includeHidden: true });
        const titled = menu.getByRole('list', { name: 'Produkte', includeHidden: true });
        // The ids the header names an element after (aria-labelledby) that the page does not have. A list named after
        // a title that is not there reads as a list without a name, and axe only asks a person to review it.
        const missing = () => page.locator('header [aria-labelledby]').evaluateAll((elements) => elements
            .flatMap((element) => element.getAttribute('aria-labelledby').trim().split(/\s+/))
            .filter((id) => document.getElementById(id) === null));

        // The checkout needs something in the cart: an empty one sends the visitor back to the cart.
        await page.goto('/produkt/runde-sticker/');
        await page.getByRole('button', { name: 'In den Warenkorb' }).click();
        await expect(page.getByText('wurde Ihrem Warenkorb hinzugefügt')).toBeVisible();

        // Pages of "Produkte": the row is there – on a phone the menu holds the areas instead, under no title.
        for (const path of ['/', '/sticker/', '/produkt/runde-sticker/', '/?s=folie', '/design/?s=folie', '/warenkorb/', '/kasse/', '/mein-konto/']) {
            await page.goto(path);
            await expect(page, path).toHaveURL(new RegExp(`${path.replace(/[?]/g, '\\?')}$`));

            const row = page.locator('header nav[aria-label="Bereiche"]');

            await expect(row.getByRole('link', { includeHidden: true }), path).toHaveText(areas);

            if (!isMobile) {
                await expect(row, path).toBeVisible();
            }

            await expect(menu.getByRole('link', { includeHidden: true }).filter({ hasText: /^Werbeartikel$/ }), path).toHaveCount(1);
            await expect(title, path).toHaveCount(0);
            await expect(titled, path).toHaveCount(0);
            expect(await missing(), path).toEqual([]);
        }

        // "Design" and pages of no register: the first row stands alone. The menu still leads to every area, under "Produkte".
        for (const path of ['/design/', '/design/?werbemittel=flyer', '/design/beispiel-neu-eroeffnet/', '/impressum/', '/gibt-es-nicht/']) {
            await page.goto(path);
            await expect(page.locator('header nav[aria-label="Bereiche"]'), path).toHaveCount(0);
            await expect(menu.getByRole('link', { includeHidden: true }).filter({ hasText: /^Werbeartikel$/ }), path).toHaveCount(1);
            await expect(title, path).toHaveText(['Produkte']);
            await expect(titled.getByRole('link', { includeHidden: true }), path).toHaveText(areas);
            expect(await missing(), path).toEqual([]);
        }
    });

    // Where "Produkte" is not the page's register, the row above the open menu has "Design" in ink, or neither
    // register, and areas share their names with the designs' filters (four with the test site's designs): "Flyer"
    // under "Design" could be taken for the flyers among the designs. So the menu titles its areas – quietly: the
    // look's label, set as over the columns of the design list, and neither a link nor a register nor a choice. A
    // heading that names the list, as the footer's titles name theirs. Its words stand on the line of the entries'
    // words, and the areas keep their two columns, only lower. The references' list is such a page too
    // (references.spec.js).
    test('title the menu\'s areas "Produkte" where that is not the page\'s register, quietly', async ({ page }) => {
        // A laptop at 400 % zoom has a phone's width (1560 / 4 = 390 px): the menu is there, too.
        await page.setViewportSize({ width: 390, height: 844 });

        const menu = page.getByRole('navigation', { name: 'Menü' });
        const open = async (path) => {
            await page.goto(path);
            await page.locator('header summary').click();
            await expect(menu, path).toBeVisible();
        };
        const hundredths = (value) => Math.round(value * 100) / 100;
        const columns = () => menu.locator('li a').evaluateAll((links) => links.map((link) => {
            const box = link.getBoundingClientRect();

            return [box.x, box.y, box.width, box.height];
        }));
        // Where an element's words begin, as the browser lays out its text.
        const words = (locator) => locator.evaluate((element) => {
            const range = document.createRange();

            range.selectNodeContents(element);

            return range.getBoundingClientRect().left;
        });
        const look = (locator) => locator.evaluate((element) => {
            const style = getComputedStyle(element);

            return { color: style.color, size: style.fontSize, weight: style.fontWeight, spacing: style.letterSpacing, line: style.lineHeight, decoration: style.textDecorationLine, ground: style.backgroundColor };
        });

        // The areas where they stand under no title: on a page of "Produkte".
        await open('/sticker/');

        const untitled = await columns();

        // The label over the columns of the design list.
        await page.goto('/design/');

        const label = await look(page.getByRole('navigation', { name: 'Designs entdecken' }).getByRole('heading', { name: 'Werbemittel' }));
        // The withdrawal form, a written page like the others: its address is the page Germanized uses.
        const withdrawal = cli('eval', 'echo wp_make_link_relative(eu_owb_get_withdrawal_page_permalink());');

        expect(withdrawal).toMatch(/^\/[a-z-]+\/$/);

        for (const path of ['/design/', '/design/?werbemittel=flyer', '/design/beispiel-neu-eroeffnet/', '/impressum/', withdrawal, '/gibt-es-nicht/']) {
            await open(path);

            const title = menu.getByRole('heading', { level: 2, name: 'Produkte', exact: true });
            const first = menu.getByRole('link', { name: areas[0], exact: true });

            await expect(title, path).toBeVisible();
            // It names the areas' list, and is nothing to choose: no link, no mark, its words alone; its id the page's only one.
            await expect(menu.getByRole('list', { name: 'Produkte', exact: true }).getByRole('link'), path).toHaveText(areas);
            await expect(menu.getByRole('link', { name: 'Produkte' }), path).toHaveCount(0);
            expect(await title.evaluate((element) => ({
                within: element.children.length,
                choice: element.closest('a, button, [aria-current]') !== null,
                id: document.querySelectorAll(`[id="${element.id}"]`).length,
            })), path).toEqual({ within: 0, choice: false, id: 1 });

            // Set as the design list's labels, and text on the panel's paper.
            const panel = await page.locator('header details > div').evaluate((element) => getComputedStyle(element).backgroundColor);

            expect(await look(title), path).toEqual(label);
            expect(contrast(label.color, panel), `${path}: ${label.color} on ${panel}`).toBeGreaterThanOrEqual(4.5);

            // Inside the panel, above the first line of areas, its words on the line of the entries' words.
            const [box, panelBox, firstBox] = [await title.boundingBox(), await page.locator('header details > div').boundingBox(), await first.boundingBox()];

            expect(box.y, path).toBeGreaterThanOrEqual(panelBox.y);
            expect(box.y + box.height, path).toBeLessThanOrEqual(firstBox.y);
            expect(hundredths(await words(title)), path).toBe(hundredths(await words(first)));

            // The two columns as under no title, one title lower: each area as wide and tall, where it was across.
            const titled = await columns();
            const lower = titled[0][1] - untitled[0][1];

            expect(lower, `${path}: how much lower the areas begin`).toBeGreaterThan(0);
            expect(titled.map(([x, y, width, height]) => [x, y - lower, width, height].map(hundredths)), path).toEqual(untitled.map((box) => box.map(hundredths)));
        }
    });

    // Nothing but the colour tells the current register from the other – the same words, weight and size, no
    // underline, no pill –, so the two colours keep 3:1 apart (WCAG 1.4.1), and the grey stays text on the paper
    // (4.5:1). The look's muted is 2.75:1 from its ink: too close for this. In the bar and in the phone's row alike.
    test('are set like the model\'s: the current one in ink, the other in a grey 3:1 apart from it', async ({ page }) => {
        for (const [path, current, other] of [['/design/', 'Design', 'Produkte'], ['/', 'Produkte', 'Design']]) {
            await page.goto(path);

            // Only one of the two navigations of that name is exposed at a width: the bar, or the phone's row.
            const navigation = page.getByRole('navigation', { name: 'Hauptnavigation' });
            const look = (name) => navigation.getByRole('link', { name }).evaluate((link) => {
                const style = getComputedStyle(link);

                return { color: style.color, weight: style.fontWeight, size: style.fontSize, line: style.textDecorationLine, ground: style.backgroundColor };
            });
            const [here, there] = [await look(current), await look(other)];
            const ink = await page.evaluate(() => getComputedStyle(document.body).color);
            const paper = await page.locator('header').evaluate((header) => getComputedStyle(header).backgroundColor);

            expect(here.color, path).toBe(ink);
            // Set alike in all but the colour, and neither underlined nor on a pill.
            expect({ ...there, color: null }, path).toEqual({ ...here, color: null });
            expect(here, path).toMatchObject({ line: 'none', ground: 'rgba(0, 0, 0, 0)' });
            expect(contrast(here.color, there.color), `${path}: ${current} ${here.color}, ${other} ${there.color}`).toBeGreaterThanOrEqual(3);
            expect(contrast(there.color, paper), `${path}: ${other} on ${paper}`).toBeGreaterThanOrEqual(4.5);
        }
    });

    // In forced colours – a contrast theme of the system – the browser sets every link in one colour and every
    // ground in its canvas: the registers' ink and grey become one, and the menu's ink field is gone. There, and
    // only there, the current register is underlined, as the areas' row marks the current area, and the menu's
    // mark takes the system's colours for a selection: its ground apart from the panel's, its words from the others'.
    // It keeps them as its own: left to the browser, its words would lie on a plate in the canvas colour – a white
    // box in a light theme – and vanish, which no computed colour shows. Its focus ring is then the one the browser
    // gives every other entry, not the look's ink, unseen on a dark theme's canvas.
    test('stay apart in forced colours: the current one underlined, the menu\'s mark in the colours of a selection', async ({ page, isMobile }) => {
        await page.emulateMedia({ forcedColors: 'active' });
        await page.goto('/sticker/');

        const navigation = page.getByRole('navigation', { name: 'Hauptnavigation' });

        await expect(navigation.getByRole('link', { name: 'Produkte' })).toHaveCSS('text-decoration-line', 'underline');
        await expect(navigation.getByRole('link', { name: 'Design' })).toHaveCSS('text-decoration-line', 'none');

        if (isMobile) {
            await page.locator('header summary').click();

            const menu = page.getByRole('navigation', { name: 'Menü' });
            const look = (locator) => locator.evaluate((element) => ({ ground: getComputedStyle(element).backgroundColor, words: getComputedStyle(element).color, own: getComputedStyle(element).forcedColorAdjust }));
            const ring = (locator) => locator.evaluate((element) => getComputedStyle(element).outlineColor);
            const [marked, flyer] = [menu.locator('a[aria-current]'), menu.getByRole('link', { name: 'Flyer', exact: true })];
            const [mark, other, panel] = [await look(marked), await look(flyer), await look(page.locator('header details > div'))];

            expect(mark.ground, `the mark on the panel ${panel.ground}`).not.toBe(panel.ground);
            expect(mark.words, `the mark's words beside an area's ${other.words}`).not.toBe(other.words);
            expect(mark.own, 'the mark keeps its colours from the browser').toBe('none');

            // The mark is the first entry, Flyer the second: by keyboard, as a focus ring shows.
            await page.keyboard.press('Tab');
            await expect(marked).toBeFocused();

            const markRing = await ring(marked);

            await page.keyboard.press('Tab');
            await expect(flyer).toBeFocused();
            expect(markRing, 'the mark\'s focus ring').toBe(await ring(flyer));
        }
    });

    test('work without JavaScript', async ({ browser, baseURL, isMobile }) => {
        const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport: isMobile ? { width: 390, height: 844 } : { width: 1440, height: 900 } });
        const page = await context.newPage();

        await page.goto('/flyer/');
        expect(await registers(page)).toEqual([['Design', null], ['Produkte', 'true']]);

        // The areas lead among themselves: the header's row, and on a phone the menu.
        if (isMobile) {
            await page.locator('header summary').click();
            await page.getByRole('navigation', { name: 'Menü' }).getByRole('link', { name: 'Textilien' }).click();
        } else {
            await page.getByRole('navigation', { name: 'Bereiche' }).getByRole('link', { name: 'Textilien' }).click();
        }

        await expect(page).toHaveURL(/\/textilien\/$/);

        if (isMobile) {
            await page.locator('header summary').click();
        }

        await page.getByRole('navigation', { name: 'Hauptnavigation' }).getByRole('link', { name: 'Design' }).click();
        await expect(page).toHaveURL(/\/design\/$/);
        expect(await registers(page)).toEqual([['Design', 'page'], ['Produkte', null]]);

        await context.close();
    });

    for (const width of [360, 375, 390]) {
        test(`stand in a row of their own on a phone of ${width} px, without scrolling sideways`, async ({ page, isMobile }) => {
            test.skip(!isMobile, 'Phone width.');

            await page.setViewportSize({ width, height: 812 });

            for (const path of ['/', '/design/', '/design/beispiel-neu-eroeffnet/', '/sticker/', '/design/?werbemittel=flyer&anlass=feier']) {
                await page.goto(path);
                expect(await noScroll(page), path).toBe(0);

                // Every page names both registers, without opening the menu, with room for a finger.
                const row = page.getByRole('navigation', { name: 'Hauptnavigation' });

                for (const name of ['Design', 'Produkte']) {
                    const link = row.getByRole('link', { name });

                    await expect(link, path).toBeVisible();
                    expect((await link.boundingBox()).height, `${path} ${name}`).toBeGreaterThanOrEqual(44);
                }

                await page.locator('header summary').click();

                // Open, the menu does not repeat them: they stay in their row, in sight above it.
                const menu = page.getByRole('navigation', { name: 'Menü' });

                await expect(menu, path).toBeVisible();
                await expect(menu.getByRole('link', { name: /^(Design|Produkte)$/ }), path).toHaveCount(0);

                for (const name of ['Design', 'Produkte']) {
                    expect(await uncovered(row.getByRole('link', { name })), `${path} open, ${name}`).toBe(true);
                }

                expect(await noScroll(page), path).toBe(0);
            }
        });
    }

    test('are left out of the menu, which begins with the areas, two to a line', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'The menu only exists on small screens.');

        await page.goto('/design/');
        await page.locator('header summary').click();

        const menu = page.getByRole('navigation', { name: 'Menü' });

        // The registers stand in their row only, both of them, above the open menu. The menu links to neither –
        // the title "Produkte" over its areas here is no link –, and on a page that is no area's it marks nothing.
        await expect(menu).toBeVisible();
        await expect(page.getByRole('navigation', { name: 'Hauptnavigation' }).getByRole('link')).toHaveText(['Design', 'Produkte']);
        await expect(menu.getByRole('link', { name: /^(Design|Produkte)$/ })).toHaveCount(0);
        await expect(menu.locator('a[aria-current]')).toHaveCount(0);

        // The areas first, in their order.
        expect((await menu.getByRole('link').allTextContents()).map((text) => text.trim()).slice(0, areas.length)).toEqual(areas);

        // Two to a line, in two columns: the left one where the account's line begins – not set in under their
        // title –, each line below the one before. The account, one to a line, is as wide as an
        // area: marked, an entry across the whole panel read as its button (references.spec.js).
        const boxes = await Promise.all(areas.map((name) => menu.getByRole('link', { name, exact: true }).boundingBox()));
        const account = await menu.getByRole('link', { name: 'Kundenkonto' }).boundingBox();

        expect(Math.round(account.width), 'Kundenkonto').toBe(Math.round(boxes[0].width));

        for (let line = 0; line < areas.length / 2; line++) {
            const [left, right] = [boxes[2 * line], boxes[2 * line + 1]];

            expect(left.x, areas[2 * line]).toBe(account.x);
            expect(right.x, areas[2 * line + 1]).toBe(boxes[1].x);
            expect(right.x, areas[2 * line + 1]).toBeGreaterThanOrEqual(left.x + left.width);
            expect(right.y, areas[2 * line + 1]).toBe(left.y);

            if (line > 0) {
                expect(left.y, areas[2 * line]).toBeGreaterThanOrEqual(boxes[2 * line - 2].y + boxes[2 * line - 2].height);
            }
        }

        // Inside the window, each with room for a finger.
        for (const name of areas) {
            const area = menu.getByRole('link', { name, exact: true });

            await expect(area).toBeInViewport({ ratio: 1 });
            expect((await area.boundingBox()).height, name).toBeGreaterThanOrEqual(44);
        }
    });

    test('the footer leads into both', async ({ page }) => {
        await page.goto('/impressum/');

        const overview = page.getByRole('navigation', { name: 'Übersicht' });

        await expect(overview.getByRole('link')).toHaveText(['Designs', ...areas]);

        // "Designs" on a line of its own above the areas, which pair up as in the phone's menu: Sticker | Flyer.
        const box = async (name) => overview.getByRole('link', { name, exact: true }).boundingBox();
        const [designs, sticker, flyer, cards] = [await box('Designs'), await box('Sticker'), await box('Flyer'), await box('Visitenkarten')];

        expect(designs.y + designs.height).toBeLessThanOrEqual(sticker.y + 1);
        expect(Math.round(flyer.y)).toBe(Math.round(sticker.y));
        expect(flyer.x).toBeGreaterThan(sticker.x);
        expect(cards.y).toBeGreaterThan(sticker.y);
        expect(Math.round(cards.x)).toBe(Math.round(sticker.x));

        for (const link of await overview.getByRole('link').all()) {
            expect((await link.boundingBox()).height).toBeGreaterThanOrEqual(44);
        }

        await overview.getByRole('link', { name: 'Designs' }).click();
        await expect(page).toHaveURL(/\/design\/$/);
    });
});

test.describe('the list of designs', () => {
    test('shows the designs that are released, newest first, and what they can be filtered by', async ({ page }) => {
        const response = await page.goto('/design/');

        expect(response.status()).toBe(200);
        await expect(page).toHaveTitle(/^Designs – Stiqon/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Designs');
        await expect(page.getByText('Vorlagen für Ihre Werbemittel. Probieren Sie jedes Design auf unseren Produkten aus.')).toBeVisible();
        await expect(titles(page)).toHaveText(shown);

        for (const title of kept) {
            await expect(page.locator('body')).not.toContainText(title);
        }

        // Below the title, medium and occasion – the card's link is the title alone.
        await expect(cards(page).first()).toContainText('Sticker · Eröffnung');
        await expect(cards(page).first().getByRole('link')).toHaveText('Neu eröffnet');

        const explore = page.getByRole('navigation', { name: 'Designs entdecken' });

        await expect(explore.getByRole('heading')).toHaveText(['Werbemittel', 'Anlässe']);
        // The media in the order of the areas, the occasions by name.
        await expect(explore.getByRole('link')).toHaveText(['Sticker', 'Flyer', 'Plakate', 'Textilien', 'Eröffnung', 'Feier', 'Rabattaktion']);
        await expect(explore.getByRole('link', { name: 'Feier' })).toHaveAttribute('href', /\/design\/\?anlass=feier$/);

        await expect(page.getByRole('group', { name: 'Werbemittel' }).getByRole('link')).toHaveText(['Alle', 'Sticker', 'Flyer', 'Plakate', 'Textilien']);
        await expect(page.getByRole('group', { name: 'Anlass' }).getByRole('link')).toHaveText(['Alle Anlässe', 'Eröffnung', 'Feier', 'Rabattaktion']);
        await expect(page.getByRole('group', { name: 'Werbemittel' }).getByRole('link', { name: 'Alle' })).toHaveAttribute('aria-current', 'page');
        await expect(page.getByText('Beispieldesigns für die Entwicklung.')).toBeVisible();

        // The pictures arrive, from this shop's own address (the guard on every test sees to that).
        for (const image of await cards(page).locator('img').all()) {
            await image.scrollIntoViewIfNeeded();
            await expect.poll(() => image.evaluate((element) => element.complete && element.naturalWidth > 0)).toBe(true);
            await expect(image).toHaveAttribute('alt', '');
        }
    });

    test('filters by links, without JavaScript, and keeps the other filter', async ({ browser, baseURL, isMobile }) => {
        const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport: isMobile ? { width: 390, height: 844 } : { width: 1440, height: 900 } });
        const page = await context.newPage();
        const media = page.getByRole('group', { name: 'Werbemittel' });
        const occasions = page.getByRole('group', { name: 'Anlass' });

        await page.goto('/design/');
        await media.getByRole('link', { name: 'Flyer' }).click();
        await expect(page).toHaveURL(/\/design\/\?werbemittel=flyer$/);

        // Every occasion keeps the medium, and with none chosen "Alle Anlässe" is the current one.
        for (const href of await occasions.getByRole('link').evaluateAll((links) => links.map((link) => link.getAttribute('href')))) {
            expect(href).toContain('werbemittel=flyer');
        }

        await expect(occasions.getByRole('link', { name: 'Alle Anlässe' })).toHaveAttribute('aria-current', 'page');
        // The filters are one landmark, the count says what they leave – on a phone, too.
        await expect(page.getByRole('navigation', { name: 'Designs filtern' })).toBeVisible();
        await expect(page.getByText('3 Designs')).toBeVisible();
        await expect(titles(page)).toHaveText(['Große Eröffnung', 'Gartenfest', 'Wochenangebot']);
        await expect(media.getByRole('link', { name: 'Flyer' })).toHaveAttribute('aria-current', 'page');
        await expect(media.getByRole('link', { name: 'Alle' })).not.toHaveAttribute('aria-current', 'page');

        await occasions.getByRole('link', { name: 'Feier' }).click();
        await expect(page).toHaveURL(/\/design\/\?(?=.*werbemittel=flyer)(?=.*anlass=feier)/);
        await expect(titles(page)).toHaveText(['Gartenfest']);
        await expect(occasions.getByRole('link', { name: 'Feier' })).toHaveAttribute('aria-current', 'page');

        await media.getByRole('link', { name: 'Alle' }).click();
        await expect(page).toHaveURL(/\/design\/\?anlass=feier$/);
        await expect(titles(page)).toHaveText(['Konfetti', 'Gartenfest', 'Sommerkonzert']);

        // A medium of another area, too.
        await media.getByRole('link', { name: 'Plakate' }).click();
        await expect(page).toHaveURL(/\/design\/\?(?=.*werbemittel=plakate)(?=.*anlass=feier)/);
        await expect(titles(page)).toHaveText(['Sommerkonzert']);

        // The explore block stands on the list's start only; it leads to a filtered list, too.
        await expect(page.getByRole('navigation', { name: 'Designs entdecken' })).toHaveCount(0);
        await page.goto('/design/');
        await page.getByRole('navigation', { name: 'Designs entdecken' }).getByRole('link', { name: 'Rabattaktion' }).click();
        await expect(page).toHaveURL(/\/design\/\?anlass=rabattaktion$/);
        await expect(titles(page)).toHaveText(['Prozente', 'Wochenangebot']);

        await context.close();
    });

    test('offers no choice that leads to an empty list, and keeps the current one', async ({ page }) => {
        const media = page.getByRole('group', { name: 'Werbemittel' });
        const occasions = page.getByRole('group', { name: 'Anlass' });

        // The only poster is for a party; the sales are a sticker and a flyer. Unshown designs count for nothing:
        // the unreleased "Herbstmarkt" becomes for a moment the poster of an opening, a pair no shown design has.
        // Were the pairs read from every published design, it would offer "Eröffnung" for posters, and lead to an empty list.
        const unreleased = designId('beispiel-herbstmarkt');

        cli('post', 'term', 'set', unreleased, 'stiqon_design_medium', 'plakate', '--by=slug');
        cli('post', 'term', 'set', unreleased, 'stiqon_design_occasion', 'eroeffnung', '--by=slug');

        try {
            await page.goto('/design/?werbemittel=plakate');
            await expect(occasions.getByRole('link')).toHaveText(['Alle Anlässe', 'Feier']);
            await expect(media.getByRole('link')).toHaveText(['Alle', 'Sticker', 'Flyer', 'Plakate', 'Textilien']);

            await page.goto('/design/?anlass=eroeffnung');
            await expect(media.getByRole('link')).toHaveText(['Alle', 'Sticker', 'Flyer', 'Textilien']);
        } finally {
            cli('post', 'term', 'set', unreleased, 'stiqon_design_medium', 'flyer', '--by=slug');
            cli('post', 'term', 'set', unreleased, 'stiqon_design_occasion', 'feier', '--by=slug');
        }

        await page.goto('/design/?anlass=rabattaktion');
        await expect(media.getByRole('link')).toHaveText(['Alle', 'Sticker', 'Flyer']);
        await expect(occasions.getByRole('link')).toHaveText(['Alle Anlässe', 'Eröffnung', 'Feier', 'Rabattaktion']);

        // Opened by its address all the same, an empty choice still names both of its entries as the current ones.
        await page.goto('/design/?werbemittel=plakate&anlass=eroeffnung');
        await expect(page.getByRole('main')).toContainText('Zu dieser Auswahl gibt es noch kein Design.');
        await expect(occasions.getByRole('link')).toHaveText(['Alle Anlässe', 'Eröffnung', 'Feier']);
        await expect(occasions.getByRole('link', { name: 'Eröffnung' })).toHaveAttribute('aria-current', 'page');
        await expect(media.getByRole('link')).toHaveText(['Alle', 'Sticker', 'Flyer', 'Plakate', 'Textilien']);
        await expect(media.getByRole('link', { name: 'Plakate' })).toHaveAttribute('aria-current', 'page');
    });

    test('keeps the occasions on one line on a phone of 360 px', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'Phone width.');

        await page.setViewportSize({ width: 360, height: 640 });
        await page.goto('/design/');

        const tabs = page.getByRole('group', { name: 'Anlass' }).getByRole('link');

        await expect(tabs).toHaveText(['Alle Anlässe', 'Eröffnung', 'Feier', 'Rabattaktion']);

        const boxes = await tabs.evaluateAll((links) => links.map((link) => link.getBoundingClientRect().toJSON()));

        // One line: a last tab alone below the others would read like a stray label.
        expect(new Set(boxes.map((box) => Math.round(box.top))).size).toBe(1);

        for (const box of boxes) {
            expect(box.height).toBeGreaterThanOrEqual(44);
            expect(box.right).toBeLessThanOrEqual(360);
        }

        expect(await noScroll(page)).toBe(0);
    });

    // The media chips wrap, so that every one of up to twelve stays in sight; but no chip is left alone on a
    // line of its own, the stray label the occasions' tabs avoid just below.
    test('sets the media chips in even lines on a phone of 360 px', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'Phone width.');

        await page.setViewportSize({ width: 360, height: 640 });

        for (const address of ['/design/', '/design/?werbemittel=plakate']) {
            await page.goto(address);

            const lines = await chipLines(page);

            expect(lines.reduce((sum, count) => sum + count, 0), address).toBe(5);
            expect(lines.length, address).toBe(2);
            expect(Math.min(...lines), `${address}: ${lines}`).toBeGreaterThan(1);
            expect(await noScroll(page), address).toBe(0);
        }
    });

    // In forced colours – a contrast theme of the system – the browser paints every ground in its canvas and sets
    // every link in one colour: the chosen chip's ink becomes the canvas, as the others' grey does, and the line
    // under the chosen occasion, a ground of its own, too. There the chosen chip takes the colours of a selection,
    // as the phone menu's mark does, and keeps them as its own – left to the browser, its words would lie on a plate
    // in the canvas colour –, and the occasion's line takes the colour of links. Compared as they show on the page.
    // Only the pill keeps its colours, not the link around it: the chosen chip's focus ring is the one the browser
    // gives every link, not the look's ink, unseen on a dark theme's canvas. Compared – style, colour and width –
    // with another chip's, the chosen occasion's and, as a change to the whole filter row would take those along
    // with it, the ring of a link outside the filters: the header's way home, the logo. Unlike the registers, it
    // has no class in common with the filters' links that sets words (text-action), no transition to read its ring
    // halfway through, and no colours of its own in forced colours.
    test('tells the chosen medium and occasion apart in forced colours', async ({ page }) => {
        await page.emulateMedia({ forcedColors: 'active' });
        await page.goto('/design/?werbemittel=flyer&anlass=eroeffnung');

        const media = page.getByRole('group', { name: 'Werbemittel' });
        const occasions = page.getByRole('group', { name: 'Anlass' });
        const ground = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
        // The chip is the link's pill inside it.
        const chip = (name) => media.getByRole('link', { name, exact: true }).evaluate((link) => {
            const style = getComputedStyle(link.firstElementChild);

            return { ground: style.backgroundColor, words: style.color, own: style.forcedColorAdjust };
        });

        await expect(media.getByRole('link', { name: 'Flyer' })).toHaveAttribute('aria-current', 'page');
        await expect(occasions.getByRole('link', { name: 'Eröffnung' })).toHaveAttribute('aria-current', 'page');

        const [chosen, other] = [await chip('Flyer'), await chip('Sticker')];

        expect(over(chosen.ground, ground), `the chosen chip's ground ${chosen.ground} beside another's ${other.ground}`).not.toBe(over(other.ground, ground));
        expect(over(chosen.ground, ground), `the chosen chip's ground ${chosen.ground} on the page's ${ground}`).not.toBe(ground);
        expect(chosen.words, 'the chosen chip\'s words beside another\'s').not.toBe(other.words);
        expect(chosen.own, 'the chosen chip keeps its colours from the browser').toBe('none');

        const line = await occasions.getByRole('link', { name: 'Eröffnung' }).evaluate((link) => getComputedStyle(link, '::after').backgroundColor);

        expect(over(line, ground), `the line under the chosen occasion, ${line}, on the page's ${ground}`).not.toBe(ground);

        // By keyboard, as a focus ring shows: from the link to the one before it and back.
        const ring = async (link) => {
            await link.focus();
            await page.keyboard.press('Shift+Tab');
            await page.keyboard.press('Tab');
            await expect(link).toBeFocused();

            return link.evaluate((element) => {
                const style = getComputedStyle(element);

                return { style: style.outlineStyle, colour: style.outlineColor, width: style.outlineWidth };
            });
        };
        const chosenRing = await ring(media.getByRole('link', { name: 'Flyer', exact: true }));

        expect(chosenRing, 'the chosen chip\'s focus ring').toMatchObject({ style: 'solid' });
        expect(parseFloat(chosenRing.width), 'the width of the chosen chip\'s focus ring').toBeGreaterThan(0);
        expect(chosenRing, 'the chosen chip\'s focus ring beside another\'s').toEqual(await ring(media.getByRole('link', { name: 'Sticker', exact: true })));
        expect(chosenRing, 'the chosen chip\'s focus ring beside the chosen occasion\'s').toEqual(await ring(occasions.getByRole('link', { name: 'Eröffnung', exact: true })));
        expect(chosenRing, 'the chosen chip\'s focus ring beside a link\'s outside the filters').toEqual(await ring(page.getByRole('banner').getByRole('link', { name: 'Stiqon – zur Startseite' })));
    });

    test('takes an unknown filter for none', async ({ page }) => {
        await page.goto('/design/?werbemittel=plakat&anlass=%3Cb%3E');

        await expect(titles(page)).toHaveText(shown);
        await expect(page.getByRole('group', { name: 'Werbemittel' }).getByRole('link', { name: 'Alle' })).toHaveAttribute('aria-current', 'page');
        expect(await page.content()).not.toContain('<b>');
    });

    test('a card is its whole surface, its link the title alone', async ({ page }) => {
        await page.goto('/design/');

        const card = cards(page).nth(1);
        const size = await card.boundingBox();

        await card.click({ position: { x: size.width / 2, y: size.height / 3 } });
        await expect(page).toHaveURL(/\/design\/beispiel-grosse-eroeffnung\/$/);
    });

    test('passes the checks of the shop\'s own pages', async ({ page }) => {
        for (const path of ['/design/', '/design/?werbemittel=sticker&anlass=feier']) {
            await page.goto(path);

            expect(await accessibilityViolations(page), path).toEqual([]);
            expect(await noScroll(page), path).toBe(0);

            const ids = await page.evaluate(() => [...document.querySelectorAll('link[rel="stylesheet"], style[id]')].map((element) => element.id));

            expect(ids).toContain('stiqon-css');
            expect(ids.filter((id) => /block|global-styles|classic-theme|woocommerce|wc-/.test(id))).toEqual([]);
        }
    });

    test.describe('pages beyond the last', () => {
        test.use({ expectedStatuses: [404] });

        test('do not exist', async ({ page }) => {
            expect((await page.goto('/design/page/2/')).status()).toBe(404);
        });
    });
});

test.describe('a list longer than a page', () => {
    // 22 more sticker designs, newer than the examples: 30 shown, 25 of them stickers.
    let copies = [];

    test.beforeAll(() => {
        const source = designId('beispiel-konfetti');

        copies = cli('eval', `
            $source = ${source};
            $image = (int) get_post_thumbnail_id($source);
            $ids = [];
            for ($i = 1; $i <= 22; $i++) {
                $id = wp_insert_post(['post_type' => 'stiqon_design', 'post_status' => 'publish', 'post_title' => "Kopie {$i}", 'post_name' => "kopie-{$i}", 'post_date' => gmdate('Y-m-d H:i:s', time() - $i * 60)]);
                set_post_thumbnail($id, $image);
                update_post_meta($id, '_stiqon_design_released', (string) $image);
                wp_set_object_terms($id, ['sticker'], 'stiqon_design_medium');
                $ids[] = $id;
            }
            echo implode(' ', $ids);
        `).split(' ');
    });

    test.afterAll(() => {
        cli('post', 'delete', ...copies, '--force');
    });

    test('is paged, 24 designs to a page, and keeps its filter from page to page', async ({ page }) => {
        const pages = page.getByRole('navigation', { name: 'Seiten' });

        await page.goto('/design/');
        await expect(cards(page)).toHaveCount(24);
        await expect(pages).toContainText('Seite 1 von 2');
        await expect(pages.getByRole('link', { name: 'Vorherige Seite' })).toHaveCount(0);
        await pages.getByRole('link', { name: 'Nächste Seite' }).click();

        await expect(page).toHaveURL(/\/design\/page\/2\/$/);
        await expect(cards(page)).toHaveCount(6);
        // The oldest six, newest first.
        await expect(titles(page)).toHaveText(['Konfetti', 'Gartenfest', 'Prozente', 'Wochenangebot', 'Sommerkonzert', 'Eröffnungsteam']);
        await expect(pages.getByRole('link', { name: 'Vorherige Seite' })).toHaveAttribute('href', /\/design\/$/);
        // Inside the register, not its start; and no explore block beyond the first page.
        expect(await registers(page)).toEqual([['Design', 'true'], ['Produkte', null]]);
        await expect(page.getByRole('navigation', { name: 'Designs entdecken' })).toHaveCount(0);

        await page.goto('/design/?werbemittel=sticker');
        await expect(cards(page)).toHaveCount(24);
        await expect(pages.getByRole('link', { name: 'Nächste Seite' })).toHaveAttribute('href', /\/design\/page\/2\/\?werbemittel=sticker$/);
        await pages.getByRole('link', { name: 'Nächste Seite' }).click();
        await expect(titles(page)).toHaveText(['Prozente']);
        await expect(page.getByRole('group', { name: 'Werbemittel' }).getByRole('link', { name: 'Sticker' })).toHaveAttribute('aria-current', 'page');
    });
});

test.describe('designs in all twelve areas', () => {
    // One shown design for each area, newer than the examples – the example data stays small for the budgets.
    let made = [];
    const slugs = ['sticker', 'flyer', 'visitenkarten', 'karten', 'briefpapier', 'broschueren', 'plakate', 'kalender', 'werbetechnik', 'verpackungen', 'textilien', 'werbeartikel'];

    test.beforeAll(() => {
        made = cli('eval', `
            $image = (int) get_post_thumbnail_id(${Number(designId('beispiel-prozente'))});
            $ids = [];
            foreach ([${slugs.map((slug) => `'${slug}'`).join(', ')}] as $slug) {
                $id = wp_insert_post(['post_type' => 'stiqon_design', 'post_status' => 'publish', 'post_title' => "Alle Bereiche {$slug}", 'post_name' => "alle-bereiche-{$slug}"]);
                set_post_thumbnail($id, $image);
                update_post_meta($id, '_stiqon_design_released', (string) $image);
                wp_set_object_terms($id, [$slug], 'stiqon_design_medium');
                $ids[] = $id;
            }
            echo implode(' ', $ids);
        `).split(' ');
    });

    test.afterAll(() => {
        cli('post', 'delete', ...made, '--force');
    });

    test('fit a phone of 375 px: every chip in sight, the explore block in two columns', async ({ page, isMobile }) => {
        if (isMobile) {
            await page.setViewportSize({ width: 375, height: 812 });
        }

        await page.goto('/design/?werbemittel=werbeartikel');

        const chips = page.getByRole('group', { name: 'Werbemittel' }).getByRole('link');

        await expect(chips).toHaveText(['Alle', ...areas]);
        expect(await noScroll(page)).toBe(0);

        for (const chip of await chips.all()) {
            await expect(chip).toBeInViewport({ ratio: 1 });
        }

        await expect(chips.filter({ hasText: 'Werbeartikel' })).toHaveAttribute('aria-current', 'page');

        // Thirteen chips on a phone: several lines, none of them a single chip.
        if (isMobile) {
            expect(Math.min(...(await chipLines(page)))).toBeGreaterThan(1);
        }

        // On the list's start, twelve media take two columns instead of one twice as long as the occasions.
        await page.goto('/design/');

        const explore = page.getByRole('navigation', { name: 'Designs entdecken' });
        const media = explore.locator('div', { has: page.getByRole('heading', { name: 'Werbemittel' }) }).getByRole('link');
        const occasions = explore.locator('div', { has: page.getByRole('heading', { name: 'Anlässe' }) }).getByRole('link');

        await expect(media).toHaveText(areas);

        const columns = new Set(await media.evaluateAll((links) => links.map((link) => Math.round(link.getBoundingClientRect().left))));

        expect(columns.size).toBe(2);
        expect(await noScroll(page)).toBe(0);

        // Below the media on a phone; beside them on a wide screen.
        const lastMedium = await media.last().boundingBox();
        const firstOccasion = await occasions.first().boundingBox();

        if (isMobile) {
            expect(firstOccasion.y).toBeGreaterThan(lastMedium.y);
        } else {
            expect(firstOccasion.x).toBeGreaterThan(Math.max(...columns));
            expect(firstOccasion.y).toBeLessThan(lastMedium.y);
        }
    });
});

test.describe('a design with a long German name', () => {
    let id;

    test.beforeAll(() => {
        id = cli('eval', `
            $image = (int) get_post_thumbnail_id(${Number(designId('beispiel-prozente'))});
            $id = wp_insert_post(['post_type' => 'stiqon_design', 'post_status' => 'publish', 'post_title' => 'Geschäftseröffnungseinladung', 'post_name' => 'langer-name']);
            set_post_thumbnail($id, $image);
            update_post_meta($id, '_stiqon_design_released', (string) $image);
            wp_set_object_terms($id, ['flyer'], 'stiqon_design_medium');
            echo $id;
        `);
    });

    test.afterAll(() => {
        cli('post', 'delete', id, '--force');
    });

    test('breaks it, on its card and on its page, instead of running over', async ({ page, isMobile }) => {
        if (isMobile) {
            await page.setViewportSize({ width: 360, height: 640 });
        }

        await page.goto('/design/');

        const card = cards(page).first();

        await expect(card.locator('h3')).toHaveText('Geschäftseröffnungseinladung');
        expect(await card.locator('h3').evaluate((title) => title.scrollWidth - title.clientWidth)).toBeLessThanOrEqual(0);
        expect((await card.locator('h3').boundingBox()).x + (await card.locator('h3').boundingBox()).width).toBeLessThanOrEqual((await card.boundingBox()).x + (await card.boundingBox()).width + 1);
        expect(await noScroll(page)).toBe(0);

        await page.goto('/design/langer-name/');
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Geschäftseröffnungseinladung');
        expect(await noScroll(page)).toBe(0);
        expect(await page.getByRole('heading', { level: 1 }).evaluate((title) => title.scrollWidth - title.clientWidth)).toBeLessThanOrEqual(0);
    });
});

test.describe('a term that only designs no one sees carry', () => {
    let term;

    test.beforeAll(() => {
        term = cli('term', 'create', 'stiqon_design_occasion', 'Herbst', '--slug=herbst', '--porcelain');
        cli('post', 'term', 'add', designId('beispiel-herbstmarkt'), 'stiqon_design_occasion', 'herbst', '--by=slug');
    });

    test.afterAll(() => {
        cli('term', 'delete', 'stiqon_design_occasion', term);
    });

    test('is neither offered nor counted, and filters nothing', async ({ page }) => {
        await page.goto('/design/?anlass=herbst');

        await expect(page.getByRole('group', { name: 'Anlass' }).getByRole('link')).toHaveText(['Alle Anlässe', 'Eröffnung', 'Feier', 'Rabattaktion']);
        await expect(page.getByRole('navigation', { name: 'Designs entdecken' })).not.toContainText('Herbst');
        await expect(titles(page)).toHaveText(shown);
    });

    test('is unknown to visitors in WordPress\' interface', async ({ page, request }) => {
        const list = await (await page.request.get('/wp-json/wp/v2/stiqon_design_occasion?per_page=100')).json();

        expect(list.map((item) => item.slug)).not.toContain('herbst');
        expect((await page.request.get(`/wp-json/wp/v2/stiqon_design_occasion/${term}`)).status()).toBe(404);

        // As unknown as a number no term has: by any method, and however the route is spelt –
        // WordPress matches routes without regard to case.
        const asked = (number) => [
            ['GET', `/wp-json/wp/v2/stiqon_design_occasion/${number}`],
            ['GET', `/wp-json/wp/v2/STIQON_DESIGN_OCCASION/${number}`],
            ['GET', `/?rest_route=/wp/v2/Stiqon_Design_Occasion/${number}`],
            ['POST', `/wp-json/wp/v2/stiqon_design_occasion/${number}`],
            ['DELETE', `/wp-json/wp/v2/stiqon_design_occasion/${number}`],
        ];
        const unknown = asked(missing);

        await alike(asked(term).map(([method, path], index) => [`${method} ${path}`, () => answer(request, method, path), () => answer(request, ...unknown[index])]));

        expect((await (await request.get(`/wp-json/wp/v2/STIQON_DESIGN_OCCASION/${term}`)).json()).code).toBe('rest_term_invalid');
    });
});

test.describe('media that are no area, and designs for several', () => {
    // A shown design, newest of all, made for a medium the shop has no area for.
    let id;
    let stray;

    test.beforeAll(() => {
        stray = cli('term', 'create', 'stiqon_design_medium', 'Messe', '--slug=messe', '--porcelain');
        id = cli('eval', `
            $image = (int) get_post_thumbnail_id(${Number(designId('beispiel-prozente'))});
            $id = wp_insert_post(['post_type' => 'stiqon_design', 'post_status' => 'publish', 'post_title' => 'Messestand', 'post_name' => 'messestand']);
            set_post_thumbnail($id, $image);
            update_post_meta($id, '_stiqon_design_released', (string) $image);
            wp_set_object_terms($id, ['messe'], 'stiqon_design_medium');
            echo $id;
        `);
    });

    test.afterAll(() => {
        cli('post', 'delete', id, '--force');
        cli('term', 'delete', 'stiqon_design_medium', stray);
    });

    test('a medium that is no area is not offered, filters nothing and leads to the products', async ({ page }) => {
        await page.goto('/design/?werbemittel=messe');

        await expect(page.getByRole('group', { name: 'Werbemittel' }).getByRole('link')).toHaveText(['Alle', 'Sticker', 'Flyer', 'Plakate', 'Textilien']);
        await expect(page.getByRole('group', { name: 'Werbemittel' }).getByRole('link', { name: 'Alle' })).toHaveAttribute('aria-current', 'page');
        await expect(titles(page)).toHaveText(['Messestand', ...shown]);
        // The card names no medium; it has no occasion either, so it names nothing below its title.
        await expect(cards(page).first().locator('p')).toHaveCount(0);

        await page.goto('/design/');
        await expect(page.getByRole('navigation', { name: 'Designs entdecken' })).not.toContainText('Messe');

        await page.goto('/design/messestand/');

        const main = page.getByRole('main');

        await expect(main.getByRole('link', { name: /Messe$/ })).toHaveCount(0);
        await expect(main.getByRole('link', { name: 'Zu den Produkten' })).toHaveAttribute('href', /127\.0\.0\.1:\d+\/$/);
        await expect(main.locator('[x-data="designMotif"]')).toHaveAttribute('data-target', /127\.0\.0\.1:\d+\/$/);
    });

    test('a design for several areas is named by, and leads to, the first in the areas\' order', async ({ page }) => {
        // Made later for posters, then for stickers: the stickers come first among the areas.
        cli('post', 'term', 'set', id, 'stiqon_design_medium', 'textilien', 'messe', 'plakate', 'sticker', '--by=slug');

        try {
            await page.goto('/design/messestand/');

            const main = page.getByRole('main');

            await expect(main.getByRole('link', { name: 'Sticker ansehen' })).toHaveAttribute('href', /\/sticker\/$/);
            await expect(main.getByRole('link', { name: 'Alle Designs für Sticker', exact: true })).toHaveAttribute('href', /\/design\/\?werbemittel=sticker$/);

            // Listed under each of its areas.
            for (const medium of ['sticker', 'plakate', 'textilien']) {
                await page.goto(`/design/?werbemittel=${medium}`);
                await expect(titles(page).first(), medium).toHaveText('Messestand');
                await expect(cards(page).first(), medium).toContainText('Sticker');
            }
        } finally {
            cli('post', 'term', 'set', id, 'stiqon_design_medium', 'messe', '--by=slug');
        }
    });
});

test.describe('the list without designs to show', () => {
    let released;

    test.beforeAll(() => {
        released = shownNames.map(designId);
    });

    test('says that the first are being made, and leads to the products', async ({ page }) => {
        for (const id of released) {
            cli('post', 'meta', 'delete', id, '_stiqon_design_released');
        }

        try {
            const response = await page.goto('/design/');

            expect(response.status()).toBe(200);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText('Designs');
            await expect(page.getByRole('main')).toContainText('Die ersten Designs entstehen gerade.');
            await expect(page.getByRole('navigation', { name: 'Designs entdecken' })).toHaveCount(0);
            await expect(page.getByRole('navigation', { name: 'Designs filtern' })).toHaveCount(0);
            await expect(cards(page)).toHaveCount(0);
            expect(await accessibilityViolations(page)).toEqual([]);

            await page.getByRole('main').getByRole('link', { name: 'Zu den Produkten' }).click();
            await expect(page.getByRole('heading', { level: 1, name: 'Werbemittel, die haften bleiben.' })).toBeVisible();
        } finally {
            for (const id of released) {
                release(id);
            }
        }
    });

    test('a choice of filters without a design says so', async ({ page }) => {
        const gartenfest = designId('beispiel-gartenfest');

        cli('post', 'meta', 'delete', gartenfest, '_stiqon_design_released');

        try {
            await page.goto('/design/?werbemittel=flyer&anlass=feier');

            await expect(cards(page)).toHaveCount(0);
            await expect(page.getByRole('main')).toContainText('Zu dieser Auswahl gibt es noch kein Design.');
            await page.getByRole('main').getByRole('link', { name: 'Alle Designs', exact: true }).click();
            await expect(titles(page)).toHaveCount(shown.length - 1);
        } finally {
            release(gartenfest);
        }
    });
});

test.describe('a design\'s page', () => {
    test('shows the design, where it belongs, and more of its kind', async ({ page }) => {
        const response = await page.goto('/design/beispiel-neu-eroeffnet/');

        expect(response.status()).toBe(200);
        await expect(page).toHaveTitle(/^Neu eröffnet – Stiqon/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Neu eröffnet');

        const main = page.getByRole('main');

        await expect(main.getByRole('link', { name: 'Alle Designs', exact: true })).toHaveAttribute('href', /\/design\/$/);
        // Medium and occasion lead to the designs, and say so – "Sticker" alone would read like "Sticker ansehen".
        await expect(main.getByRole('link', { name: 'Alle Designs für Sticker', exact: true })).toHaveAttribute('href', /\/design\/\?werbemittel=sticker$/);
        await expect(main.getByRole('link', { name: 'Alle Designs zum Anlass Eröffnung', exact: true })).toHaveAttribute('href', /\/design\/\?anlass=eroeffnung$/);
        await expect(main.getByRole('link', { name: 'Alle Designs für Sticker' })).toHaveText('Sticker');
        await expect(main).toContainText('Ein Strahlenkranz mit Stern');
        // The way to the area is worded like an area page's button to its related area.
        await expect(main.getByRole('link', { name: 'Sticker ansehen' })).toHaveAttribute('href', /\/sticker\/$/);
        await expect(main.getByRole('button', { name: 'Als Motiv ausprobieren' })).toBeVisible();

        // More designs for stickers – only shown ones; "Kaffeepause" waits for its picture.
        const more = page.locator('section[aria-labelledby="weitere-designs"]');

        await expect(more.getByRole('heading', { level: 2 })).toHaveText('Weitere Designs');
        await expect(more.locator('h3')).toHaveText(['Konfetti', 'Prozente']);

        const image = page.locator('article img');

        await expect.poll(() => image.evaluate((element) => element.complete && element.naturalWidth > 0)).toBe(true);
        expect(await accessibilityViolations(page)).toEqual([]);
        expect(await noScroll(page)).toBe(0);
    });

    for (const [name, area, path] of [['wochenangebot', 'Flyer', 'flyer'], ['sommerkonzert', 'Plakate', 'plakate'], ['eroeffnungsteam', 'Textilien', 'textilien']]) {
        test(`a design for ${area} leads to that area`, async ({ page }) => {
            await page.goto(`/design/beispiel-${name}/`);

            const main = page.getByRole('main');

            await expect(main.getByRole('link', { name: `${area} ansehen` })).toHaveAttribute('href', new RegExp(`/${path}/$`));
            await expect(main.locator('[x-data="designMotif"]')).toHaveAttribute('data-target', new RegExp(`/${path}/$`));
            await expect(main.getByRole('link', { name: `Alle Designs für ${area}`, exact: true })).toHaveAttribute('href', new RegExp(`/design/\\?werbemittel=${path}$`));
        });
    }

    test('gives a finger 44 px on medium and occasion, without changing the line', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'Phone width.');

        await page.setViewportSize({ width: 360, height: 640 });
        await page.goto('/design/beispiel-sommerkonzert/');

        const main = page.getByRole('main');

        for (const name of ['Alle Designs für Plakate', 'Alle Designs zum Anlass Feier']) {
            const link = main.getByRole('link', { name, exact: true });

            await link.evaluate((element) => element.scrollIntoView({ block: 'center' }));

            const box = await link.boundingBox();
            const x = box.x + box.width / 2;
            const y = box.y + box.height / 2;

            // The text stays a line of its own size …
            expect(box.height, name).toBeLessThan(30);

            // … and a tap 20 px above or below its middle still lands on the link.
            for (const offset of [-20, 20]) {
                expect(await page.evaluate(([px, py, label]) => document.elementFromPoint(px, py)?.closest('a')?.getAttribute('aria-label') === label, [x, y + offset, name]), `${name} ${offset}`).toBe(true);
            }
        }

        expect(await noScroll(page)).toBe(0);
    });

    test('a poster design becomes the motif of the posters', async ({ page }) => {
        await page.goto('/design/beispiel-sommerkonzert/');
        await page.getByRole('button', { name: 'Als Motiv ausprobieren' }).click();

        await expect(page).toHaveURL(/\/plakate\/$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Plakate');
        await expect(page.getByRole('group', { name: 'Ihr Motiv' })).toContainText('Sommerkonzert');

        // Every poster's drawing shows it, in place of the sample motifs.
        const cards = page.locator('[data-cards] [data-mockup]');
        const images = page.locator('[data-cards] [data-motif-image]');

        await expect(images.first()).toBeVisible();
        expect(await images.count()).toBeGreaterThanOrEqual(await cards.count());
        expect((await images.evaluateAll((nodes) => nodes.map((node) => node.getAttribute('href')))).every((href) => href?.startsWith('blob:'))).toBe(true);
    });

    test('"Als Motiv ausprobieren" makes the design the motif, and the area shows it', async ({ page }) => {
        await page.goto('/design/beispiel-neu-eroeffnet/');
        await page.getByRole('button', { name: 'Als Motiv ausprobieren' }).click();

        await expect(page).toHaveURL(/\/sticker\/$/);
        await expect(page.getByRole('group', { name: 'Ihr Motiv' })).toContainText('Neu eröffnet');

        const images = page.locator('[data-motif-image]');

        await expect(images.first()).toBeVisible();
        expect(await images.count()).toBeGreaterThan(10);
        expect((await images.evaluateAll((nodes) => nodes.map((node) => node.getAttribute('href')))).every((href) => href?.startsWith('blob:'))).toBe(true);

        // Kept like a motif chosen as a file: the next page shows it as well.
        await page.goto('/flyer/');
        await expect(page.getByRole('group', { name: 'Ihr Motiv' })).toContainText('Neu eröffnet');
    });

    test('where the browser keeps nothing, the page stays and says so', async ({ page }) => {
        // Private windows and blocked site data look like this to a page (as in motif.spec.js).
        await page.addInitScript(() => {
            Object.defineProperty(window, 'indexedDB', { value: { open() { throw new DOMException('denied', 'SecurityError'); } } });
        });

        await page.goto('/design/beispiel-neu-eroeffnet/');

        const button = page.getByRole('button', { name: 'Als Motiv ausprobieren' });

        await button.click();

        const told = 'Dieses Fenster erlaubt nicht, das Design als Motiv für die nächste Seite zu behalten.';

        await expect(page.getByText(told).last()).toBeVisible();
        await expect(page.getByRole('status')).toContainText(told);
        await expect(page).toHaveURL(/\/design\/beispiel-neu-eroeffnet\/$/);
        // Ready for another try.
        await expect(button).not.toHaveAttribute('aria-disabled', 'true');
        await expect(button).not.toHaveAttribute('aria-busy', 'true');
    });

    test.describe('when the picture does not come', () => {
        test.use({ expectedStatuses: [500] });

        for (const [what, answer] of [
            ['the server fails', { status: 500, body: 'Fehler' }],
            // A type the motif does not take: the visitor chose no file, so no word about formats.
            ['it is of a kind the motif does not take', { status: 200, contentType: 'image/gif', body: 'GIF89a' }],
        ]) {
            test(`says so and stays, where ${what}`, async ({ page }) => {
                await page.goto('/design/beispiel-neu-eroeffnet/');

                const button = page.getByRole('button', { name: 'Als Motiv ausprobieren' });
                const image = await page.locator('[x-data="designMotif"]').getAttribute('data-image');

                await page.route(image, (route) => route.fulfill(answer));
                await button.click();

                await expect(page.getByText('Das Design lässt sich gerade nicht laden. Bitte versuchen Sie es noch einmal.').last()).toBeVisible();
                await expect(page.getByText('Bitte ein Bild im Format PNG, JPEG oder WebP wählen.')).toHaveCount(0);
                await expect(page).toHaveURL(/\/design\/beispiel-neu-eroeffnet\/$/);
                await expect(button).not.toHaveAttribute('aria-disabled', 'true');
                await expect(page.getByRole('group', { name: 'Ihr Motiv' })).toBeHidden();
            });
        }
    });

    test('without JavaScript offers only what works', async ({ browser, baseURL }) => {
        const context = await browser.newContext({ javaScriptEnabled: false, baseURL });
        const page = await context.newPage();

        await page.goto('/design/beispiel-gartenfest/');
        await expect(page.getByRole('button', { name: 'Als Motiv ausprobieren' })).toHaveCount(0);
        await page.getByRole('main').getByRole('link', { name: 'Flyer ansehen' }).click();
        await expect(page).toHaveURL(/\/flyer\/$/);

        await context.close();
    });
});

test.describe('areas whose page is not published', () => {
    /** Sets the pages of the given areas to draft or back to published. */
    const pages = (slugs, status) => cli('eval', `foreach ([${slugs.map((slug) => `'${slug}'`).join(', ')}] as $slug) { wp_update_post(['ID' => get_page_by_path($slug)->ID, 'post_status' => '${status}']); }`);
    const slugs = ['sticker', 'flyer', 'visitenkarten', 'karten', 'briefpapier', 'broschueren', 'plakate', 'kalender', 'werbetechnik', 'verpackungen', 'textilien', 'werbeartikel'];

    test('are left out of the row, the menu and the footer, and a design does not lead there', async ({ page }) => {
        const others = areas.filter((area) => area !== 'Plakate');

        await page.goto('/werbetechnik/');
        await expect(page.getByRole('main').getByRole('link', { name: 'Plakate ansehen' })).toHaveAttribute('href', /\/plakate\/$/);

        pages(['plakate'], 'draft');

        try {
            await page.goto('/sticker/');
            await expect(page.locator('header nav[aria-label="Bereiche"] a')).toHaveText(others);
            await expect(page.locator('header details nav li a')).toHaveText(others);
            await expect(page.getByRole('navigation', { name: 'Übersicht' }).getByRole('link')).toHaveText(['Designs', ...others]);

            // The poster stays among the designs, but leads to the products, not to a page that is not there.
            await page.goto('/design/beispiel-sommerkonzert/');

            const main = page.getByRole('main');

            await expect(main.getByRole('link', { name: 'Alle Designs für Plakate' })).toHaveAttribute('href', /\/design\/\?werbemittel=plakate$/);
            await expect(main.getByRole('link', { name: 'Zu den Produkten' })).toHaveAttribute('href', /127\.0\.0\.1:\d+\/$/);
            await expect(main.getByRole('link', { name: 'Plakate ansehen' })).toHaveCount(0);
            await expect(main.locator('[x-data="designMotif"]')).toHaveAttribute('data-target', /127\.0\.0\.1:\d+\/$/);

            // Nor does the area whose related area the posters are: it offers no way on, rather than one to a page that is not there.
            await page.goto('/werbetechnik/');
            await expect(page.getByRole('heading', { level: 1 })).toHaveText('Werbetechnik');
            await expect(page.getByRole('main').getByRole('link', { name: 'Plakate ansehen' })).toHaveCount(0);
        } finally {
            pages(['plakate'], 'publish');
        }
    });

    test('a product leads to the first of its areas whose page is published, or to none', async ({ page, isMobile }) => {
        const poster = cli('post', 'list', '--post_type=product', '--name=plakate', '--field=ID');
        const path = page.getByRole('navigation', { name: 'Pfad' });
        // The row on a wide screen, the menu on a phone: both mark the area the path names, and nothing else.
        const marked = () => page.locator(isMobile ? 'header details nav a[aria-current]' : 'header nav[aria-label="Bereiche"] a[aria-current]');
        // The product's own address ends in /plakate/ too: only a link to the area's page counts.
        const toArea = () => page.locator('a').evaluateAll((links) => links.filter((link) => new URL(link.href).pathname === '/plakate/').length);

        pages(['plakate'], 'draft');

        try {
            await page.goto('/produkt/plakate/');
            await expect(page.getByRole('heading', { level: 1 })).toHaveText('Plakate');
            await expect(path.getByRole('link')).toHaveText(['Start']);
            await expect(marked()).toHaveCount(0);
            await expect(page.getByRole('heading', { name: 'Weitere Plakate' })).toHaveCount(0);
            expect(await toArea()).toBe(0);

            // Filed under the flyers as well, it belongs to them while the posters' page is away: path, mark and "Weitere …" agree.
            cli('post', 'term', 'add', poster, 'product_cat', 'flyer', '--by=slug');

            try {
                await page.goto('/produkt/plakate/');
                await expect(path.getByRole('link')).toHaveText(['Start', 'Flyer']);
                await expect(marked()).toHaveText(['Flyer']);
                await expect(marked()).toHaveAttribute('aria-current', 'true');
                await expect(page.getByRole('heading', { name: 'Weitere Flyer' })).toBeVisible();
                expect(await toArea()).toBe(0);
            } finally {
                cli('post', 'term', 'remove', poster, 'product_cat', 'flyer', '--by=slug');
                // The search's entries name a product's area; none was built with the flyers' in between.
                cli('transient', 'delete', 'stiqon_search_index');
            }
        } finally {
            pages(['plakate'], 'publish');
        }

        // Published again, the posters' page is the product's area once more.
        await page.goto('/produkt/plakate/');
        await expect(path.getByRole('link')).toHaveText(['Start', 'Plakate']);
    });

    test('none published: no empty navigation of areas', async ({ page }) => {
        pages(slugs, 'draft');

        try {
            for (const path of ['/', '/warenkorb/']) {
                await page.goto(path);
                expect(await registers(page), path).toEqual([['Design', null], ['Produkte', path === '/' ? 'page' : 'true']]);
                await expect(page.locator('header nav[aria-label="Bereiche"]'), path).toHaveCount(0);
                await expect(page.locator('header details nav ul'), path).toHaveCount(0);
            }

            // Nor a title over no list where "Produkte" is not the page's register.
            await page.goto('/design/');
            expect(await registers(page)).toEqual([['Design', 'page'], ['Produkte', null]]);
            await expect(page.locator('header details nav ul')).toHaveCount(0);
            await expect(page.locator('header details nav').getByRole('heading', { includeHidden: true })).toHaveCount(0);
        } finally {
            pages(slugs, 'publish');
        }
    });

    // A shop being set up: no area page published, no account page (WooCommerce off, or none chosen in its
    // settings) and no reference yet – the test site has none; references.spec.js adds its own and takes them
    // away. The motif button would be all the menu held, and it is hidden where the bar has its own (from 640 px)
    // and without the script: there the menu would open an empty panel, so it is not offered.
    test('none published and no account page: no menu that opens empty', async ({ page, browser, baseURL, isMobile }) => {
        test.skip(!isMobile, 'The menu only exists on small screens.');

        const account = cli('option', 'get', 'woocommerce_myaccount_page_id');
        const menu = (on) => on.locator('header details[data-menu]');

        // Both changes inside the try: should the second fail, the first is undone all the same. Restoring what
        // did not change does no harm.
        try {
            pages(slugs, 'draft');
            cli('option', 'update', 'woocommerce_myaccount_page_id', '0');

            // A small tablet, between the bar's motif button (640 px) and the bar's registers (768 px).
            await page.setViewportSize({ width: 700, height: 800 });
            await page.goto('/');
            await expect(page.getByRole('button', { name: 'Eigenes Motiv', exact: true })).toBeVisible();
            await expect(menu(page)).toBeHidden();

            // A phone: the menu holds the motif button alone.
            await page.setViewportSize({ width: 390, height: 844 });
            await page.goto('/');
            await menu(page).locator('summary').click();
            await expect(menu(page).locator('nav').locator('a:visible, button:visible')).toHaveText(['Eigenes Motiv ausprobieren']);

            // A phone without the script, which the motif button needs.
            const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport: { width: 390, height: 844 } });
            const without = await context.newPage();

            await without.goto('/');
            await expect(without.getByRole('navigation', { name: 'Hauptnavigation' }).getByRole('link')).toHaveText(['Design', 'Produkte']);
            await expect(menu(without)).toBeHidden();
            await context.close();
        } finally {
            cli('option', 'update', 'woocommerce_myaccount_page_id', account);
            pages(slugs, 'publish');
        }

        // With an area page, or the account, the menu is there again where it was hidden, between 640 and 768 px.
        // (Without the script, a shop with links keeps its menu too: 'work without JavaScript' above.)
        await page.setViewportSize({ width: 700, height: 800 });
        await page.goto('/');
        await expect(menu(page)).toBeVisible();
    });
});

test.describe('designs the shop does not show', () => {
    test.use({ expectedStatuses: [404] });

    for (const [name, title] of [['beispiel-herbstmarkt', 'Herbstmarkt'], ['beispiel-kaffeepause', 'Kaffeepause']]) {
        test(`"${title}" has no address and is not listed anywhere`, async ({ page }) => {
            const response = await page.goto(`/design/${name}/`);

            expect(response.status()).toBe(404);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText('Diese Seite gibt es nicht.');
            expect(await page.content()).not.toContain(title);

            // Nor through WordPress' interface, which lists the shown ones only.
            const id = designId(name);
            const list = await page.request.get('/wp-json/wp/v2/stiqon_design?per_page=100');

            expect((await list.json()).map((design) => design.title.rendered).sort()).toEqual([...shown].sort());
            expect((await page.request.get(`/wp-json/wp/v2/stiqon_design/${id}`)).status()).toBe(404);

            // No other way of WordPress' names it either: not by its number – no redirect
            // to its address –, not as an embed, not as a trackback, which WordPress would
            // forward to the address of the post at the end of its own.
            for (const path of [`/?p=${id}`, `/?p=${id}&post_type=stiqon_design`, `/?p=${id}&embed=true`, `/design/${name}/embed/`, `/design/${name.slice(0, -3)}/`, `/design/?tb=1&z=/${id}`, `/?tb=1&z=/${id}`, `/wp-trackback.php?z=/${id}`]) {
                const response = await page.request.get(path, { maxRedirects: 0 });

                expect(response.status(), path).toBe(404);
                expect(response.headers().location, path).toBeUndefined();
                expect(await response.text(), path).not.toContain(title);
            }

            // Feeds of the type are pages that are not there: the shop closes every feed
            // (Security\Hardening).
            for (const feed of ['/?post_type=stiqon_design&feed=rss2', '/?post_type[]=stiqon_design&feed=atom']) {
                const response = await page.request.get(feed);

                expect(response.status(), feed).toBe(404);
                expect(await response.text(), feed).not.toContain(title);
            }

            // Nor the interface's search, which looks through all types itself – also where it
            // is asked for the design by its number (?include=…), and a shown one beside it is found.
            const search = await page.request.get(`/wp-json/wp/v2/search?search=${encodeURIComponent(title)}`);
            const found = async (query) => (await (await page.request.get(`/wp-json/wp/v2/search?${query}`)).json()).map((result) => result.title);

            expect(await search.json()).toEqual([]);
            expect(await found(`search=${encodeURIComponent(title)}&subtype=stiqon_design`)).toEqual([]);
            expect(await found(`include=${id}`)).toEqual([]);
            expect(await found(`include=${id}&subtype=stiqon_design`)).toEqual([]);
            expect(await found(`include=${id},${designId('beispiel-konfetti')}`)).toEqual(['Konfetti']);
        });

        test(`WordPress' interface answers about "${title}" as about a number that does not exist`, async ({ request }) => {
            const id = designId(name);
            // By any method, however the route is spelt, below it, and as the post whose terms or comments
            // are asked for – of any taxonomy –, or that a new comment is written for.
            const asked = async (number) => [
                ['GET', `/wp-json/wp/v2/stiqon_design/${number}`],
                ['GET', `/wp-json/wp/v2/STIQON_DESIGN/${number}`],
                ['GET', `/?rest_route=/wp/v2/Stiqon_Design/${number}`],
                ['POST', `/wp-json/wp/v2/stiqon_design/${number}`],
                ['PUT', `/wp-json/wp/v2/stiqon_design/${number}`],
                ['DELETE', `/wp-json/wp/v2/stiqon_design/${number}`],
                ['GET', `/wp-json/wp/v2/stiqon_design/${number}/autosaves`],
                ['POST', `/wp-json/wp/v2/stiqon_design/${number}/autosaves`],
                ['GET', `/wp-json/wp/v2/stiqon_design/${number}/autosaves/1`],
                ['GET', `/wp-json/wp/v2/stiqon_design_medium?post=${number}`],
                ['GET', `/wp-json/wp/v2/stiqon_design_occasion?post=${number}`],
                ...comments(number),
                ...await termsOf(request, number),
            ];
            const unknown = await asked(missing);

            await alike((await asked(id)).map(([method, path], index) => [`${method} ${path}`, () => answer(request, method, path, id), () => answer(request, ...unknown[index], missing)]));

            // That answer is WordPress' own for a number that does not exist, in the site's language.
            expect(await (await request.get(`/wp-json/wp/v2/STIQON_DESIGN/${id}`)).json()).toEqual({ code: 'rest_post_invalid_id', message: 'Die Beitrags-ID ist ungültig.', data: { status: 404 } });
            expect(await (await request.get(`/wp-json/wp/v2/stiqon_design_occasion?post=${id}`)).json()).toEqual({ code: 'rest_post_invalid_id', message: 'Die Beitrags-ID ist ungültig.', data: { status: 400 } });
        });

        test(`the shop's pages answer about "${title}" as about a number or a name that does not exist`, async ({ request }) => {
            const id = designId(name);
            // Asked for by number, WordPress forwards to a post's address, tidies up the address of
            // one that does not exist – a preview, a stray "&", /index.php –, and answers robots.txt
            // and its sitemaps, which are never "not found", with the post in the query all the same.
            const byNumber = (number) => [
                ['GET', `/?p=${number}`],
                ['GET', `/?p=${number}&preview=true`],
                ['HEAD', `/?p=${number}&preview=true`],
                ['GET', `/?&p=${number}`],
                ['GET', `/index.php?p=${number}`],
                ['GET', `/?page_id=${number}&preview=true`],
                ['GET', `/?p=${number}&post_type=stiqon_design&preview=true`],
                ['GET', `/?p=${number}&robots=1`],
                ['GET', `/?p=${number}&sitemap=x`],
                ['GET', `/?p=${number}&sitemap-stylesheet=x`],
                ['GET', `/?p=${number}&embed=true`],
            ];
            const unknown = byNumber(missing);

            await alike(byNumber(id).map(([method, path], index) => [`${method} ${path}`, () => visit(request, method, path, [`=${id}`]), () => visit(request, ...unknown[index], [`=${missing}`])]));

            // By its name, the address tidied up is the visitor's own, as for a name that does not exist –
            // its query, and its path: WordPress takes punctuation, a non-breaking space and /index.php off
            // its end, and double slashes out, also where it forwards from there once more.
            const byName = (slug) => [
                ['GET', `/design/${slug}/?preview=true`],
                ['GET', `/design/${slug}/?&`],
                ['GET', `/index.php/design/${slug}/`],
                ['GET', `/design/${slug}/?robots=1`],
                ['GET', `/design/${slug}/embed/?preview=true`],
                ['GET', `/?stiqon_design=${slug}&preview=true`],
                ['GET', `/design/${slug}/!`],
                ['HEAD', `/design/${slug}/)`],
                ['GET', `/design/${slug}/%20`],
                ['GET', `/design/${slug}/%2C`],
                ['GET', `/design/${slug}/%C2%A0`],
                ['GET', `/design/${slug}/index.php`],
                ['GET', `/design/${slug}/index.php!`],
                ['GET', `/design//${slug}/`],
                ['GET', `/design/${slug}/2/index.php`],
                ['GET', `/design/${slug}/embed/;`],
                ['GET', `/index.php/design/${slug}/!`],
                ['GET', `/design/${slug}/)?robots=1`],
                ['GET', `/design/${slug}/%29?sitemap=x`],
                // Asked for a further page (?paged=, ?cpage=), robots.txt and the sitemaps' stylesheet, which are
                // never "not found", take the endings of pages and feeds off the path – one after the other, and a
                // feed's name from inside it –, also where WordPress checks that its own target would not forward again.
                ['GET', `/design/${slug}/feed/?robots=1&paged=1`],
                ['GET', `/design/${slug}/feed?robots=1&cpage=2`],
                ['GET', `/design/${slug}/atom/?robots=1&cpage=1`],
                ['GET', `/design/${slug}/rss/?sitemap-stylesheet=x&paged=2`],
                ['GET', `/design/${slug}/rss2/?robots=1&paged=2`],
                ['GET', `/design/${slug}/rdf/?sitemap-stylesheet=x&cpage=1`],
                ['GET', `/design/${slug}/comments/feed/?robots=1&paged=1`],
                ['GET', `/design/${slug}/commentsfeed/?robots=1&cpage=2`],
                ['GET', `/design/${slug}/rss/comment-page-2/?robots=1`],
                ['GET', `/design/rss/${slug}/comment-page-2/?sitemap-stylesheet=x`],
                ['GET', `/design/${slug}!/feed/?robots=1&paged=1`],
                ['GET', `/design/${slug}/feed/index.php?robots=1&paged=2`],
                // Thousands of such layers, which WordPress takes off one per request.
                ['GET', `/design/${slug}/${'!/'.repeat(2000)}!`],
                ['GET', `/design/${slug}${'/page/2!'.repeat(500)}?robots=1&paged=2`],
            ];
            const nameless = byName('beispiel-nichtda');

            await alike(byName(name).map(([method, path], index) => [`${method} ${path}`, () => visit(request, method, path, [name]), () => visit(request, ...nameless[index], ['beispiel-nichtda'])]));

            // An autosave of it, which WordPress forwards to the design from.
            const autosave = cli('post', 'create', '--post_type=revision', `--post_parent=${id}`, '--post_status=inherit', `--post_name=${id}-autosave-v1`, `--post_title=${title}`, '--porcelain');

            try {
                await alike(['', '&preview=true', '&robots=1', '&sitemap=x'].map((suffix) => [`autosave${suffix}`, () => visit(request, 'GET', `/?p=${autosave}${suffix}`, [`=${autosave}`]), () => visit(request, 'GET', `/?p=${missing}${suffix}`, [`=${missing}`])]));
            } finally {
                cli('post', 'delete', autosave, '--force');
            }
        });
    }

    test('the picture under review is not in the media library', async ({ page, request, baseURL }) => {
        const id = designId('beispiel-herbstmarkt');
        const picture = cli('post', 'meta', 'get', id, '_thumbnail_id');
        const released = cli('post', 'meta', 'get', designId('beispiel-konfetti'), '_thumbnail_id');

        expect(await (await page.request.get(`/wp-json/wp/v2/media?parent=${id}`)).json()).toEqual([]);
        expect((await page.request.get(`/wp-json/wp/v2/media/${picture}`)).status()).toBe(404);

        const library = await (await page.request.get('/wp-json/wp/v2/media?per_page=100')).json();
        const names = library.map((item) => item.slug);

        expect(names).not.toContain('herbstmarkt');
        expect(names).toContain('konfetti');

        // Nor when the list is asked for it by its number, where WordPress lets go of what else it
        // leaves out (?include=…) – a released picture beside it is listed.
        const included = async (numbers) => (await (await request.get(`/wp-json/wp/v2/media?include=${numbers}`)).json()).map((item) => String(item.id));

        expect(await included(picture)).toEqual([]);
        expect(await included(`${picture},${released}`)).toEqual([released]);

        // Asked for by its number it is unknown, as a number no picture has: by any method, however
        // the route is spelt, where a query argument names it beside a released picture's address,
        // and as the post whose terms or comments are asked for.
        const asked = async (number) => [
            ['GET', `/wp-json/wp/v2/media/${number}`],
            ['GET', `/wp-json/wp/v2/MEDIA/${number}`],
            ['GET', `/wp-json/WP/V2/Media/${number}`],
            ['GET', `/?rest_route=/wp/v2/Media/${number}`],
            ['GET', `/wp-json/wp/v2/media/${released}?id=${number}`],
            ['POST', `/wp-json/wp/v2/media/${number}`],
            ['DELETE', `/wp-json/wp/v2/media/${number}`],
            ['POST', `/wp-json/wp/v2/media/${number}/post-process?action=create-image-subsizes`],
            ['OPTIONS', `/wp-json/wp/v2/media/${number}`],
            ['GET', `/wp-json/wp/v2/stiqon_design_medium?post=${number}`],
            ['GET', `/wp-json/wp/v2/comments?post=${number}&page=2`],
            ['GET', `/wp-json/wp/v2/comments?post=${number},${missing - 1}&_envelope=1&page=3`],
            ['GET', `/wp-json/wp/v2/categories?post=${number}`],
            ['GET', `/wp-json/wp/v2/product_cat?post=${number}`],
        ];
        const unknown = await asked(missing);

        await alike((await asked(picture)).map(([method, path], index) => [`${method} ${path}`, () => answer(request, method, path, picture), () => answer(request, ...unknown[index], missing)]));

        expect((await (await request.get(`/wp-json/wp/v2/MEDIA/${picture}`)).json()).code).toBe('rest_post_invalid_id');

        // Its page would name it, and the redirect to its file as well.
        expect((await page.request.get(`/?attachment_id=${picture}`, { maxRedirects: 0 })).status()).toBe(404);

        // Nor is it embedded (oEmbed), whichever address of it is given.
        const slug = cli('post', 'get', picture, '--field=post_name');

        for (const address of [`/?attachment_id=${picture}`, `/?p=${picture}`, `/design/beispiel-herbstmarkt/${slug}/`]) {
            const response = await request.get(`/wp-json/oembed/1.0/embed?url=${encodeURIComponent(new URL(address, baseURL).href)}`);

            expect(response.status(), address).toBe(404);
            expect(await response.text(), address).not.toContain('Herbstmarkt');
        }

        // No trackback address forwards to it.
        for (const path of [`/design/?tb=1&z=/${picture}`, `/wp-trackback.php?z=/${picture}`]) {
            const response = await request.get(path, { maxRedirects: 0 });

            expect(response.status(), path).toBe(404);
            expect(response.headers().location, path).toBeUndefined();
        }
    });

    test('the shop\'s pages answer about the picture under review as about a number or a name that does not exist', async ({ request }) => {
        const picture = cli('post', 'meta', 'get', designId('beispiel-herbstmarkt'), '_thumbnail_id');
        const slug = cli('post', 'get', picture, '--field=post_name');
        // Asked for by number, WordPress forwards to the file of a picture whose page is switched off –
        // also for robots.txt and the sitemaps, which are never "not found".
        const byNumber = (number) => [
            ['GET', `/?attachment_id=${number}`],
            ['GET', `/?attachment_id=${number}&preview=true`],
            ['GET', `/?attachment_id=${number}&robots=1`],
            ['HEAD', `/?attachment_id=${number}&robots=1`],
            ['GET', `/?subpost_id=${number}&robots=1`],
            ['GET', `/?sitemap=x&attachment_id=${number}`],
            ['GET', `/?sitemap=index&attachment_id=${number}`],
            ['GET', `/?sitemap-stylesheet=x&attachment_id=${number}`],
            ['GET', `/?attachment_id=${number}&embed=true&robots=1`],
            ['GET', `/design/beispiel-herbstmarkt/${slug}/?robots=1&attachment_id=${number}`],
            ['GET', `/?p=${number}&preview=true`],
            ['GET', `/?page_id=${number}&robots=1`],
        ];
        const unknown = byNumber(missing);

        const answered = await alike(byNumber(picture).map(([method, path], index) => [`${method} ${path}`, () => visit(request, method, path, [`=${picture}`]), () => visit(request, ...unknown[index], [`=${missing}`])]));

        for (const [index, [method, path]] of byNumber(picture).entries()) {
            expect(answered[index].headers.location ?? '', `${method} ${path}`).not.toContain('/wp-content/uploads/');
        }

        // By its name: its page below the design's address – also tidied up –, and by itself.
        const byName = (design, name) => [
            ['GET', `/design/${design}/${name}/?preview=true`],
            ['GET', `/design/${design}/${name}/?robots=1`],
            ['GET', `/design/${design}/${name}/?sitemap=x`],
            ['GET', `/?attachment=${name}&preview=true`],
            ['GET', `/?attachment=${name}&robots=1`],
            ['GET', `/design/${design}/${name}/!`],
            ['GET', `/design/${design}/${name}/%20`],
            ['GET', `/design/${design}/${name}/index.php`],
            ['GET', `/design//${design}/${name}/`],
            ['GET', `/design/${design}/${name}/)?robots=1`],
            // The endings of pages and feeds, which robots.txt and the sitemaps' stylesheet take off its path.
            ['GET', `/design/${design}/${name}/feed/?robots=1&paged=1`],
            ['GET', `/design/${design}/${name}/atom/?robots=1&cpage=1`],
            ['GET', `/design/${design}/${name}/rss/?sitemap-stylesheet=x&paged=2`],
            ['GET', `/design/${design}/${name}/rss2/?robots=1&cpage=2`],
            ['GET', `/design/${design}/${name}/rdf/?sitemap-stylesheet=x&cpage=1`],
            ['GET', `/design/${design}/${name}/comments/feed/?robots=1&paged=2`],
            ['GET', `/design/${design}/${name}/comment-page-2/?robots=1`],
            ['GET', `/design/${design}/${name}/?sitemap-stylesheet=x&cpage=2`],
        ];
        const nameless = byName('beispiel-nichtda', 'nichtda');

        await alike(byName('beispiel-herbstmarkt', slug).map(([method, path], index) => [`${method} ${path}`, () => visit(request, method, path, ['beispiel-herbstmarkt', slug]), () => visit(request, ...nameless[index], ['beispiel-nichtda', 'nichtda'])]));
    });

    test('a shown design and its picture are forwarded to and told of as before', async ({ request, baseURL }) => {
        const konfetti = designId('beispiel-konfetti');
        const picture = cli('post', 'meta', 'get', konfetti, '_thumbnail_id');
        const file = new RegExp(`^${baseURL}/wp-content/uploads/.+/beispiel-konfetti\\.png`);

        // WordPress forwards to the design and its picture – the file, where pages of pictures are switched
        // off – from their numbers, and from their addresses tidied up.
        for (const [path, to] of [
            [`/?p=${konfetti}`, `${baseURL}/design/beispiel-konfetti/`],
            [`/?p=${konfetti}&preview=true`, `${baseURL}/design/beispiel-konfetti/`],
            ['/design/beispiel-konfetti/!', `${baseURL}/design/beispiel-konfetti/`],
            ['/design//beispiel-konfetti/index.php', `${baseURL}/design/beispiel-konfetti/`],
            ['/design/beispiel-konfetti/)?robots=1', `${baseURL}/design/beispiel-konfetti?robots=1`],
            ['/design/beispiel-konfetti/konfetti/!', `${baseURL}/design/beispiel-konfetti/konfetti/`],
            // robots.txt and the sitemaps' stylesheet, asked for a further page, without the endings of pages and feeds.
            ['/design/beispiel-konfetti/feed/?robots=1&paged=1', `${baseURL}/design/beispiel-konfetti?robots=1`],
            ['/design/beispiel-konfetti/atom/?robots=1&cpage=1', `${baseURL}/design/beispiel-konfetti?robots=1&cpage=1`],
            ['/design/beispiel-konfetti/rss/?sitemap-stylesheet=x&paged=2', `${baseURL}/design/beispiel-konfetti?sitemap-stylesheet=x`],
            ['/design/rss/beispiel-konfetti/comment-page-2/?robots=1', `${baseURL}/design/beispiel-konfetti?robots=1`],
            ['/design/beispiel-konfetti/konfetti/comment-page-2/?robots=1', file],
            [`/?attachment_id=${picture}`, file],
            [`/?attachment_id=${picture}&robots=1`, file],
            [`/?sitemap=x&attachment_id=${picture}`, file],
        ]) {
            const response = await request.get(path, { maxRedirects: 0 });

            expect(response.status(), path).toBe(301);
            typeof to === 'string' ? expect(response.headers().location, path).toBe(to) : expect(response.headers().location, path).toMatch(to);
        }

        // In the interface the picture keeps its post, its address below the design's and the link to it,
        // and is listed among the design's pictures.
        const media = await (await request.get(`/wp-json/wp/v2/media/${picture}`)).json();

        expect(media.post).toBe(Number(konfetti));
        expect(media.link).toBe(`${baseURL}/design/beispiel-konfetti/konfetti/`);
        expect((media._links['wp:attached-to'] ?? []).map((link) => link.href)).toEqual([`${baseURL}/wp-json/wp/v2/stiqon_design/${konfetti}`]);
        expect((await (await request.get(`/wp-json/wp/v2/media?parent=${konfetti}`)).json()).map((item) => String(item.id))).toEqual([picture]);

        // The list of designs leaves out what the visitor leaves out (?exclude=…), as WordPress' lists do.
        const titles = async (query) => (await (await request.get(`/wp-json/wp/v2/stiqon_design?per_page=100&${query}`)).json()).map((design) => design.title.rendered).sort();

        expect(await titles(`exclude=${konfetti}`)).toEqual(shown.filter((title) => title !== 'Konfetti').sort());
    });

    test('asked for beside a larger number, they answer as a number that does not exist beside it', async ({ request }) => {
        // WordPress forwards a request that names a picture and a page to the post of the larger number;
        // a number that does not exist loses there to a larger one, and so must theirs.
        const gone = cli('post', 'create', '--post_type=page', '--post_status=draft', '--post_title=Gelöscht', '--porcelain');

        cli('post', 'delete', gone, '--force');

        const larger = cli('post', 'create', '--post_type=page', '--post_status=publish', '--post_title=Größere Nummer', '--porcelain');
        const herbstmarkt = designId('beispiel-herbstmarkt');
        const asked = (number) => [
            ['GET', `/?attachment_id=${number}&page_id=${larger}`],
            ['GET', `/?subpost_id=${number}&page_id=${larger}`],
            ['GET', `/?page_id=${number}&attachment_id=${larger}`],
            ['GET', `/?attachment_id=${number}&page_id=${larger}&sitemap=x`],
            ['GET', `/?attachment_id=${number}&page_id=${larger}&robots=1`],
        ];
        const unknown = asked(gone);

        try {
            const numbers = [herbstmarkt, cli('post', 'meta', 'get', herbstmarkt, '_thumbnail_id'), designId('beispiel-kaffeepause')];

            await alike(numbers.flatMap((number) => asked(number).map(([method, path], index) => [path, () => visit(request, method, path, [`=${number}`]), () => visit(request, ...unknown[index], [`=${gone}`])])));
        } finally {
            cli('post', 'delete', larger, '--force');
        }
    });

    test('a draft\'s preview chosen from the media library is kept back with it', async ({ page, request, baseURL }) => {
        // The library counts a picture no post was uploaded for as published, wherever it is used.
        const picture = cli('eval', 'echo wp_insert_attachment(["post_title" => "Entwurfsvorschau", "post_name" => "entwurfsvorschau", "post_mime_type" => "image/png", "post_status" => "inherit"], "entwurfsvorschau.png", 0);');
        const draft = cli('post', 'create', '--post_type=stiqon_design', '--post_status=draft', '--post_title=Entwurf mit Vorschau', '--porcelain');

        try {
            cli('post', 'meta', 'update', draft, '_thumbnail_id', picture);

            const library = await (await request.get('/wp-json/wp/v2/media?per_page=100')).json();

            expect(library.map((item) => String(item.id))).not.toContain(picture);
            expect(await (await request.get(`/wp-json/wp/v2/media?include=${picture}`)).json()).toEqual([]);
            expect(await answer(request, 'GET', `/wp-json/wp/v2/media/${picture}`)).toEqual(await answer(request, 'GET', `/wp-json/wp/v2/media/${missing}`));
            expect((await request.get(`/wp-json/oembed/1.0/embed?url=${encodeURIComponent(new URL(`/?attachment_id=${picture}`, baseURL).href)}`)).status()).toBe(404);
            expect((await page.request.get(`/?attachment_id=${picture}`, { maxRedirects: 0 })).status()).toBe(404);

            // Asked for by the name of a page – which WordPress also finds such a picture by, and
            // forwards to its file from –, it is a name that does not exist; by number, a number.
            const asked = (name, number) => [
                ['GET', `/?pagename=${name}&preview=true`],
                ['GET', `/?pagename=${name}&robots=1`],
                ['GET', `/${name}/?preview=true`],
                ['GET', `/${name}/?robots=1`],
                ['GET', `/${name}/!`],
                ['GET', `/${name}/index.php`],
                ['GET', `/${name}/%C2%A0?robots=1`],
                ['GET', `/?attachment_id=${number}&robots=1`],
            ];
            const unknown = asked('nichtda', missing);

            await alike(asked('entwurfsvorschau', picture).map(([method, path], index) => [`${method} ${path}`, () => visit(request, method, path, ['entwurfsvorschau', `=${picture}`]), () => visit(request, ...unknown[index], ['nichtda', `=${missing}`])]));

            // The draft itself: unknown, not "forbidden" – also as the post whose comments or terms are
            // asked for, which WordPress would not let a visitor read –, and so is its preview.
            const about = (number) => [
                ['GET', `/wp-json/wp/v2/stiqon_design/${number}`],
                ['GET', `/wp-json/wp/v2/comments?post=${number}&page=2`],
                ['GET', `/wp-json/wp/v2/categories?post=${number}`],
                ['GET', `/wp-json/wp/v2/stiqon_design_medium?post=${number}`],
            ];

            await alike([draft, picture].flatMap((number) => about(number).map(([method, path], index) => [`${method} ${path}`, () => answer(request, method, path, number), () => answer(request, ...about(missing)[index], missing)])));
        } finally {
            cli('post', 'delete', draft, '--force');
            cli('post', 'delete', picture, '--force');
        }
    });

    test('a design renamed while it waits for its release does not lead from its old address to the new one', async ({ request }) => {
        const id = designId('beispiel-herbstmarkt');

        // WordPress keeps the old address of a published post that is given a new one.
        cli('post', 'update', id, '--post_name=beispiel-herbstmarkt-2027');

        try {
            for (const path of ['/design/beispiel-herbstmarkt/', '/design/beispiel-herbstmarkt/embed/']) {
                const response = await request.get(path, { maxRedirects: 0 });

                expect(response.status(), path).toBe(404);
                expect(response.headers().location, path).toBeUndefined();
                expect(await response.text(), path).not.toContain('herbstmarkt-2027');
            }
        } finally {
            cli('post', 'update', id, '--post_name=beispiel-herbstmarkt');
            cli('post', 'meta', 'delete', id, '_wp_old_slug');
        }
    });

    test('WooCommerce\'s cart answers about them as about a number that does not exist', async ({ request, baseURL }) => {
        // Where it cannot add a product, it answers with the address of the post of that number.
        const add = async (number) => (await request.post('/?wc-ajax=add_to_cart', { form: { product_id: String(number) } })).text();
        const herbstmarkt = designId('beispiel-herbstmarkt');
        const draft = cli('post', 'create', '--post_type=stiqon_design', '--post_status=draft', '--post_title=Entwurf im Warenkorb', '--porcelain');

        try {
            for (const number of [herbstmarkt, cli('post', 'meta', 'get', herbstmarkt, '_thumbnail_id'), designId('beispiel-kaffeepause'), draft]) {
                expect(await add(number), String(number)).toEqual(await add(missing));
            }
        } finally {
            cli('post', 'delete', draft, '--force');
        }

        // A product it cannot add without its options still leads to its page, and a shown design to its own.
        const product = cli('eval', 'echo wc_get_products(["type" => "variable", "limit" => 1, "return" => "ids"])[0];');

        expect(JSON.parse(await add(product))).toEqual({ error: true, product_url: cli('eval', `echo get_permalink(${Number(product)});`) });
        expect(JSON.parse(await add(designId('beispiel-konfetti')))).toEqual({ error: true, product_url: `${baseURL}/design/beispiel-konfetti/` });
    });

    test('a list of designs and other posts counts the shown designs alone', async ({ request }) => {
        // The front page asked for both, one to a page. Had it counted the published designs no one sees,
        // they would push a shown one, or a post, onto a page beyond the last – in one order or the other:
        // each is older than the newest shown, or newer than the oldest.
        const posts = Number(cli('post', 'list', '--post_type=post', '--post_status=publish', '--format=count'));
        const kept = Number(cli('post', 'list', '--post_type=stiqon_design', '--post_status=publish', '--format=count')) - shown.length;
        const perPage = cli('option', 'get', 'posts_per_page');
        const last = shown.length + posts;

        expect(kept, 'published designs no one sees').toBeGreaterThan(0);
        cli('option', 'update', 'posts_per_page', '1');

        try {
            for (const order of ['asc', 'desc']) {
                // The first page is the list itself: WordPress forwards from ?paged=1 to it.
                const list = (number) => `/?post_type[]=stiqon_design&post_type[]=post&order=${order}${number > 1 ? `&paged=${number}` : ''}`;
                const pages = [last, ...Array.from({ length: kept }, (_, index) => last + 1 + index)];
                const statuses = await Promise.all(pages.map(async (number) => (await request.get(list(number), { maxRedirects: 0 })).status()));

                expect(statuses, `${order}, pages ${pages}`).toEqual([200, ...Array(kept).fill(404)]);
            }
        } finally {
            cli('option', 'update', 'posts_per_page', perPage);
        }
    });

    test('WordPress\' form for comments answers about them as about a post that does not exist', async ({ request }) => {
        const herbstmarkt = designId('beispiel-herbstmarkt');
        const picture = cli('post', 'meta', 'get', herbstmarkt, '_thumbnail_id');
        const kaffeepause = designId('beispiel-kaffeepause');
        const konfetti = designId('beispiel-konfetti');
        const comment = (number) => ['POST', '/wp-comments-post.php', [], { comment_post_ID: String(number), comment: 'Prüfung', author: 'Prüfung', email: 'pruefung@example.com' }];
        const unknown = await visit(request, ...comment(missing));
        // An autosave as well, which WordPress would take comments for as for a post of its own.
        const autosave = cli('post', 'create', '--post_type=revision', `--post_parent=${herbstmarkt}`, '--post_status=inherit', `--post_name=${herbstmarkt}-autosave-v1`, '--post_title=Herbstmarkt', '--porcelain');

        try {
            for (const number of [herbstmarkt, picture, kaffeepause, autosave]) {
                expect(await visit(request, ...comment(number)), String(number)).toEqual(unknown);
            }
        } finally {
            cli('post', 'delete', autosave, '--force');
        }

        // A shown design takes no comments, and says so, as before.
        expect((await visit(request, ...comment(konfetti))).status).toBe(403);

        // The comment a reply answers WordPress looks up before the post, and refuses a reply to one that does
        // not exist. A comment of one of them – older than its wait, or from staff – is such a one, whatever
        // post the reply is for; one of a shown design is let through to the post, as a reply to none is.
        const [ofDesign, ofPicture, ofKaffeepause, ofShown] = [herbstmarkt, picture, kaffeepause, konfetti].map((post) => cli('comment', 'create', `--comment_post_ID=${post}`, '--comment_content=Prüfung', '--comment_author=Prüfung', '--comment_approved=1', '--porcelain'));
        const reply = (parent, post = missing) => ['POST', '/wp-comments-post.php', [], { comment_post_ID: String(post), comment_parent: String(parent), comment: 'Prüfung', author: 'Prüfung', email: 'pruefung@example.com' }];

        try {
            await alike([ofDesign, ofPicture, ofKaffeepause].flatMap((parent) => [missing, konfetti].map((post) => [`reply to ${parent} for ${post}`, () => visit(request, ...reply(parent, post)), () => visit(request, ...reply(missing, post))])));

            const toShown = await visit(request, ...reply(ofShown));

            expect(toShown).toEqual(await visit(request, ...reply(0)));
            expect(toShown.status).toBe(200);
        } finally {
            cli('comment', 'delete', ofDesign, ofPicture, ofKaffeepause, ofShown, '--force');
        }
    });

    test('a customer is answered about them as about a number that does not exist, also by the administration\'s requests', async ({ page }, testInfo) => {
        const login = `kunde${testInfo.project.name.replace(/\W/g, '')}${Date.now()}`;
        const password = `Kunde-${Date.now()}`;
        const herbstmarkt = designId('beispiel-herbstmarkt');
        const picture = cli('post', 'meta', 'get', herbstmarkt, '_thumbnail_id');
        const konfetti = designId('beispiel-konfetti');
        // Comments of the design and its picture – older than its wait, or from staff –, and of a shown design.
        const [ofDesign, ofPicture, ofShown] = [herbstmarkt, picture, konfetti].map((post) => cli('comment', 'create', `--comment_post_ID=${post}`, '--comment_content=Prüfung', '--comment_author=Prüfung', '--comment_approved=1', '--porcelain'));

        cli('user', 'create', login, `${login}@example.com`, '--role=customer', `--user_pass=${password}`);

        try {
            await page.goto('/mein-konto/');
            await page.locator('#username').fill(login);
            await page.locator('#password').evaluate((field, value) => {
                field.value = value;
            }, password);
            await page.getByRole('button', { name: 'Anmelden', exact: true }).click();
            await expect(page.locator('.woocommerce-MyAccount-navigation')).toBeVisible();

            // Status, every header but the date and the key of the login, and the body – the number asked for
            // put in its place where it comes back, and the time, where a request is answered with it. The number
            // comes back as a word of its own in WordPress' sentences ("Kommentar 12 existiert nicht"), which their
            // translators revise without a new version number, and once put a no-break space before it: so it is
            // found between white space of any kind – and not wherever its digits stand, as in position='1'.
            const said = async (response, number) => {
                const { date, 'x-wp-nonce': nonce, ...headers } = response.headers();
                const text = (await response.text()).replace(/^[0-9]{10}$/, '<time>');
                const body = number === undefined ? text : text.replace(new RegExp(`(?<=\\s)${number}(?=\\s)`, 'g'), '<asked>');

                return { status: response.status(), headers, body };
            };
            const ajax = async (form, number) => said(await page.request.post('/wp-admin/admin-ajax.php', { form, maxRedirects: 0 }), number);
            // The key WordPress' scripts send along with the interface's requests, asked for first and alone: on a
            // new site WooCommerce finishes its installation on the first request of the administration, and
            // requests that come at once would each make its tables and write the others' into the error log.
            const headers = { 'X-WP-Nonce': await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text() };

            // WordPress' administration answers requests of its pages for anybody logged in: unlocking a post
            // after editing it, and the editor's preview of pictures – by their numbers, or those of a post.
            const posts = [
                (number) => ({ action: 'wp-remove-post-lock', post_ID: String(number), active_post_lock: '1:1' }),
                (number) => ({ action: 'parse-media-shortcode', type: 'gallery', shortcode: `[gallery ids="${number}" link="file"]` }),
                (number) => ({ action: 'parse-media-shortcode', type: 'gallery', shortcode: `[gallery include="${number}"]` }),
                (number) => ({ action: 'parse-media-shortcode', type: 'gallery', shortcode: `[gallery id="${number}"]` }),
                (number) => ({ action: 'parse-media-shortcode', type: 'gallery', shortcode: '[gallery]', post_ID: String(number) }),
            ];

            await alike([herbstmarkt, picture, designId('beispiel-kaffeepause')].flatMap((number) => posts.map((form) => [JSON.stringify(form(number)), () => ajax(form(number), number), () => ajax(form(missing), missing)])));

            // Deleting and approving a comment, which it looks up before it asks whether the customer may.
            await alike([ofDesign, ofPicture].flatMap((comment) => ['delete-comment', 'dim-comment'].map((action) => [`${action} ${comment}`, () => ajax({ action, id: comment }, comment), () => ajax({ action, id: String(missing) }, missing)])));

            // A new comment through the interface, written with that key.
            const comment = async (form, number) => said(await page.request.post('/wp-json/wp/v2/comments', { headers, form, maxRedirects: 0 }), number);

            await alike([herbstmarkt, picture].map((number) => [`comment for ${number}`, () => comment({ post: number, content: 'Prüfung' }, number), () => comment({ post: String(missing), content: 'Prüfung' }, missing)]));

            // A reply through WordPress' form for comments, which looks up the comment it answers before the post.
            const reply = async (parent) => said(await page.request.post('/wp-comments-post.php', { form: { comment_post_ID: String(missing), comment_parent: String(parent), comment: 'Prüfung' }, maxRedirects: 0 }));

            await alike([ofDesign, ofPicture].map((parent) => [`reply to ${parent}`, () => reply(parent), () => reply(missing)]));

            // A shown design is a post like any other there: it may not be unlocked, it takes no comments, and a
            // comment of it may not be deleted or approved – it exists; a reply to it goes on to the post.
            expect((await ajax(posts[0](konfetti))).body).toBe('-1');
            expect(JSON.parse((await comment({ post: konfetti, content: 'Prüfung' })).body).code).toBe('rest_comment_closed');
            expect([(await ajax({ action: 'delete-comment', id: ofShown })).body, (await ajax({ action: 'dim-comment', id: ofShown })).body]).toEqual(['-1', '-1']);
            expect((await reply(ofShown)).status).toBe(200);
        } finally {
            cli('comment', 'delete', ofDesign, ofPicture, ofShown, '--force');
            cli('user', 'delete', login, '--yes');
        }
    });

    test('a review of a product still goes through WordPress\' form for comments', async ({ request }) => {
        const product = cli('eval', 'echo wc_get_products(["type" => "variable", "limit" => 1, "return" => "ids"])[0];');
        const review = () => request.post('/wp-comments-post.php', {
            form: { comment_post_ID: product, comment: 'Prüfung einer Bewertung', author: 'Prüfung', email: 'pruefung@example.com', rating: '5' },
            maxRedirects: 0,
        });

        // The shop takes no reviews (tools/dev/shop-settings.php): WooCommerce closes them.
        expect((await review()).status()).toBe(403);

        const reviews = cli('option', 'get', 'woocommerce_enable_reviews');

        cli('option', 'update', 'woocommerce_enable_reviews', 'yes');

        try {
            const response = await review();

            expect(response.status()).toBe(302);
            expect(response.headers().location).toContain(cli('eval', `echo get_permalink(${Number(product)});`));
            expect(cli('comment', 'list', `--post_id=${product}`, '--status=all', '--type=review', '--format=count')).toBe('1');
        } finally {
            cli('option', 'update', 'woocommerce_enable_reviews', reviews);

            for (const id of cli('comment', 'list', `--post_id=${product}`, '--status=all', '--format=ids').split(' ').filter(Boolean)) {
                cli('comment', 'delete', id, '--force');
            }
        }
    });

    test('a reply to a review of a product still goes through WordPress\' form for comments', async ({ request }) => {
        const product = cli('eval', 'echo wc_get_products(["type" => "variable", "limit" => 1, "return" => "ids"])[0];');
        const reviews = cli('option', 'get', 'woocommerce_enable_reviews');

        cli('option', 'update', 'woocommerce_enable_reviews', 'yes');

        try {
            // The review is written here rather than through the form: WordPress refuses a second comment from the
            // same address within seconds.
            const review = cli('comment', 'create', `--comment_post_ID=${product}`, '--comment_content=Prüfung einer Bewertung', '--comment_author=Prüfung', '--comment_type=review', '--comment_approved=1', '--porcelain');
            const response = await request.post('/wp-comments-post.php', {
                form: { comment_post_ID: product, comment_parent: review, comment: 'Prüfung einer Antwort', author: 'Antwort', email: 'antwort@example.com' },
                maxRedirects: 0,
            });

            expect(response.status()).toBe(302);
            expect(response.headers().location).toContain(cli('eval', `echo get_permalink(${Number(product)});`));
            expect(cli('comment', 'list', `--post_id=${product}`, '--status=all', `--parent=${review}`, '--format=count')).toBe('1');
        } finally {
            cli('option', 'update', 'woocommerce_enable_reviews', reviews);

            for (const id of cli('comment', 'list', `--post_id=${product}`, '--status=all', '--format=ids').split(' ').filter(Boolean)) {
                cli('comment', 'delete', id, '--force');
            }
        }
    });

    test('a picture a shown design took from one that is not shown does not lead to that one', async ({ request, baseURL }) => {
        // Uploaded for "Herbstmarkt", its address would lead through that design's: /design/beispiel-herbstmarkt/<picture>/.
        const konfetti = designId('beispiel-konfetti');
        const herbstmarkt = designId('beispiel-herbstmarkt');
        const checked = cli('post', 'meta', 'get', konfetti, '_thumbnail_id');
        const picture = cli('post', 'meta', 'get', herbstmarkt, '_thumbnail_id');
        const slug = cli('post', 'get', picture, '--field=post_name');
        const own = `${baseURL}/?attachment_id=${picture}`;
        const away = '/design/beispiel-herbstmarkt/';
        let pages;

        cli('post', 'meta', 'update', konfetti, '_thumbnail_id', picture);
        release(konfetti);

        try {
            // Shown now, by an address of its own: in the interface, and in its embed. There it has no post,
            // as WordPress tells of a picture uploaded for none, and nothing leads on to that design.
            const media = await (await request.get(`/wp-json/wp/v2/media/${picture}?_embed=1`)).json();

            expect(media.link).toBe(own);
            expect(media.post).toBeNull();
            expect(JSON.stringify(media._links)).not.toContain(`/stiqon_design/${herbstmarkt}`);
            expect(media._embedded).toBeUndefined();

            // The list of that design's pictures is one of a number that does not exist.
            const listed = (number) => [
                ['GET', `/wp-json/wp/v2/media?parent=${number}`],
                ['GET', `/wp-json/wp/v2/media?parent=${number}&page=2`],
                ['GET', `/wp-json/wp/v2/media?parent=${number}&per_page=1&_envelope=1`],
                ['HEAD', `/wp-json/wp/v2/media?parent=${number}`],
                ['GET', `/wp-json/wp/v2/media?parent[]=${number}&parent[]=${missing - 1}`],
                ['GET', `/wp-json/wp/v2/media?parent_exclude=${number}&per_page=100`],
            ];

            await alike(listed(herbstmarkt).map(([method, path], index) => [`${method} ${path}`, () => answer(request, method, path, herbstmarkt), () => answer(request, ...listed(missing)[index], missing)]));

            const embed = await request.get(`/wp-json/oembed/1.0/embed?url=${encodeURIComponent(own)}`);

            expect(embed.status()).toBe(200);
            expect((await embed.json()).html).not.toContain(away);

            // Its page, where pages of pictures are switched on, and the way there from the design's address.
            pages = cli('option', 'get', 'wp_attachment_pages_enabled');
            cli('option', 'update', 'wp_attachment_pages_enabled', '1');

            for (const path of [`/?attachment_id=${picture}`, `/?attachment_id=${picture}&embed=true`]) {
                const response = await request.get(path, { maxRedirects: 0 });

                expect(response.status(), path).toBe(200);
                expect(await response.text(), path).not.toContain(away);
            }

            for (const design of ['beispiel-herbstmarkt', 'beispiel-nichtda']) {
                expect((await request.get(`/design/${design}/${slug}/`, { maxRedirects: 0 })).headers().location, design).toBe(own);
            }
        } finally {
            if (pages !== undefined) {
                cli('option', 'update', 'wp_attachment_pages_enabled', pages);
            }

            cli('post', 'meta', 'update', konfetti, '_thumbnail_id', checked);
            release(konfetti);
        }
    });

    test('staff see them in WordPress\' interface, and edit them', async ({ page, isMobile }) => {
        test.skip(isMobile, 'The administration is tested on the desktop.');

        const id = designId('beispiel-herbstmarkt');
        const picture = cli('post', 'meta', 'get', id, '_thumbnail_id');
        const excerpt = cli('post', 'get', id, '--field=post_excerpt');

        await logInAsAdministrator(page);

        // The key WordPress' own scripts send along with the login (a "nonce").
        const headers = { 'X-WP-Nonce': await (await page.request.get('/wp-admin/admin-ajax.php?action=rest-nonce')).text() };
        const get = async (path) => page.request.get(path, { headers });

        expect((await (await get(`/wp-json/wp/v2/STIQON_DESIGN/${id}`)).json()).title.rendered).toBe('Herbstmarkt');
        expect((await (await get(`/wp-json/wp/v2/media/${picture}`)).json()).id).toBe(Number(picture));
        expect((await (await get(`/wp-json/wp/v2/media?include=${picture}`)).json()).map((item) => item.id)).toEqual([Number(picture)]);
        expect((await (await get(`/wp-json/wp/v2/search?include=${id}`)).json()).map((result) => result.title)).toEqual(['Herbstmarkt']);
        expect((await (await get(`/wp-json/wp/v2/stiqon_design_occasion?post=${id}`)).json()).map((term) => term.slug)).toContain('feier');
        expect((await get(`/wp-json/wp/v2/stiqon_design/${id}/autosaves`)).status()).toBe(200);

        // The editor's preview of its picture, which a customer is refused, and of its pictures by the design.
        for (const shortcode of [`[gallery ids="${picture}"]`, `[gallery id="${id}"]`]) {
            const preview = await page.request.post('/wp-admin/admin-ajax.php', { form: { action: 'parse-media-shortcode', type: 'gallery', shortcode } });

            expect((await preview.json()).data?.body ?? '', shortcode).toContain('beispiel-herbstmarkt');
        }

        // In WordPress' form for comments, a reply to a comment of it goes on to the post, which here does not
        // exist; a reply to a comment that does not exist is refused.
        const comment = cli('comment', 'create', `--comment_post_ID=${id}`, '--comment_content=Prüfung', '--comment_author=Prüfung', '--comment_approved=1', '--porcelain');
        const reply = async (parent) => (await page.request.post('/wp-comments-post.php', { form: { comment_post_ID: String(missing), comment_parent: String(parent), comment: 'Prüfung' }, maxRedirects: 0 })).status();

        try {
            expect([await reply(comment), await reply(missing)]).toEqual([200, 403]);
        } finally {
            cli('comment', 'delete', comment, '--force');
        }

        try {
            const edited = await page.request.post(`/wp-json/wp/v2/stiqon_design/${id}`, { headers, data: { excerpt: 'Für die Prüfung geändert.' } });

            expect(edited.status()).toBe(200);
            expect(cli('post', 'get', id, '--field=post_excerpt')).toBe('Für die Prüfung geändert.');
        } finally {
            cli('post', 'update', id, `--post_excerpt=${excerpt}`);
        }
    });

    test('the interface counts the occasions of shown designs only', async ({ page }) => {
        const occasions = await (await page.request.get('/wp-json/wp/v2/stiqon_design_occasion')).json();

        // Feier: "Konfetti", "Gartenfest" and "Sommerkonzert" – not "Herbstmarkt" and "Kaffeepause".
        expect(occasions.map((term) => [term.slug, term.count])).toEqual([['eroeffnung', 3], ['feier', 3], ['rabattaktion', 2]]);
    });

    test('the interface orders the media and occasions by the counts it shows, both ways', async ({ request }) => {
        const ordered = async (taxonomy, order) => (await (await request.get(`/wp-json/wp/v2/${taxonomy}?orderby=count&order=${order}&per_page=100`)).json()).map((term) => [term.slug, term.count]);
        const lists = async () => Object.fromEntries(await Promise.all(['stiqon_design_medium', 'stiqon_design_occasion'].map(async (taxonomy) => [taxonomy, [await ordered(taxonomy, 'desc'), await ordered(taxonomy, 'asc')]])));
        const before = await lists();
        // Designs no one sees carry a medium and an occasion more, which WordPress counts and would order
        // by: those of the two they do not carry yet – only those are taken away again.
        const kept = [designId('beispiel-herbstmarkt'), designId('beispiel-kaffeepause')];
        const added = JSON.parse(cli('eval', `$added = []; foreach ([${kept}] as $id) { foreach (["stiqon_design_medium" => "textilien", "stiqon_design_occasion" => "rabattaktion"] as $taxonomy => $slug) { if (! has_term($slug, $taxonomy, $id)) { wp_add_object_terms($id, $slug, $taxonomy); $added[] = [$id, $slug, $taxonomy]; } } } echo wp_json_encode($added);`));

        try {
            expect(added, 'the designs no one sees carry textilien and rabattaktion already: nothing tests the order').not.toEqual([]);

            for (const [taxonomy, [desc, asc]] of Object.entries(await lists())) {
                const counts = desc.map(([, count]) => count);

                // The terms of shown designs, all of them – an empty list would be in any order.
                expect(desc.map(([slug]) => slug).sort(), taxonomy).toEqual(taxonomy === 'stiqon_design_medium' ? ['flyer', 'plakate', 'sticker', 'textilien'] : ['eroeffnung', 'feier', 'rabattaktion']);
                // In the order of the counts shown; ascending is descending turned round, same counts included.
                expect(counts, taxonomy).toEqual([...counts].sort((a, b) => b - a));
                expect(asc, taxonomy).toEqual([...desc].reverse());
                // What visitors do not see does not weigh in: not even where two counts are the same.
                expect([desc, asc], taxonomy).toEqual(before[taxonomy]);
            }
        } finally {
            cli('eval', `foreach (json_decode('${JSON.stringify(added)}', true) as [$id, $slug, $taxonomy]) { wp_remove_object_terms($id, $slug, $taxonomy); }`);
        }
    });

    test('a released design that loses its release goes', async ({ page }) => {
        const id = designId('beispiel-konfetti');

        cli('post', 'meta', 'delete', id, '_stiqon_design_released');

        try {
            expect((await page.goto('/design/beispiel-konfetti/')).status()).toBe(404);
            await page.goto('/design/');
            await expect(titles(page)).toHaveCount(shown.length - 1);
        } finally {
            release(id);
        }
    });

    test('a new picture needs a release of its own', async ({ page }) => {
        const konfetti = designId('beispiel-konfetti');
        const kaffeepause = designId('beispiel-kaffeepause');
        const checked = cli('post', 'meta', 'get', konfetti, '_thumbnail_id');
        const other = cli('post', 'meta', 'get', designId('beispiel-herbstmarkt'), '_thumbnail_id');

        // Exchanged after the release: the new picture was not checked.
        cli('post', 'meta', 'update', konfetti, '_thumbnail_id', other);
        // Released while it had none: its first picture was not checked either.
        cli('post', 'meta', 'update', kaffeepause, '_thumbnail_id', other);

        try {
            expect((await page.goto('/design/beispiel-konfetti/')).status()).toBe(404);
            expect((await page.goto('/design/beispiel-kaffeepause/')).status()).toBe(404);
            await page.goto('/design/');
            await expect(titles(page)).toHaveText(shown.filter((title) => title !== 'Konfetti'));
        } finally {
            cli('post', 'meta', 'update', konfetti, '_thumbnail_id', checked);
            cli('post', 'meta', 'delete', kaffeepause, '_thumbnail_id');
        }

        expect((await page.goto('/design/beispiel-konfetti/')).status()).toBe(200);
    });
});

test.describe('the medium in the administration', () => {
    test('offers the twelve areas to tick, and nothing else', async ({ page, isMobile }) => {
        test.skip(isMobile, 'The administration is tested on the desktop.');

        const stray = cli('term', 'create', 'stiqon_design_medium', 'Messe', '--slug=messe', '--porcelain');
        const id = cli('post', 'create', '--post_type=stiqon_design', '--post_status=draft', '--post_title=Entwurf', '--porcelain');

        cli('post', 'term', 'set', id, 'stiqon_design_medium', 'flyer', 'messe', '--by=slug');

        try {
            await logInAsAdministrator(page);
            await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

            const box = page.locator('#tagsdiv-stiqon_design_medium');

            // A checkbox per area, in the shop's order – no box to type any word into.
            await expect(box.getByRole('checkbox')).toHaveCount(areas.length);
            expect(await box.locator('label').allTextContents()).toEqual(areas.map((area) => ` ${area}`));
            await expect(box.getByRole('textbox')).toHaveCount(0);
            await expect(box.getByRole('checkbox', { name: 'Flyer' })).toBeChecked();
            await expect(box).toContainText('Kein Bereich des Shops und deshalb ohne Wirkung: „Messe“.');

            // The hint under the title names the areas.
            await expect(page.getByText(`– ${areas.slice(0, -1).join(', ')} oder ${areas.at(-1)}.`)).toBeVisible();

            await box.getByRole('checkbox', { name: 'Flyer' }).uncheck();
            await box.getByRole('checkbox', { name: 'Plakate' }).check();
            await box.getByRole('checkbox', { name: 'Werbetechnik' }).check();
            await page.locator('#save-post').click();
            await expect(page.locator('#message')).toBeVisible();

            expect(cli('post', 'term', 'list', id, 'stiqon_design_medium', '--field=slug').split('\n').sort()).toEqual(['plakate', 'werbetechnik']);

            // Ticking none takes every medium away.
            await box.getByRole('checkbox', { name: 'Plakate' }).uncheck();
            await box.getByRole('checkbox', { name: 'Werbetechnik' }).uncheck();
            await page.locator('#save-post').click();
            await expect(page.locator('#message')).toBeVisible();

            expect(cli('post', 'term', 'list', id, 'stiqon_design_medium', '--format=count')).toBe('0');
        } finally {
            cli('post', 'delete', id, '--force');
            cli('term', 'delete', 'stiqon_design_medium', stray);
        }
    });
});

test.describe('the release in the administration', () => {
    test.use({ expectedStatuses: [404] });

    test('is given for the picture, taken back by unticking, and lost with a new picture', async ({ page, request, isMobile }) => {
        test.skip(isMobile, 'The administration is tested on the desktop.');

        const id = designId('beispiel-herbstmarkt');
        const picture = cli('post', 'meta', 'get', id, '_thumbnail_id');
        const visitor = async () => (await request.get('/design/beispiel-herbstmarkt/')).status();
        const edit = async () => {
            await page.goto(`/wp-admin/post.php?post=${id}&action=edit`);

            return page.getByLabel('Freigegeben: Ähnlichkeits- und Markenprüfung erledigt');
        };
        const save = async () => {
            await page.locator('#publish').click();
            await expect(page.locator('#message')).toContainText('aktualisiert');
        };
        const release = async () => page.locator('#the-list tr', { hasText: 'Herbstmarkt' }).locator('td.column-stiqon_release').textContent();

        await logInAsAdministrator(page);

        try {
            let box = await edit();

            // What it takes for a design to appear, said under the title; and the box for its provenance.
            await expect(page.getByText('Ein Design erscheint im Shop erst, wenn es veröffentlicht ist, ein Vorschaubild hat und dieses Bild')).toBeVisible();
            await expect(page.locator('#stiqon-design-provenance').getByRole('heading', { name: 'Herkunft und Freigabe' })).toBeVisible();
            await expect(box).not.toBeChecked();

            // Before the release the editor may look at it; nobody else.
            expect((await page.goto('/design/beispiel-herbstmarkt/?preview=true')).status()).toBe(200);
            await expect(page.getByRole('heading', { level: 1 })).toHaveText('Herbstmarkt');
            expect((await request.get('/design/beispiel-herbstmarkt/?preview=true')).status()).toBe(404);

            box = await edit();
            await box.check();
            await save();
            expect(cli('post', 'meta', 'get', id, '_stiqon_design_released')).toBe(picture);
            expect(await visitor()).toBe(200);

            await page.goto('/wp-admin/edit.php?post_type=stiqon_design');
            expect(await release()).toBe('Ja – im Shop');

            // Another picture: not the one that was checked.
            cli('post', 'meta', 'update', id, '_thumbnail_id', cli('post', 'meta', 'get', designId('beispiel-konfetti'), '_thumbnail_id'));
            expect(await visitor()).toBe(404);
            await page.reload();
            expect(await release()).toBe('Nein – neues Vorschaubild, nicht freigegeben');
            box = await edit();
            await expect(box).not.toBeChecked();
            await expect(page.getByText('Das Vorschaubild ist nicht mehr das freigegebene.')).toBeVisible();
            cli('post', 'meta', 'update', id, '_thumbnail_id', picture);

            box = await edit();
            await expect(box).toBeChecked();
            await box.uncheck();
            await save();
            expect(cli('post', 'meta', 'list', id, '--keys=_stiqon_design_released', '--format=count')).toBe('0');
            expect(await visitor()).toBe(404);

            await page.goto('/wp-admin/edit.php?post_type=stiqon_design');
            expect(await release()).toBe('Nein – nicht freigegeben');
        } finally {
            cli('post', 'meta', 'update', id, '_thumbnail_id', picture);
            cli('eval', `delete_post_meta(${Number(id)}, '_stiqon_design_released');`);
        }
    });
});
