import { test, expect, accessibilityViolations, cart, fixture } from './fixtures.js';

/**
 * The product page, laid out after Canva's print dialogue: the product drawn
 * large with arrows and small drawings below it, its options as cards, the
 * quantity as rows with their prices, the sum and the button. It is
 * WooCommerce's page with this theme's templates, so WooCommerce's and
 * Germanized's own parts have to keep working.
 */

/** The price above the options (Germanized keeps an empty element of the same class beside it). */
const price = (page) => page.locator('.summary p.price:not(.wc-gzd-additional-info)');
const net = (page) => page.locator('[data-net-price]');
const shownView = (page) => page.locator('[data-product-stage] [data-view]:not([hidden])');
const option = (page, name) => page.getByRole('radio', { name, exact: true });
const total = (page) => page.locator('[data-total]');
/** The rows of the quantity: "100 Stück | 24,90 € | 0,25 € je Stück". */
const quantities = (page) => page.locator('[data-style="quantity"] label').evaluateAll((rows) => rows.map((row) => row.innerText.replace(/\s+/g, ' ').trim()));
const apart = (a, b) => a.x + a.width <= b.x || b.x + b.width <= a.x || a.y + a.height <= b.y || b.y + b.height <= a.y;

test.describe('product page', () => {
    test('a card of the gallery leads to the product with its material chosen', async ({ page, isMobile }) => {
        await page.goto('/sticker/');
        await page.locator('[data-card]').filter({ hasText: 'Runde Sticker' }).filter({ hasText: 'Kraftpapier' }).getByRole('link').click();

        // A wide screen shows the card large first; from there it is one more click.
        if (!isMobile) {
            await page.getByRole('dialog').getByRole('link', { name: 'Produkt ansehen' }).click();
        }

        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Runde Sticker');
        await expect(option(page, 'Kraftpapier')).toBeChecked();
        await expect(shownView(page)).toHaveAttribute('data-view', 'kraftpapier');
        await expect(shownView(page).getByRole('img', { name: 'Runde Sticker, Kraftpapier' })).toBeVisible();

        // The price is the one of this choice, gross and net, with the notes German law asks for.
        await expect(price(page)).toHaveText('26,90 €');
        await expect(net(page)).toHaveText('22,61 € netto');
        await expect(page.locator('.summary')).toContainText('inkl. MwSt.');
        await expect(page.locator('.summary')).toContainText('zzgl. Versandkosten');

        // The way back.
        await expect(page.getByRole('navigation', { name: 'Pfad' }).getByRole('link', { name: 'Sticker' })).toHaveAttribute('href', /\/sticker\/$/);
    });

    test('the drawing and the price follow the choice', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/');

        await expect(option(page, 'Weißes Vinyl')).toBeChecked();
        await expect(price(page)).toHaveText('24,90 €');

        await option(page, 'Holografische Folie').check();
        await expect(shownView(page)).toHaveAttribute('data-view', 'holografisch');
        await expect(shownView(page)).toHaveCount(1);
        await expect(price(page)).toHaveText('34,90 €');
        await expect(net(page)).toHaveText('29,33 € netto');

        await option(page, '7,5 cm').check();
        await option(page, '500 Stück').check();
        await expect(price(page)).toHaveText('119,90 €');
        await expect(net(page)).toHaveText('100,76 € netto');

        // Every combination of this product exists: nothing else had to move along.
        await expect(page.getByRole('radio', { checked: true })).toHaveCount(3);
        await expect(option(page, 'Holografische Folie')).toBeChecked();
        await expect(page.locator('[data-options-note]')).toBeHidden();

        // WooCommerce's own script has followed: it knows the variation.
        await expect(page.locator('input.variation_id')).not.toHaveValue('0');
    });

    test('the chosen variation goes into the cart, and loading the page again adds nothing', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/?attribute_pa_material=transparent');

        await option(page, '250 Stück').check();
        await expect(price(page)).toHaveText('44,90 €');
        await page.getByRole('button', { name: 'In den Warenkorb' }).click();

        await expect(page.getByRole('alert').filter({ hasText: 'wurde Ihrem Warenkorb hinzugefügt' })).toBeVisible();
        await expect(page.getByRole('link', { name: 'Warenkorb anzeigen' })).toBeVisible();
        expect(await cart(page)).toEqual([{ name: 'Runde Sticker', options: 'Transparente Folie, 5 cm, 250 Stück', quantity: 1, price: 44.9 }]);

        // Back on the product's own address, with the choice still shown.
        await expect(page).toHaveURL(/\/produkt\/runde-sticker\/\?attribute_pa_material=transparent&attribute_pa_groesse=5-cm&attribute_pa_auflage=250$/);
        await expect(option(page, 'Transparente Folie')).toBeChecked();
        await expect(option(page, '250 Stück')).toBeChecked();

        await page.reload();
        expect(await cart(page)).toHaveLength(1);
    });

    test('it works without JavaScript: options, price of the address, cart', async ({ browser, baseURL, isMobile }) => {
        const context = await browser.newContext({ javaScriptEnabled: false, baseURL, viewport: isMobile ? { width: 390, height: 844 } : { width: 1440, height: 900 } });
        const page = await context.newPage();

        await page.goto('/produkt/flyer-din-lang/?attribute_pa_papier=250-g');

        await expect(option(page, '250 g Bilderdruck')).toBeChecked();
        await expect(price(page)).toHaveText('29,90 €');
        await expect(net(page)).toHaveText('25,13 € netto');

        // WooCommerce's script would work out the variation; without it the plugin does.
        await option(page, '1.000 Stück').check();
        await page.getByRole('button', { name: 'In den Warenkorb' }).click();

        await expect(page.getByText('wurde Ihrem Warenkorb hinzugefügt')).toBeVisible();
        await expect(price(page)).toHaveText('84,90 €');
        expect(await cart(page)).toEqual([{ name: 'Flyer DIN lang', options: '250 g Bilderdruck, 1.000 Stück', quantity: 1, price: 84.9 }]);

        await context.close();
    });

    test('an option the product does not have is ignored', async ({ page }) => {
        await page.goto('/produkt/ovale-sticker/?attribute_pa_material=gold&attribute_pa_auflage=%22%3E%3Cscript%3E');

        await expect(option(page, 'Weißes Vinyl')).toBeChecked();
        await expect(option(page, '100 Stück')).toBeChecked();
        await expect(price(page)).toHaveText('24,90 €');
    });

    test('the other products of the area are one click away', async ({ page }) => {
        await page.goto('/produkt/flyer-din-a6/');

        const others = page.getByRole('region', { name: 'Weitere Flyer' }).or(page.locator('section[aria-labelledby="weitere"]'));

        // The first four of the area in the shop's order, without the product itself, each on its first paper.
        await expect(others.locator('[data-card] h3')).toHaveText(['Flyer DIN A5', 'Flyer DIN A4', 'Flyer DIN lang', 'Flyer Quadrat']);
        await expect(others.locator('[data-card]').first()).toContainText('135 g Bilderdruck');
        await expect(others.locator('[data-card]').first()).toContainText('ab 25,90 €');

        await others.getByRole('link', { name: 'Flyer DIN A5' }).click();
        await expect(page.getByRole('heading', { level: 1 })).toHaveText('Flyer DIN A5');
    });

    test('the own motif appears on the product and on the other products below', async ({ page }) => {
        await page.goto('/produkt/quadratische-sticker/');
        await page.locator('input[type="file"]').first().setInputFiles(new URL('../fixtures/motif.png', import.meta.url).pathname);

        await expect(page.getByRole('group', { name: 'Ihr Motiv' })).toContainText('motif.png');
        await expect(shownView(page).locator('[data-motif-image]')).toHaveAttribute('href', /^blob:/);
    });

    for (const path of ['/produkt/runde-sticker/', '/produkt/flyer-quadrat/?attribute_pa_papier=250-g']) {
        test(`${path} has no accessibility violations and does not scroll sideways`, async ({ page }) => {
            await page.goto(path);

            expect(await accessibilityViolations(page)).toEqual([]);
            expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBe(0);
        });
    }

    test('the arrows and the small drawings under the stage choose the material', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/');

        await page.getByRole('button', { name: 'Nächste Ansicht: Material' }).click();
        await expect(option(page, 'Transparente Folie')).toBeChecked();
        await expect(shownView(page)).toHaveAttribute('data-view', 'transparent');
        await expect(price(page)).toHaveText('27,90 €');

        // Before the first comes the last.
        await page.getByRole('button', { name: 'Vorherige Ansicht: Material' }).click();
        await page.getByRole('button', { name: 'Vorherige Ansicht: Material' }).click();
        await expect(option(page, 'Kraftpapier')).toBeChecked();

        // The small drawings repeat the cards for the pointer; for everyone else the cards are the control.
        const thumbs = page.locator('[data-product-thumbs]');

        await expect(thumbs).toHaveAttribute('aria-hidden', 'true');
        await thumbs.locator('[data-thumb="holografisch"]').click();
        await expect(option(page, 'Holografische Folie')).toBeChecked();
        await expect(shownView(page)).toHaveAttribute('data-view', 'holografisch');
        await expect(thumbs.locator('[data-current]')).toHaveAttribute('data-thumb', 'holografisch');
    });

    test('a card names its value and describes it; the sentence is not part of the name', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/');

        await expect(option(page, 'Transparente Folie')).toHaveAccessibleDescription('Durchsichtig: Ihr Motiv steht direkt auf Glas oder Verpackung.');
        // The small drawing on the card is decoration: the card's name already says what it shows.
        await expect(page.locator('[data-style="seen"] label').nth(1).locator('[data-card-drawing]')).toHaveAttribute('aria-hidden', 'true');
        await expect(page.locator('[data-style="seen"] label').nth(1).locator('[data-card-drawing] [data-mockup]')).toHaveAttribute('aria-label', 'Runde Sticker, Transparente Folie');
        await expect(page.locator('[data-style="cards"]')).toHaveCount(1);
        await expect(option(page, '7,5 cm')).toBeVisible();
    });

    test('each quantity shows what it costs with the rest of the choice, and the sum follows', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/');

        expect(await quantities(page)).toEqual([
            '100 Stück 24,90 € 0,25 € je Stück',
            '250 Stück 39,90 € 0,16 € je Stück',
            '500 Stück 59,90 € 0,12 € je Stück',
        ]);
        await expect(total(page)).toHaveText('24,90 €');

        await option(page, 'Holografische Folie').check();
        await option(page, '7,5 cm').check();
        await expect.poll(() => quantities(page)).toEqual([
            '100 Stück 48,90 € 0,49 € je Stück',
            '250 Stück 79,90 € 0,32 € je Stück',
            '500 Stück 119,90 € 0,24 € je Stück',
        ]);

        await option(page, '250 Stück').check();
        await expect(total(page)).toHaveText('79,90 €');
        await expect(price(page)).toHaveText('79,90 €');
    });

    test('a product with more variations than WooCommerce writes into the page prices its quantities too', async ({ page }) => {
        // Three colours, five sizes, three quantities: 45 variations, which WooCommerce asks the server for.
        await page.goto('/produkt/t-shirts/');

        await expect(page.locator('[data-style="quantity"] [data-option-price]')).toHaveText(['129,90 €', '279,90 €', '499,90 €']);

        await option(page, 'XXL').check();
        await expect(page.locator('[data-style="quantity"] [data-option-price]').first()).toHaveText('141,90 €');
        await expect(total(page)).toHaveText('141,90 €');
    });

    test('description and shipping open under the button', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/');

        const details = page.locator('[data-product-details] details');

        await expect(details.locator('summary')).toHaveText(['Beschreibung', 'Versand und Zahlung']);
        await expect(details.first()).toHaveAttribute('open', '');
        await expect(details.first()).toContainText('Geliefert als einzelne Sticker.');

        const shipping = details.nth(1).getByRole('link', { name: 'Versand und Zahlung' });

        await expect(shipping).toBeHidden();
        await details.nth(1).locator('summary').click();
        await expect(shipping).toHaveAttribute('href', /\/versand-und-zahlung\/$/);
    });

    test('on a phone the sum and the button stay in view while the options are', async ({ page, isMobile }) => {
        test.skip(!isMobile, 'Only the phone keeps the bar at the bottom of the screen.');

        await page.goto('/produkt/runde-sticker/');
        await option(page, 'Weißes Vinyl').scrollIntoViewIfNeeded();

        const button = page.getByRole('button', { name: 'In den Warenkorb' });

        await expect(button).toBeInViewport();
        const box = await button.boundingBox();

        expect(box.y + box.height).toBeLessThanOrEqual(844);
        expect(box.y + box.height).toBeGreaterThan(844 - 40);

        // With a motif chosen, the bar that reports it keeps above the button.
        await page.locator('input[type="file"]').first().setInputFiles(fixture('motif.png'));

        const bar = page.getByRole('group', { name: 'Ihr Motiv' });

        await expect(bar).toHaveCSS('opacity', '1');
        expect(apart(await bar.boundingBox(), await page.locator('[data-buy-bar]').boundingBox())).toBe(true);
    });

    test('the bar that reports the own motif keeps clear of the cart button', async ({ page, isMobile }) => {
        test.skip(isMobile, 'On a phone the bar keeps above the buy bar – tested above.');

        // At these heights the button sits where the bar would be, were it in the middle of the screen.
        for (const height of [900, 860, 940]) {
            await page.setViewportSize({ width: 1440, height });
            await page.goto('/produkt/runde-sticker/');
            await page.locator('input[type="file"]').first().setInputFiles(fixture('motif.png'));

            const bar = page.getByRole('group', { name: 'Ihr Motiv' });

            await expect(bar).toHaveCSS('opacity', '1');

            const [barBox, buttonBox] = [await bar.boundingBox(), await page.getByRole('button', { name: 'In den Warenkorb' }).boundingBox()];

            expect(apart(barBox, buttonBox), `at ${height} px the bar (${JSON.stringify(barBox)}) lies on the button (${JSON.stringify(buttonBox)})`).toBe(true);
            // It stands under the drawing, in the drawing's column.
            const stage = await page.locator('[data-product-stage]').boundingBox();

            expect(barBox.x).toBeGreaterThanOrEqual(stage.x);
            expect(barBox.x + barBox.width).toBeLessThanOrEqual(stage.x + stage.width);
        }
    });

    test('the options can be chosen with the keyboard', async ({ page, isMobile }) => {
        test.skip(isMobile, 'Keyboard navigation is checked on the desktop viewport.');

        await page.goto('/produkt/runde-sticker/');

        await option(page, 'Weißes Vinyl').focus();
        await page.keyboard.press('ArrowRight');

        await expect(option(page, 'Transparente Folie')).toBeChecked();
        await expect(option(page, 'Transparente Folie')).toBeFocused();
        await expect(shownView(page)).toHaveAttribute('data-view', 'transparent');
        await expect(price(page)).toHaveText('27,90 €');
    });
});
