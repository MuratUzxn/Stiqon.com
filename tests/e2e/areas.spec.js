import { test, expect, accessibilityViolations } from './fixtures.js';

/**
 * The shop's areas beyond stickers and flyers: every area page shows its
 * products, each card drawn, and a product of each new kind can be chosen,
 * drawn as chosen and put into the cart. The assortment is the example one
 * (tools/dev/example-assortment.php).
 */

// slug => [heading, a product, the kind of drawing it is]
const areas = {
    sticker: ['Sticker', 'Runde Sticker', 'sticker'],
    flyer: ['Flyer', 'Faltblatt mit Wickelfalz', 'leaflet'],
    visitenkarten: ['Visitenkarten', 'Visitenkarten', 'card'],
    karten: ['Karten', 'Klappkarten', 'card'],
    briefpapier: ['Briefpapier', 'Briefumschläge DIN lang', 'envelope'],
    broschueren: ['Broschüren', 'Broschüren mit Klebebindung', 'brochure'],
    plakate: ['Plakate', 'Plakate', 'poster'],
    kalender: ['Kalender', 'Wandkalender', 'calendar'],
    werbetechnik: ['Werbetechnik', 'Roll-ups', 'rollup'],
    verpackungen: ['Verpackungen', 'Versandkartons', 'box'],
    textilien: ['Textilien', 'T-Shirts', 'shirt'],
    werbeartikel: ['Werbeartikel', 'Tassen', 'mug'],
};

const cards = (page) => page.locator('[data-cards] [data-card]');
const shownView = (page) => page.locator('[data-product-stage] [data-view]:not([hidden])');

test.describe('every area of the shop', () => {
    for (const [slug, [heading, product, kind]] of Object.entries(areas)) {
        test(`/${slug}/ shows its products, every card drawn`, async ({ page }) => {
            await page.goto(`/${slug}/`);

            await expect(page.getByRole('heading', { level: 1 })).toHaveText(heading);
            await expect(page.getByRole('navigation', { name: 'Pfad' }).getByRole('link', { name: 'Start' })).toBeVisible();
            // The area belongs to the register "Produkte" and marks itself in its row of areas and in the
            // phone's menu – whichever the width shows.
            await expect(page.locator('header nav[aria-label="Hauptnavigation"] a[aria-current]')).toHaveText(['Produkte', 'Produkte', heading]);
            await expect(page.locator('header nav[aria-label="Bereiche"] a[aria-current="page"]')).toHaveText(heading);
            expect(await cards(page).count()).toBeGreaterThan(1);
            // No card without its drawing, and the drawing is of the product's kind.
            await expect(cards(page).filter({ hasNot: page.locator('svg[data-mockup]') })).toHaveCount(0);
            await expect(cards(page).filter({ hasText: product }).first().locator(`svg[data-mockup="${kind}"]`)).toBeVisible();
            // Prices are examples until the supplier's arrive, and the page says so.
            await expect(page.getByText('Beispielsortiment mit Beispielpreisen.')).toBeVisible();
        });
    }

    test('a new area passes the same checks as the others', async ({ page }) => {
        for (const slug of ['visitenkarten', 'werbetechnik', 'textilien']) {
            await page.goto(`/${slug}/`);
            expect(await accessibilityViolations(page), slug).toEqual([]);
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
});
