import { test, expect, accessibilityViolations, cli } from './fixtures.js';

/**
 * The shop's areas beyond stickers and flyers: every area page shows its
 * products, each card drawn, and a product of each new kind can be chosen,
 * drawn as chosen and put into the cart. The assortment is the example one
 * (tools/dev/example-assortment.php).
 */

// slug => [heading, a product, the kind of drawing it is, the area the page leads on to (inc/site.php)]
const areas = {
    sticker: ['Sticker', 'Runde Sticker', 'sticker', 'flyer'],
    flyer: ['Flyer', 'Faltblatt mit Wickelfalz', 'leaflet', 'broschueren'],
    visitenkarten: ['Visitenkarten', 'Visitenkarten', 'card', 'briefpapier'],
    karten: ['Karten', 'Klappkarten', 'card', 'visitenkarten'],
    briefpapier: ['Briefpapier', 'Briefumschläge DIN lang', 'envelope', 'visitenkarten'],
    broschueren: ['Broschüren', 'Broschüren mit Klebebindung', 'brochure', 'flyer'],
    plakate: ['Plakate', 'Plakate', 'poster', 'werbetechnik'],
    kalender: ['Kalender', 'Wandkalender', 'calendar', 'karten'],
    werbetechnik: ['Werbetechnik', 'Roll-ups', 'rollup', 'plakate'],
    verpackungen: ['Verpackungen', 'Versandkartons', 'box', 'sticker'],
    textilien: ['Textilien', 'T-Shirts', 'shirt', 'werbeartikel'],
    werbeartikel: ['Werbeartikel', 'Tassen', 'mug', 'textilien'],
};

const cards = (page) => page.locator('[data-cards] [data-card]');
const shownView = (page) => page.locator('[data-product-stage] [data-view]:not([hidden])');

test.describe('every area of the shop', () => {
    for (const [slug, [heading, product, kind, related]] of Object.entries(areas)) {
        test(`/${slug}/ shows its products, every card drawn`, async ({ page }) => {
            await page.goto(`/${slug}/`);

            await expect(page.getByRole('heading', { level: 1 })).toHaveText(heading);
            await expect(page.getByRole('navigation', { name: 'Pfad' }).getByRole('link', { name: 'Start' })).toBeVisible();
            // The area belongs to the register "Produkte" and marks itself in its row of areas and in the
            // phone's menu – whichever the width shows. The menu leaves the registers to their row: the area
            // is the one link it marks.
            await expect(page.locator('header nav[aria-label="Hauptnavigation"] a[aria-current]')).toHaveText(['Produkte', 'Produkte']);
            await expect(page.locator('header nav[aria-label="Menü"] a[aria-current]')).toHaveText([heading]);
            await expect(page.locator('header nav[aria-label="Bereiche"] a[aria-current="page"]')).toHaveText(heading);
            expect(await cards(page).count()).toBeGreaterThan(1);
            // No card without its drawing, and the drawing is of the product's kind.
            await expect(cards(page).filter({ hasNot: page.locator('svg[data-mockup]') })).toHaveCount(0);
            await expect(cards(page).filter({ hasText: product }).first().locator(`svg[data-mockup="${kind}"]`)).toBeVisible();
            // Prices are examples until the supplier's arrive, and the page says so.
            await expect(page.getByText('Beispielsortiment mit Beispielpreisen.')).toBeVisible();
            // The page closes on its related area.
            const other = areas[related][0];

            await expect(page.getByRole('heading', { level: 2, name: `Passend dazu: ${other}` })).toBeVisible();
            await expect(page.getByRole('main').getByRole('link', { name: `${other} ansehen` })).toHaveAttribute('href', new RegExp(`/${related}/$`));
        });
    }

    test('every new area passes the same checks as stickers and flyers', async ({ page }) => {
        // Stickers and flyers are checked in quality.spec.js.
        for (const slug of Object.keys(areas).filter((slug) => !['sticker', 'flyer'].includes(slug))) {
            await page.goto(`/${slug}/`);
            expect(await accessibilityViolations(page), slug).toEqual([]);
        }
    });

    test('a product in two areas lies on the tint of the page that shows it', async ({ page }) => {
        // The example assortment files each product under one area; WooCommerce lets a product be in more.
        const id = Number(cli('eval', `
            $id = wc_get_product_id_by_sku('beispiel-flyer-din-a6');
            $brochures = get_term_by('slug', 'broschueren', 'product_cat');
            if (! $id || ! $brochures) { WP_CLI::error('The example assortment has no Flyer DIN A6 or no area Broschüren.'); }
            wp_set_object_terms($id, [$brochures->term_id], 'product_cat', true);
            echo $id;
        `));

        try {
            for (const slug of ['broschueren', 'flyer']) {
                await page.goto(`/${slug}/`);

                const tint = await page.locator('main section .rounded-tile').first().evaluate((stage) => getComputedStyle(stage).backgroundColor);
                const card = cards(page).filter({ hasText: 'Flyer DIN A6' }).first();

                await expect(card, slug).toBeVisible();
                expect(await card.evaluate((item) => getComputedStyle(item.firstElementChild).backgroundColor), slug).toBe(tint);
            }
        } finally {
            cli('eval', `wp_remove_object_terms(${id}, ['broschueren'], 'product_cat');`);
        }
    });
});

test.describe('products of the new kinds', () => {
    test('a shirt is drawn in the colour chosen, and goes into the cart with colour, size and quantity', async ({ page }) => {
        await page.goto('/produkt/t-shirts/?attribute_pa_farbe=schwarz&attribute_pa_textilgroesse=l');

        await expect(page.getByRole('heading', { level: 1 })).toHaveText('T-Shirts');
        // The stage holds a view per colour; the one shown is the black shirt.
        await expect(shownView(page)).toHaveAttribute('data-view', 'schwarz');
        await expect(shownView(page).getByRole('img', { name: 'T-Shirts, Schwarz' })).toBeVisible();
        await expect(shownView(page).locator('svg[data-mockup="shirt"]')).toHaveCount(1);
        // Black cloth, not white.
        expect(await shownView(page).locator('svg[data-mockup="shirt"] [fill="#1f1f1f"]').count()).toBeGreaterThan(0);

        await page.getByRole('button', { name: 'In den Warenkorb' }).click();
        await expect(page.getByText('wurde Ihrem Warenkorb hinzugefügt')).toBeVisible();

        await page.goto('/warenkorb/');

        const row = page.locator('.woocommerce-cart-form .cart_item').filter({ hasText: 'T-Shirts' });

        // The chosen values themselves: the cell also holds the delivery time, which has an "L" of its own.
        await expect(row.locator('.product-name dl.variation dd')).toHaveText(['Schwarz', 'L', '10 Stück']);
        await expect(row.locator('.product-thumbnail svg[data-mockup="shirt"]')).toBeVisible();
        expect(await row.locator('.product-thumbnail svg[data-mockup="shirt"] [fill="#1f1f1f"]').count()).toBeGreaterThan(0);
    });

    test('business cards switch their drawing with the paper, and a search finds them', async ({ page }) => {
        await page.goto('/produkt/visitenkarten/');

        // Matt paper first, as the product preselects it: no band of light on the card.
        await expect(shownView(page)).toHaveAttribute('data-view', '300-g-matt');
        await expect(shownView(page).locator('svg[data-mockup="card"] linearGradient[id$="-gloss"]')).toHaveCount(0);

        await page.getByRole('radio', { name: '300 g Bilderdruck glänzend' }).check();
        await expect(shownView(page)).toHaveAttribute('data-view', '300-g-glaenzend');
        await expect(shownView(page).getByRole('img', { name: 'Visitenkarten, 300 g Bilderdruck glänzend' })).toBeVisible();
        await expect(shownView(page).locator('svg[data-mockup="card"] linearGradient[id$="-gloss"]')).toHaveCount(1);

        await page.goto('/?s=visitenkarte');
        await expect(page.locator('[data-card]').filter({ hasText: 'Visitenkarten mit Goldprägung' }).first()).toBeVisible();
    });

    test('a product of every new kind passes the same checks as the shop pages', async ({ page }) => {
        // One product per kind of drawing, besides stickers and flyers.
        const products = [
            'faltblatt-wickelfalz', 'visitenkarten', 'briefbogen', 'briefumschlaege-din-lang', 'notizbloecke', 'praesentationsmappen',
            'broschueren-rueckstichheftung', 'plakate', 'wandkalender', 'roll-ups', 'pvc-banner', 'kundenstopper', 'versandkartons',
            'papiertragetaschen', 't-shirts', 'baumwolltaschen', 'tassen', 'trinkflaschen', 'bierdeckel',
        ];

        for (const slug of products) {
            await page.goto(`/produkt/${slug}/`);
            expect(await accessibilityViolations(page), slug).toEqual([]);
        }
    });
});

test.describe('controls a finger can hit', () => {
    test('the filter chips of an area take a tap above and below their pill, 44 px in all', async ({ page }) => {
        await page.goto('/textilien/');

        const chips = page.locator('a[data-filter]');

        expect(await chips.count()).toBeGreaterThan(5);

        // The pill is 36 px high; the area that takes a tap reaches 4 px above and below it.
        // Asked a little inside that edge: rows of chips can sit half a pixel off the grid.
        // On a phone a group of chips is a row that scrolls sideways (template-parts/area.php):
        // a chip beyond the edge of the screen takes no tap until it is swiped into view, so
        // each is brought there before it is asked.
        const missed = await chips.evaluateAll((links) => links.flatMap((link) => {
            link.scrollIntoView({ block: 'nearest', inline: 'center' });

            const box = link.getBoundingClientRect();
            const x = box.left + box.width / 2;
            const hits = (y) => document.elementFromPoint(x, y)?.closest('a[data-filter]') === link;

            return box.width >= 44 && hits(box.top - 2.5) && hits(box.bottom + 2.5) ? [] : [link.textContent.trim()];
        }));

        expect(missed).toEqual([]);
    });

    test('the options of a product are at least 44 px in both directions, a size such as "S" too', async ({ page }) => {
        await page.goto('/produkt/t-shirts/');

        const options = page.locator('form.variations_form fieldset label');

        expect(await options.count()).toBeGreaterThan(5);

        const small = await options.evaluateAll((labels) => labels
            .map((label) => [label.textContent.trim(), label.getBoundingClientRect()])
            .filter(([, box]) => box.width < 44 || box.height < 44)
            .map(([name, box]) => `${name} ${Math.round(box.width)}×${Math.round(box.height)}`));

        expect(small).toEqual([]);
    });
});

test.describe('an area whose page is not published', () => {
    // A shop can file products under an area before it publishes the area's page. Until it does,
    // WordPress answers that address with its guess of a product, so nothing may lead there.
    let brochures = '';

    test.beforeAll(() => {
        brochures = cli('post', 'list', '--post_type=page', '--name=broschueren', '--field=ID');
        cli('post', 'update', brochures, '--post_status=draft');
    });

    test.afterAll(() => {
        cli('post', 'update', brochures, '--post_status=publish');
    });

    test('is offered nowhere: not as the related area, not in a product\'s path, not by search', async ({ page }) => {
        // The flyers' page closes on the brochures while their page is published (see above).
        await page.goto('/flyer/');
        await expect(page.getByRole('heading', { level: 2, name: /^Passend dazu/ })).toHaveCount(0);
        await expect(page.getByRole('main').getByRole('link', { name: 'Broschüren ansehen' })).toHaveCount(0);

        // A brochure's own page leads home, and nowhere else.
        await page.goto('/produkt/broschueren-klebebindung/');
        await expect(page.getByRole('navigation', { name: 'Pfad' }).getByRole('link')).toHaveText(['Start']);

        // Search still finds the brochures, but offers no area for them: not over the page …
        await page.locator('header [data-search-open]').click();
        const sheet = page.getByRole('dialog', { name: 'Suche' });

        await sheet.getByRole('combobox').fill('broschüren');
        await expect(sheet.getByRole('option').first()).toContainText('Broschüren');
        await expect(sheet.locator('[role="option"][href$="/broschueren/"]')).toHaveCount(0);

        // … and not on the results page.
        await page.keyboard.press('Enter');
        await expect(page).toHaveURL(/\?s=brosch/);
        await expect(page.locator('[data-card]').first()).toBeVisible();
        await expect(page.getByRole('main').getByRole('link', { name: /Bereich Broschüren/ })).toHaveCount(0);
    });
});

test.describe('an area with a single card', () => {
    // The calendars are three products without an option that shows in the drawing:
    // one card each. With two of them taken off the shop, one card is left.
    let hidden = [];

    test.beforeAll(() => {
        hidden = ['tischkalender', 'jahresplaner'].map((slug) => cli('post', 'list', '--post_type=product', `--name=${slug}`, '--field=ID'));

        for (const id of hidden) {
            cli('post', 'update', id, '--post_status=draft');
        }
    });

    test.afterAll(() => {
        for (const id of hidden) {
            cli('post', 'update', id, '--post_status=publish');
        }
    });

    test('counts it in the singular, as written by the server and by the filter in place', async ({ page }) => {
        await page.goto('/kalender/');
        await expect(page.locator('[data-count]')).toHaveText('1 Ausführung');

        // The page's script filters without loading the page again; it writes the count itself.
        let loads = 0;
        page.on('load', () => { loads += 1; });

        await page.locator('a[data-filter]').getByText('Wandkalender', { exact: true }).click();

        await expect(page).toHaveURL(/\?produkt=wandkalender$/);
        await expect(page.locator('[data-count]')).toHaveText('1 Ausführung');
        expect(loads).toBe(0);
    });
});
