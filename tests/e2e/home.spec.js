import { test, expect, accessibilityViolations, logInAsAdministrator } from './fixtures.js';

// The areas of the shop in the order of the navigation (stiqon_area_definitions() in the theme).
const areas = ['Sticker', 'Flyer', 'Visitenkarten', 'Karten', 'Briefpapier', 'Broschüren', 'Plakate', 'Kalender', 'Werbetechnik', 'Verpackungen', 'Textilien', 'Werbeartikel'];
const slugs = ['sticker', 'flyer', 'visitenkarten', 'karten', 'briefpapier', 'broschueren', 'plakate', 'kalender', 'werbetechnik', 'verpackungen', 'textilien', 'werbeartikel'];

test.describe('home page', () => {
    test('leads with one action and offers the assortment', async ({ page }) => {
        await page.goto('/');

        // The headline carries two product views between its words. They are decoration:
        // the heading's name is the sentence alone – and so is its text, because the
        // views shown there have no lettering that would end up in search results.
        const headline = page.getByRole('heading', { level: 1, name: 'Werbemittel, die haften bleiben.', exact: true });

        await expect(headline).toBeVisible();
        await expect(headline.locator('[data-mockup]')).toHaveCount(2);
        await expect(headline).toHaveText('Werbemittel, die haften bleiben.');

        const main = page.getByRole('main');

        await expect(main.getByRole('button', { name: 'Motiv wählen' }).first()).toBeVisible();
        await expect(main.getByRole('link', { name: 'Sortiment ansehen' }).first()).toHaveAttribute('href', /\/#werbemittel$/);

        for (const title of ['Erst ansehen, dann bestellen.', 'Beliebte Produkte', 'Unser Sortiment', 'In drei Schritten zum fertigen Werbemittel', 'Gut zu wissen']) {
            await expect(page.getByRole('heading', { level: 2, name: title })).toBeVisible();
        }
    });

    test('a tile opens its area and the navigation marks it', async ({ page, isMobile }) => {
        await page.goto('/');

        // The link is the title alone – the lettering of the sample motif is not link text –
        // but the whole tile is its target, down to the drawing at the bottom.
        const link = page.getByRole('link', { name: 'Runde Sticker', exact: true });
        const tile = page.getByRole('listitem').filter({ has: link });
        const size = await tile.boundingBox();

        await expect(link).toHaveText('Runde Sticker');
        await tile.click({ position: { x: size.width / 2, y: size.height - 12 } });

        await expect(page).toHaveURL(/\/sticker\/$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Sticker');

        if (isMobile) {
            await page.locator('header summary').click();
        } else {
            // The area marks itself in the row of the areas below the registers …
            const areas = page.getByRole('navigation', { name: 'Bereiche' });

            await expect(areas.getByRole('link', { name: 'Sticker' })).toHaveAttribute('aria-current', 'page');
            await expect(areas.getByRole('link', { name: 'Flyer' })).not.toHaveAttribute('aria-current');
        }

        // … and the header its register. Only one of the two header navigations
        // (wide or small screens) is exposed at a time.
        const navigation = page.getByRole('navigation', { name: 'Hauptnavigation' });

        await expect(navigation.getByRole('link', { name: 'Produkte' })).toHaveAttribute('aria-current', 'true');
        await expect(navigation.getByRole('link', { name: 'Design' })).not.toHaveAttribute('aria-current');

        if (isMobile) {
            // The menu lists the areas – the registers keep to their row above it – and marks this one, and only this one.
            const menu = page.getByRole('navigation', { name: 'Menü' });

            await expect(menu.getByRole('link', { name: 'Sticker' })).toHaveAttribute('aria-current', 'page');
            await expect(menu.getByRole('link', { name: 'Flyer' })).not.toHaveAttribute('aria-current');
            await expect(menu.locator('a[aria-current]')).toHaveText(['Sticker']);
        }
    });

    test('a question opens its answer', async ({ page }) => {
        await page.goto('/');

        const answer = page.getByText('Für die Vorschau bleibt das Bild in Ihrem Browser.');

        await expect(answer).toBeHidden();
        await page.getByText('Wird mein Bild dabei hochgeladen?').click();
        await expect(answer).toBeVisible();
    });

    test('the skip link is the first stop for the keyboard and jumps to the content', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Keyboard navigation is checked on the desktop viewport.');

        await page.goto('/');
        await page.keyboard.press('Tab');

        const skipLink = page.getByRole('link', { name: 'Zum Inhalt springen' });

        await expect(skipLink).toBeFocused();
        await expect(skipLink).toBeInViewport();

        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/#inhalt$/);
    });

    test('the row of examples starts on the line of the page column', async ({ page }) => {
        await page.goto('/');

        // Scroll snapping once pulled the first card out to the window's edge.
        const row = page.getByRole('region', { name: 'Beispiele: Motive auf unseren Produkten' });
        const heading = await page.getByRole('heading', { level: 2, name: 'Erst ansehen, dann bestellen.' }).boundingBox();
        const first = await row.locator('> *').first().boundingBox();

        expect(await row.evaluate((element) => element.scrollLeft)).toBe(0);
        expect(Math.round(first.x)).toBe(Math.round(heading.x));
    });

    test('the row of examples moves with its buttons', async ({ page, isMobile }) => {
        test.skip(isMobile, 'A finger swipes the row; the buttons are for pointers that cannot.');

        await page.goto('/');

        const row = page.getByRole('region', { name: 'Beispiele: Motive auf unseren Produkten' });
        const previous = page.getByRole('button', { name: 'Vorherige Beispiele' });
        const next = page.getByRole('button', { name: 'Weitere Beispiele' });
        const position = () => row.evaluate((element) => element.scrollLeft);

        await expect(previous).toBeDisabled();
        await expect(next).toBeEnabled();

        await next.click();
        await expect.poll(position).toBeGreaterThan(100);
        await expect(previous).toBeEnabled();

        await previous.click();
        await expect.poll(position).toBe(0);
        await expect(previous).toBeDisabled();
    });

    test('at the end of the row its button goes out of use without dropping the keyboard focus', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Keyboard navigation is checked on the desktop viewport.');

        await page.goto('/');

        const next = page.getByRole('button', { name: 'Weitere Beispiele' });

        await next.focus();

        // A real "disabled" would throw the focus back to the top of the page here.
        for (let presses = 0; presses < 12 && await next.isEnabled(); presses += 1) {
            await page.keyboard.press('Enter');
            await page.waitForTimeout(350);
        }

        await expect(next).toBeDisabled();
        await expect(next).toBeFocused();
    });

    test('the buttons of the row depend on the pointer, not on the width of the window', async ({ page, isMobile }) => {
        const next = page.getByRole('button', { name: 'Weitere Beispiele' });

        await page.goto('/');

        if (isMobile) {
            // A phone: the row is swiped.
            await expect(next).toBeHidden();

            return;
        }

        // A laptop at 200 % zoom is this narrow and still has a mouse – which cannot
        // swipe, and the row shows no scrollbar.
        await page.setViewportSize({ width: 683, height: 800 });
        await expect(next).toBeVisible();

        await next.click();
        await expect.poll(() => page.getByRole('region', { name: 'Beispiele: Motive auf unseren Produkten' }).evaluate((element) => element.scrollLeft)).toBeGreaterThan(100);
    });

    test('the row of examples can be reached and moved with the keyboard', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Keyboard navigation is checked on the desktop viewport.');

        await page.goto('/');

        const row = page.getByRole('region', { name: 'Beispiele: Motive auf unseren Produkten' });

        await row.focus();
        await expect(row).toBeFocused();
        await page.keyboard.press('ArrowRight');
        await expect.poll(() => row.evaluate((element) => element.scrollLeft)).toBeGreaterThan(0);
    });
});

test.describe('print suppliers', () => {
    test('stay behind the scenes: the home page neither names them nor links to them', async ({ page, baseURL }) => {
        await page.goto('/');

        // Who prints is the shop's business. The overview of suppliers is a page of the administration.
        await expect(page.locator('body')).not.toContainText(/Druckanbieter|Schnittstelle/);

        const elsewhere = await page.locator('a[href]').evaluateAll(
            (links, origin) => links.map((link) => link.href).filter((href) => /^https?:/.test(href) && new URL(href).origin !== origin),
            new URL(baseURL).origin,
        );

        expect(elsewhere).toEqual([]);
    });
});

test.describe('without JavaScript', () => {
    test('nothing is offered that could not work', async ({ browser, baseURL, isMobile }) => {
        const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport: isMobile ? { width: 390, height: 844 } : { width: 1440, height: 900 } });
        const page = await context.newPage();

        await page.goto('/');

        // Choosing a motif and moving the row need the script …
        await expect(page.getByRole('button', { name: /Motiv/ })).toHaveCount(0);
        await expect(page.getByRole('button', { name: 'Weitere Beispiele' })).toHaveCount(0);
        await expect(page.getByText('Ihr Bild bleibt in Ihrem Browser')).toBeHidden();

        // … the way into the shop does not.
        await page.locator('section[aria-labelledby="werbemittel"]').getByRole('link', { name: 'Sticker', exact: true }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Sticker');
        await expect(page.locator('[data-mockup]')).toHaveCount(20);

        await context.close();
    });
});

test.describe('mobile navigation', () => {
    test('opens and closes', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'The menu only exists on small screens.');

        await page.goto('/');

        const menu = page.locator('header details');
        const toggle = menu.locator('summary');
        const navigation = page.getByRole('navigation', { name: 'Menü' });

        await expect(toggle).toHaveAccessibleName('Menü');
        await expect(menu).not.toHaveAttribute('open');
        await expect(navigation).toBeHidden();

        await toggle.click();
        await expect(menu).toHaveAttribute('open');
        // The areas first, in their order: the registers keep to their row above the menu.
        await expect(navigation.getByRole('link').first()).toHaveText(areas[0]);
        await expect(navigation.getByRole('link').nth(1)).toHaveText(areas[1]);
        await expect(navigation.getByRole('link', { name: 'Flyer' })).toBeVisible();
        await expect(navigation.getByRole('button', { name: 'Eigenes Motiv ausprobieren' })).toBeVisible();

        await toggle.click();
        await expect(menu).not.toHaveAttribute('open');
        await expect(navigation).toBeHidden();
    });

    // Every control of the header has room for a finger, 44 px each way – the logo, the way home, too: its
    // link reaches above and below the 32 px picture, inside the bar, which keeps its height (the menu's
    // panel reckons with it, see header.php).
    test('every control of the header takes a finger\'s tap on 44 px, the logo too', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'Phone widths.');

        for (const width of [360, 390]) {
            await page.setViewportSize({ width, height: 800 });
            await page.goto('/');

            // Shown ones only: the closed menu's entries keep their boxes, unrendered.
            const targets = await page.locator('header').locator('a:visible, summary:visible, button:visible').evaluateAll((elements) => elements
                .map((element) => {
                    const box = element.getBoundingClientRect();

                    return { name: element.getAttribute('aria-label') ?? element.innerText.trim(), width: Math.round(box.width), height: Math.round(box.height) };
                }));

            expect(targets.map(({ name }) => name), `${width} px`).toContain('Stiqon – zur Startseite');
            expect(targets.filter((target) => target.width < 44 || target.height < 44), `${width} px`).toEqual([]);

            // The header's; the footer has a way home of its own.
            const logo = page.locator('header').getByRole('link', { name: 'Stiqon – zur Startseite' });
            const [link, picture, bar, header] = await Promise.all([logo, logo.locator('img'), page.locator('header > div').first(), page.locator('header')].map((element) => element.boundingBox()));

            expect(picture.height, `${width} px`).toBe(32);
            expect(picture.y - link.y, `${width} px`).toBe(link.y + link.height - (picture.y + picture.height));
            expect([bar.height, header.height], `${width} px`).toEqual([72, 112]);
        }
    });

    // Open, the panel lies over the page. A keyboard that tabs past its last entry must not land on links
    // hidden under it (WCAG 2.4.11): the menu closes as the focus leaves it. Escape closes it too, back
    // to its toggle, and so does a tap beside it. The same holds at 400 % zoom on a laptop, which is this width.
    // Inside, every entry's focus ring stays whole, though the panel cuts off what reaches beyond it. Here the
    // list fits, and only its first line comes close to the panel's top; where the panel scrolls, the keyboard
    // brings each entry close to its edge: see "keeps every entry's focus ring whole as it scrolls" below.
    test('closes as the focus leaves it, at Escape and at a tap beside it', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'The menu only exists on small screens.');

        await page.setViewportSize({ width: 375, height: 812 });
        await page.goto('/');

        const menu = page.locator('header details');
        const toggle = menu.locator('summary');
        await toggle.click();
        await expect(menu).toHaveAttribute('open');

        const entries = await menu.locator('nav a:visible, nav button:visible').count();

        // Every area, and the account and the motif button after them.
        expect(entries).toBeGreaterThanOrEqual(areas.length + 2);

        let left = false;

        // Past every entry of the menu and a few links beyond it.
        for (let step = 0; step < entries + 4; step++) {
            await page.keyboard.press('Tab');

            const state = await page.evaluate(() => {
                const focused = document.activeElement;
                const box = focused.getBoundingClientRect();
                const x = Math.min(Math.max(box.left + box.width / 2, 0), window.innerWidth - 1);
                const y = Math.min(Math.max(box.top + box.height / 2, 0), window.innerHeight - 1);
                const top = document.elementFromPoint(x, y);
                const details = document.querySelector('header details');
                const panel = details.querySelector(':scope > div');
                const edge = panel.getBoundingClientRect();
                const style = getComputedStyle(focused);
                // How far the ring reaches beyond the element: its width and its offset.
                const reach = style.outlineStyle === 'none' ? 0 : parseFloat(style.outlineWidth) + parseFloat(style.outlineOffset);

                return {
                    open: details.open,
                    inside: details.contains(focused),
                    inPanel: panel.contains(focused),
                    // What the finger or the eye finds at the focused element's middle is the element itself.
                    covered: !(top === focused || focused.contains(top)),
                    ring: style.outlineStyle,
                    cut: box.top - reach < edge.top || box.bottom + reach > edge.bottom || box.left - reach < edge.left || box.right + reach > edge.right,
                    name: focused.textContent.trim().slice(0, 40),
                };
            });

            if (state.inPanel && state.open) {
                expect(state.ring, `${state.name}'s focus ring`).toBe('solid');
                expect(state.cut, `${state.name}'s focus ring is cut off by the panel`).toBe(false);
            }

            if (!state.inside) {
                left = true;
                expect(state.open, `${state.name} after leaving the menu`).toBe(false);
            }

            if (state.open || !state.inside) {
                expect(state.covered, `${state.name} is hidden under something`).toBe(false);
            }
        }

        expect(left).toBe(true);

        // Escape: closed, and the focus back on the toggle.
        await toggle.click();
        await expect(menu).toHaveAttribute('open');
        await page.keyboard.press('Tab');
        await page.keyboard.press('Escape');
        await expect(menu).not.toHaveAttribute('open');
        await expect(toggle).toBeFocused();

        // A tap beside the panel, on the header's empty space, closes it without doing anything else.
        await toggle.click();
        await expect(menu).toHaveAttribute('open');

        const row = await page.locator('header > nav[aria-label="Hauptnavigation"]').boundingBox();

        await page.mouse.click(row.x + row.width - 4, row.y + row.height / 2);
        await expect(menu).not.toHaveAttribute('open');
        await expect(page).toHaveURL(/127\.0\.0\.1:\d+\/$/);
    });

    // A small phone, and a phone held sideways: the panel opens right below the header and ends inside the
    // window. Where the menu is taller than the window below the header – held sideways it is –, it scrolls
    // inside, and its end must still be in the window, or the last entries cannot be reached. Logged in,
    // WordPress' bar stands above the header and takes another 46 px of the window.
    for (const [width, height, loggedIn] of [[360, 640, false], [740, 360, false], [360, 640, true], [740, 360, true]]) {
        test(`reaches its last entry in a window of ${width}x${height}${loggedIn ? ', logged in' : ''}`, async ({ page, isMobile }) => {
            test.skip(!isMobile, 'The menu only exists on small screens.');

            await page.setViewportSize({ width, height });

            if (loggedIn) {
                await logInAsAdministrator(page);
            }

            await page.goto('/');

            if (loggedIn) {
                await expect(page.locator('#wpadminbar')).toBeVisible();
            }

            await page.locator('header summary').click();

            const panel = page.locator('header details > div');
            const header = await page.locator('header').boundingBox();
            const box = await panel.boundingBox();

            // The panel opens right below the whole header and ends inside the window.
            expect(Math.round(box.y)).toBe(Math.round(header.y + header.height));
            expect(Math.round(box.y + box.height)).toBeLessThanOrEqual(height);

            // Held sideways the list is longer than the window below the header: only the panel's own height
            // keeps its end in sight. (On the small phone it fits, now that the registers keep to their row.)
            if (width > height) {
                expect(await panel.evaluate((element) => element.scrollHeight > element.clientHeight)).toBe(true);
            }

            await panel.evaluate((element) => element.scrollTo(0, element.scrollHeight));

            // From 640 px the header has the motif button itself; the menu's own is hidden then.
            const last = panel.locator('a:visible, button:visible').last();

            await expect(last).toBeInViewport({ ratio: 1 });
            await expect(panel.locator('a, button').filter({ hasText: 'Kundenkonto' })).toBeInViewport({ ratio: 1 });
            expect(await last.evaluate((element) => element.getBoundingClientRect().bottom)).toBeLessThanOrEqual(height);
        });
    }

    // Where the panel scrolls – a phone held sideways, 400 % zoom on a laptop (320 px by 200 or 256) –, the
    // keyboard scrolls it: Tab brings the next entry into view at the bottom, Shift+Tab the one before at the
    // top. The focus ring reaches 5 px beyond an entry, and the panel cuts off what lies outside it: each entry
    // has to stop short of the edge by as much, or the ring loses its bottom stroke, or its top.
    // That holds down to a window 171 px tall, the last one here: the panel, what the header's 112 px leave of it,
    // then just holds the first line with its ring – 6 px above it, its 48, the ring's 5 below. In a lower window
    // (under WordPress' bar, which takes 46 px more: lower than 217 px) the ring is cut. It holds where the menu has
    // its title "Produkte" over the areas, too (designs.spec.js): the panel scrolls the title out of sight to show
    // the first area whole – by whole pixels, so the title is 24 px tall: one a fraction taller cut the ring's edge.
    for (const [width, height, path] of [[740, 360, '/'], [320, 256, '/'], [320, 200, '/'], [320, 171, '/'], [320, 171, '/design/']]) {
        test(`keeps every entry's focus ring whole as it scrolls, in a window of ${width}x${height}${path === '/' ? '' : ` on ${path}`}`, async ({ page, isMobile }) => {
            test.skip(!isMobile, 'The menu only exists on small screens.');

            await page.setViewportSize({ width, height });
            await page.goto(path);
            await page.locator('header summary').click();

            const panel = page.locator('header details > div');
            const entries = await panel.locator('nav a:visible, nav button:visible').count();

            if (path !== '/') {
                await expect(panel.getByRole('heading', { name: 'Produkte' }), 'the areas\' title').toBeVisible();
            }

            expect(await panel.evaluate((element) => element.scrollHeight > element.clientHeight), 'the panel scrolls').toBe(true);

            let scrolled = 0;

            // Forward through every entry, then back to the first.
            for (const key of [...Array(entries).fill('Tab'), ...Array(entries - 1).fill('Shift+Tab')]) {
                await page.keyboard.press(key);

                const state = await panel.evaluate((element) => {
                    const focused = document.activeElement;
                    const box = focused.getBoundingClientRect();
                    const style = getComputedStyle(focused);
                    const reach = style.outlineStyle === 'none' ? 0 : parseFloat(style.outlineWidth) + parseFloat(style.outlineOffset);
                    // What the panel shows: its box inside a border and a scroll bar, if it has them.
                    const edge = element.getBoundingClientRect();
                    const [top, left] = [edge.top + element.clientTop, edge.left + element.clientLeft];

                    return {
                        name: focused.textContent.trim().slice(0, 40),
                        inPanel: element.contains(focused),
                        ring: style.outlineStyle,
                        // The sides of the ring that lie beyond it.
                        cut: [
                            box.top - reach < top && 'top',
                            box.bottom + reach > top + element.clientHeight && 'bottom',
                            box.left - reach < left && 'left',
                            box.right + reach > left + element.clientWidth && 'right',
                        ].filter(Boolean),
                        scrollTop: element.scrollTop,
                    };
                });

                expect(state.inPanel, `${key} to ${state.name}`).toBe(true);
                expect(state.ring, `${key} to ${state.name}: its focus ring`).toBe('solid');
                expect(state.cut, `${key} to ${state.name}: the sides of its focus ring the panel cuts off`).toEqual([]);
                scrolled = Math.max(scrolled, state.scrollTop);
            }

            expect(scrolled, 'how far the keyboard scrolled the panel').toBeGreaterThan(0);
        });
    }

    test('works without JavaScript', async ({ browser, isMobile, baseURL }) => {
        test.skip(!isMobile, 'The menu only exists on small screens.');

        const context = await browser.newContext({ javaScriptEnabled: false, viewport: { width: 390, height: 844 }, baseURL });
        const page = await context.newPage();

        await page.goto('/');
        await page.locator('header summary').click();
        await page.getByRole('navigation', { name: 'Menü' }).getByRole('link', { name: 'Flyer' }).click();

        await expect(page).toHaveURL(/\/flyer\/$/);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Flyer');

        await context.close();
    });

    test('the desktop navigation needs no menu', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Desktop viewport only.');

        await page.goto('/');

        const navigation = page.getByRole('navigation', { name: 'Hauptnavigation' });
        const link = navigation.getByRole('link', { name: 'Produkte' });

        await expect(page.locator('header summary')).toBeHidden();
        await expect(link).toBeVisible();
        await expect(navigation.getByRole('link', { name: 'Design' })).toBeVisible();
        // The areas are not among the registers: they are the row below them.
        await expect(navigation.getByRole('link', { name: 'Flyer' })).toHaveCount(0);

        // Every area in one row under the logo – at this width without scrolling.
        const areaLinks = page.getByRole('navigation', { name: 'Bereiche' }).getByRole('link');

        await expect(areaLinks).toHaveText(areas);

        for (const area of await areaLinks.all()) {
            await expect(area).toBeInViewport({ ratio: 1 });
        }

        // The current register and every area are set in the text colour. (A type style once shared its name with a colour and greyed links.)
        const ink = await page.evaluate(() => getComputedStyle(document.body).color);

        await expect(link).toHaveCSS('color', ink);

        for (const area of await areaLinks.all()) {
            await expect(area).toHaveCSS('color', ink);
        }
        await expect(page.getByRole('navigation', { name: 'Übersicht' }).getByRole('link', { name: 'Flyer' })).toBeVisible();

        // The row ends on the column's line, under the cart: it does not stick out past the icons above it.
        const row = page.getByRole('navigation', { name: 'Bereiche' }).locator('ul');
        const last = await areaLinks.last().boundingBox();
        const cart = await page.locator('header a[data-cart-count]').first().boundingBox();

        expect(Math.round(last.x + last.width)).toBeLessThanOrEqual(Math.round(cart.x + cart.width) + 1);
        expect(await row.evaluate((list) => list.scrollWidth - list.clientWidth)).toBe(0);
        expect((await row.boundingBox()).x).toBeGreaterThanOrEqual(0);
    });

    test('on a tablet every area takes a finger\'s tap on 44 px, and the two lines do not share one', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Desktop viewport only.');

        await page.setViewportSize({ width: 1024, height: 768 });
        await page.goto('/');

        const links = page.getByRole('navigation', { name: 'Bereiche' }).getByRole('link');
        const boxes = await links.evaluateAll((elements) => elements.map((link) => link.getBoundingClientRect().toJSON()));

        // Two lines at this width.
        expect(new Set(boxes.map((box) => Math.round(box.top))).size).toBe(2);

        for (const [index, box] of boxes.entries()) {
            const x = box.left + box.width / 2;
            const middle = box.top + box.height / 2;

            // 21 px above and below the middle still lands on this link – on the first line, not the link below it.
            for (const y of [middle - 21, middle + 21]) {
                expect(await page.evaluate(([px, py]) => [...document.querySelectorAll('nav[aria-label="Bereiche"] a')].indexOf(document.elementFromPoint(px, py)?.closest('a')), [x, y]), `${index} at ${y}`).toBe(index);
            }
        }

        // The look is the same: links of 40 px, the tap area is a pseudo-element.
        expect(boxes.every((box) => Math.round(box.height) === 40)).toBe(true);
    });

    test('on a tablet or a small laptop every area can be reached with a mouse', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Desktop viewport only.');

        const navigation = page.getByRole('navigation', { name: 'Bereiche' });
        const areaLinks = navigation.getByRole('link');

        // Too narrow for one row: the areas take a second line instead of hiding beyond the edge –
        // two even lines, not a full one with the last area alone below it.
        for (const width of [1183, 1100, 1024, 820, 768]) {
            await page.setViewportSize({ width, height: 800 });
            await page.goto('/');

            await expect(page.locator('header summary')).toBeHidden();
            await expect(areaLinks).toHaveText(areas);

            for (const area of await areaLinks.all()) {
                await expect(area, `${width} px`).toBeInViewport({ ratio: 1 });
            }

            const lines = Object.values(Object.groupBy(await areaLinks.evaluateAll((links) => links.map((link) => Math.round(link.getBoundingClientRect().top))), (top) => top));

            expect(lines.length, `${width} px`).toBe(2);
            expect(lines.at(-1).length, `${width} px`).toBeGreaterThanOrEqual(4);

            expect(await navigation.locator('ul').evaluate((list) => list.scrollWidth - list.clientWidth), `${width} px`).toBe(0);
            expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth), `${width} px`).toBeLessThanOrEqual(0);
        }

        await areaLinks.filter({ hasText: 'Werbeartikel' }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Werbeartikel');

        // The area just opened is marked in the row, and in view – here on the second line.
        const current = navigation.locator('a[aria-current="page"]');

        await expect(current).toHaveText('Werbeartikel');
        await expect(current).toBeInViewport({ ratio: 1 });
    });

    test('from 1184 px the areas take one line, which ends under the cart', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Desktop viewport only.');

        const navigation = page.getByRole('navigation', { name: 'Bereiche' });
        const areaLinks = navigation.getByRole('link');

        for (const width of [1184, 1280]) {
            await page.setViewportSize({ width, height: 800 });
            await page.goto('/werbeartikel/');

            const tops = new Set(await areaLinks.evaluateAll((links) => links.map((link) => Math.round(link.getBoundingClientRect().top))));
            const last = await areaLinks.last().boundingBox();
            const cart = await page.locator('header a[data-cart-count]').first().boundingBox();

            expect(tops.size, `${width} px`).toBe(1);
            expect(Math.round(last.x + last.width), `${width} px`).toBeLessThanOrEqual(Math.round(cart.x + cart.width) + 1);
            expect(await navigation.locator('ul').evaluate((list) => list.scrollWidth - list.clientWidth), `${width} px`).toBe(0);
            await expect(navigation.locator('a[aria-current="page"]'), `${width} px`).toBeInViewport({ ratio: 1 });
        }
    });
});

test.describe('the path above a page', () => {
    // An area, a product – where the path is the way back up to the area on a phone, which has no row of
    // areas – and the search: every link of the small line takes a finger.
    for (const [address, links, home] of [['/sticker/', ['Start'], 'Start'], ['/produkt/runde-sticker/', ['Start', 'Sticker'], 'Sticker'], ['/?s=sticker', ['Start'], 'Start']]) {
        test(`on ${address} leads up, with room for a finger around its small words`, async ({ page, isMobile }) => {
            test.skip(!isMobile, 'Phone width.');

            await page.setViewportSize({ width: 360, height: 640 });
            await page.goto(address);

            const path = page.getByRole('navigation', { name: 'Pfad' });

            // The line keeps its size …
            expect((await path.boundingBox()).height).toBeLessThan(24);

            for (const name of links) {
                const box = await path.getByRole('link', { name }).boundingBox();
                const x = box.x + box.width / 2;
                const y = box.y + box.height / 2;

                // … and a tap 13 px above or below the word, or 4 px beside it, still lands on the link: 44 px for a finger.
                for (const [px, py] of [[x, y - 13], [x, y + 13], [box.x - 4, y], [box.x + box.width + 4, y]]) {
                    expect(await page.evaluate(([left, top]) => document.elementFromPoint(left, top)?.closest('a')?.textContent, [px, py]), `${name} at ${px}, ${py}`).toBe(name);
                }
            }

            await path.getByRole('link', { name: home }).click();
            await expect(page.getByRole('heading', { level: 1 })).toHaveText(home === 'Start' ? 'Werbemittel, die haften bleiben.' : home);
        });
    }
});

test.describe('the narrowest phones', () => {
    // How far each line of a text runs past the field that holds it – the stage for the headline, a
    // tile for its title, a card of the assortment for its area's name. Stage and tile cut off what
    // goes past their edges; a name past its card ran off the page.
    const cutOff = (page) => page.evaluate(async () => {
        await document.fonts.ready;

        const past = (text, field) => {
            const range = document.createRange();
            const box = field.getBoundingClientRect();

            range.selectNodeContents(text);

            return Math.max(0, ...[...range.getClientRects()].map((line) => Math.max(box.left - line.left, line.right - box.right)));
        };
        const outside = (selector) => [...document.querySelectorAll(selector)].filter((text) => past(text, text.closest('li')) > 0.5).map((text) => text.textContent);
        const headline = document.querySelector('main h1');

        return {
            headline: Math.round(past(headline, headline.parentElement)),
            tiles: outside('section[aria-labelledby="sortiment"] li a'),
            areas: outside('section[aria-labelledby="werbemittel"] li a'),
        };
    });
    const sideways = (page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);

    test('the headline, the tiles\' titles and the areas\' names stay in their fields, with text spaced wider too', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 568 });
        await page.goto('/');

        expect(await cutOff(page)).toEqual({ headline: 0, tiles: [], areas: [] });
        expect(await sideways(page)).toBe(0);

        // WCAG 1.4.12: the spacing of text a reader may set. A compound then breaks at its joint, a name
        // at a syllable, a part too wide by itself inside – never past the edge.
        await page.addStyleTag({ content: '* { line-height: 1.5 !important; letter-spacing: 0.12em !important; word-spacing: 0.16em !important; } p { margin-bottom: 2em !important; }' });
        expect(await cutOff(page)).toEqual({ headline: 0, tiles: [], areas: [] });
        expect(await sideways(page)).toBe(0);
    });

    test('with the browser\'s font size at "very large" a tile\'s title breaks inside a word rather than be cut off', async ({ page }) => {
        await page.setViewportSize({ width: 320, height: 568 });
        await page.goto('/');

        // 24 px for 16: "Baumwoll-" alone is wider than its tile – the tile cut 8 px off it. The page as a
        // whole is wider than the window then (the header's row does not fit); that is a matter of its own.
        await page.addStyleTag({ content: 'html { font-size: 150% !important; }' });
        expect(await cutOff(page)).toEqual({ headline: 0, tiles: [], areas: [] });
    });
});

test.describe('the assortment', () => {
    test('every area has a tile that leads there – with a picture where Stiqon sent one; anything else is an enquiry', async ({ page }) => {
        await page.goto('/');

        const section = page.locator('section[aria-labelledby="werbemittel"]');

        await expect(section.getByRole('heading', { name: 'Unser Sortiment' })).toBeVisible();
        await expect(section.getByRole('listitem')).toHaveCount(areas.length);
        await expect(section.locator('img')).toHaveCount(10);
        await expect(section.getByText('Auf Anfrage')).toHaveCount(0);

        for (const [index, link] of (await section.getByRole('listitem').getByRole('link').all()).entries()) {
            await expect(link).toHaveText(areas[index]);
            await expect(link).toHaveAttribute('href', new RegExp(`/${slugs[index]}/$`));
        }

        for (const image of await section.locator('img').all()) {
            await image.scrollIntoViewIfNeeded();
            await expect(image).toHaveAttribute('alt', /Stiqon-Logo/);
            expect(await image.evaluate(async (element) => {
                await element.decode();

                return element.naturalWidth;
            })).toBe(400);
        }

        await expect(section.getByRole('link', { name: 'Anfrage per E-Mail' })).toHaveAttribute('href', /^mailto:/);
        expect(await accessibilityViolations(page)).toEqual([]);
    });
});
