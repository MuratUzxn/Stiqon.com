import { gzipSync } from 'node:zlib';
import { test, expect } from './fixtures.js';

/**
 * Weight limits for the first load on a phone.
 *
 * The test server sends everything uncompressed, so each response is
 * compressed here the way a production web server would (gzip); the limits
 * are transfer sizes in kB. They sit a little above today's values: reaching
 * one is a prompt to look at what grew, not a law.
 */
const KB = 1024;

// The document limits are tight on purpose: stylesheets that WordPress puts into
// the page inline (the ones for editor content weigh about 3 kB) add no request,
// so only the size of the document shows them.
//
// Every document carries the search that opens over the page as a <template>,
// about 1 kB with its control in the header: the search opens the moment it is
// asked for, and its markup stays a PHP template like the rest. Its script and
// the list it searches are fetched only when a visitor opens it.
//
// The shop's own look sets its headlines in a bold serif (Fraunces, Latin only: 17.8 kB), preloaded
// with the body face on every page – one request more than the look before it, which set everything
// in one face. Its colours and tints, the face's declarations and the pages it reworked add 0.8 kB to
// the theme's stylesheet: 18.6 kB more in every total where nothing else changed.
//
// The phone's menu leaves the registers to their row above it: every page has two
// links fewer, and the dot that marked the current one – about 0.1 kB of each document,
// 3 elements (2 on a page of no register) and 0.1 kB of the theme's stylesheet.
//
// The registers' own grey, the ink that marks the menu's area and a link around the logo as tall as a
// finger needs add a few bytes to the documents and the theme's stylesheet: none moved by more than 0.1 kB.
//
// Marks for a contrast theme of the system (forced colours), the menu's entries after the areas as wide as an
// area and room for its focus ring add 0.1 kB to the theme's stylesheet and at most 0.1 kB to a document: no
// total moved by more than 0.2 kB.
//
// Room for the focus ring where the menu scrolls, and marks for forced colours on the list of designs, add a
// few bytes to the theme's stylesheet and the documents: none moved by more than 0.1 kB.
//
// The quiet title "Produkte" over the menu's areas, where that is not the page's register – the designs, the
// written pages, "not found" –, adds one element and 23 to 31 bytes to those documents, and nothing to the
// theme's stylesheet, whose classes it shares: none moved by more than 0.1 kB.
const pages = {
    // The home page's assortment: ten pictures of together 53 kB. The test's browser fetches them
    // with the page – without a known connection type Chromium loads lazy pictures that begin less
    // than 3000 px below the window – where a phone on 4G waits until they are about 1250 px away.
    // Its document shows the whole range drawn inline: a shirt, a tote, a calendar, a roll-up
    // or a mug weighs 1.3 to 1.8 kB compressed where a sticker weighs 0.8 kB – 20.4 kB in all
    // before the shop's own look, 20.8 kB with it.
    // Since pull request #8 the areas' own pictures carry a motif each: 0.6 kB more.
    // In the look's composition the test's browser fetches all ten pictures, where it fetched
    // nine before: 5.8 kB and one request more, besides the headline face.
    // The look takes 49 elements off the page, and the limit comes down with them: about 50 above, as before.
    // Measured: document 21.1, images 75.1, all 199.6 kB in 17 requests, 1071 elements.
    '/': { document: 21.6, total: 204, elements: 1120, image: 79, requests: 18 },
    // Twenty cards, each an inline drawing: about 800 elements. On top of what the
    // home page loads come the gallery's own script and the serif face of the samples.
    // Every page carries about 0.3 kB for a header that knows when it is older than
    // the cart (the Back button, a cache in front of the shop) and asks again.
    // The pages of "Produkte" name the twelve areas three times – in the register's row, the
    // phone's menu and the footer –, the others twice: in the menu and the footer. That is
    // about 0.7 kB and 50 elements more than the two areas were.
    // In the shop's own look the related area closes every area page on a field of its own tint,
    // 264 px high on a phone. Here it moves the footer's logo to 3950 px, just beyond what the test's
    // browser fetches ahead (3843 px): a page some 110 px shorter – a card or a line of text less –
    // fetches its 19.7 kB, a page as long as this one does not. A limit that allows for both would let
    // as much grow unseen while the logo stays out. So the test weighs this page down to its footer,
    // as a visitor who reads to the end loads it (toFooter): the same weight wherever the logo begins,
    // and the limit keeps the 3 kB above it this page had.
    // The look adds 0.2 kB to the document: its limit is 0.2 kB above it.
    // Measured: document 12.5, all 159.1 kB in 9 requests, 956 elements.
    '/sticker/': { document: 12.7, total: 162, elements: 990, toFooter: true },
    // The heaviest of the other areas: shirts, hoodies and totes, drawn with their folds and fabric.
    // The shop's own look sets the area on a stage in its tint and closes the page with the related
    // area on a field of its own: about 0.2 kB more.
    // Measured: document 15.6, all 162.1 kB in 9 requests, 846 elements.
    '/textilien/': { document: 15.7, total: 165, elements: 870 },
    // The designs: eight example pictures – stickers, flyers, a poster, a shirt –, in the small
    // sizes WordPress keeps of each (a card is half the phone wide). One request per picture on top
    // of the shared ones. The examples are drawn and scaled on each site, so their bytes depend on
    // the machine's image libraries (libgd, libpng, zlib): on CI they come out about 19 % heavier
    // than on Ubuntu 24.04 (six of them weighed 81 kB there against 68 kB here) – the same on
    // PHP 8.1 and 8.3. The limits follow CI, the run that decides: logos plus the examples × 1.19,
    // and a few percent on top.
    // Measured on Ubuntu 24.04: document 7.9, images 130.9 (logos 41.8, examples 89.1 – about
    // 106 on CI), all 220.5 kB (about 237 on CI) in 15 requests, 260 elements.
    '/design/': { document: 8, total: 244, elements: 275, image: 153, requests: 15 },
    // One design large, two more below it, and the small script that hands it to the motif.
    // Measured on Ubuntu 24.04: document 7.0, images 92.7 (logos 41.8, pictures 50.9 – about 61
    // on CI), all 182.0 kB (about 191 on CI) in 11 requests, 206 elements.
    '/design/beispiel-neu-eroeffnet/': { document: 7.2, total: 197, elements: 216, image: 107, requests: 11 },
    // A page of text from the editor – the legal pages. It carries the styles for
    // editor content in its document and nothing of WooCommerce: no stylesheet, no
    // script, no jQuery (it used to load 180 kB of each). It belongs to no register: the
    // areas are in the menu and the footer only.
    // Measured: document 9.0, all 132.5 kB in 7 requests, 176 elements.
    '/impressum/': { document: 9.2, total: 135, elements: 185 },
    // The pages WooCommerce draws, measured with a product in the cart. They bring
    // what its cart and checkout run on: jQuery (30 kB), the script behind the
    // select fields (21 kB), its own scripts and Germanized's. The classic pages,
    // that is – the ones built from blocks weighed 1,5 MB each.
    // The theme's two stylesheets grew by 0.3 kB with the pass over the buying pages: the empty cart
    // as a statement with the areas below it, the bank details as one card, the two ways into the
    // account as cards, a larger drawing in the cart's rows. The shop's own look added 0.8 kB with
    // the pages it reworked: the products on their areas' tints, the empty cart as a stage – also
    // when WooCommerce's script empties it in place –, the account's menu and its last order, a ring
    // on the row of search the arrow keys are on, and the search's sheet held inside a short window.
    // Measured: document 10.5, stylesheets 19.3, scripts 91.0, all 231.3 kB in 21 requests, 338 elements.
    '/warenkorb/': { withCart: true, document: 10.7, total: 237, elements: 350, stylesheet: 19.3, script: 94, requests: 22 },
    // Mollie adds three small files of its own to the checkout (2 kB): the styles of its card fields
    // and payment icons, and a script for surcharges. With an API key its card fields come on top (W4a).
    // The theme's own stylesheet grew by 0.5 kB with the outline of every kind in search results, and
    // its two stylesheets as on the cart with the pass over the buying pages and the shop's own look.
    // The note on personal data above the terms – WooCommerce's sentence, put back where Germanized
    // takes it out – adds 0.2 kB to the document.
    // Measured: document 13.6, stylesheets 20.5, scripts 104.7, all 252.6 kB in 28 requests, 525 elements.
    '/kasse/': { withCart: true, document: 13.9, total: 257, elements: 540, stylesheet: 20.7, script: 108, requests: 29 },
};

// Stylesheets: the theme's own, measured at 12.6 kB on every page outside WooCommerce's – 0.8 kB of it
// the shop's own look's.
// Scripts: the theme's own script with Alpine bundled in.
// Fonts: the body face (29.4 kB), the headline face (17.8 kB) and, where a drawing sets a word in
// script, the serif italic of the samples (21.6 kB) – 68.8 kB.
// Images: the two logo versions (header and footer), kept lossless on purpose – a lossy
// encoding saved a third of the bytes but left visible fringes on the letter edges.
const shared = { stylesheet: 12.8, script: 25, font: 72, image: 45, requests: 10, layoutShift: 0.05 };

function transferSize(resourceType, body) {
    // Fonts (woff2) and images (webp, png) are compressed formats already.
    return ['font', 'image'].includes(resourceType) ? body.length : gzipSync(body).length;
}

test.describe('weight of the first load on a phone', () => {
    test.skip(({ isMobile }) => !isMobile, 'The budget applies to the phone viewport.');

    for (const [path, own] of Object.entries(pages)) {
        const limits = { ...shared, ...own };

        test(`${path} stays within its budget`, async ({ page }) => {
            if (limits.withCart) {
                await page.goto('/produkt/runde-sticker/');
                await page.getByRole('button', { name: 'In den Warenkorb' }).click();
                await expect(page.getByText('wurde Ihrem Warenkorb hinzugefügt')).toBeVisible();
                // Whatever the product page is still fetching is not the weight of the next page.
                await page.goto('about:blank');
            }

            const loaded = [];

            page.on('response', (response) => {
                loaded.push(
                    response.body().then(
                        (body) => ({ type: response.request().resourceType(), url: response.url(), size: transferSize(response.request().resourceType(), body) }),
                        () => null,
                    ),
                );
            });

            // Collect layout shifts from the very start of the page.
            await page.addInitScript(() => {
                window.layoutShift = 0;
                new PerformanceObserver((list) => {
                    for (const entry of list.getEntries()) {
                        if (!entry.hadRecentInput) {
                            window.layoutShift += entry.value;
                        }
                    }
                }).observe({ type: 'layout-shift', buffered: true });
            });

            await page.goto(path, { waitUntil: 'load' });
            await page.evaluate(() => document.fonts.ready);

            // Down to the footer, its logo fetched (see the page's comment above).
            if (limits.toFooter) {
                const logo = page.getByRole('contentinfo').getByRole('link', { name: 'Stiqon – zur Startseite' }).locator('img');

                await logo.scrollIntoViewIfNeeded();
                await expect.poll(() => logo.evaluate((image) => image.complete && image.naturalWidth > 0)).toBe(true);
            }

            // The checkout fetches its overview once more after loading; that counts.
            await page.waitForTimeout(limits.withCart ? 1500 : 500);

            const responses = (await Promise.all(loaded)).filter(Boolean);
            const sum = (type) => responses.filter((response) => response.type === type).reduce((total, response) => total + response.size, 0);
            const total = responses.reduce((sum, response) => sum + response.size, 0);

            expect(responses.length, 'number of requests').toBeLessThanOrEqual(limits.requests);

            expect(sum('document') / KB, 'HTML document (kB)').toBeLessThanOrEqual(limits.document);
            expect(sum('stylesheet') / KB, 'stylesheets (kB)').toBeLessThanOrEqual(limits.stylesheet);
            expect(sum('script') / KB, 'scripts (kB)').toBeLessThanOrEqual(limits.script);
            expect(sum('font') / KB, 'fonts (kB)').toBeLessThanOrEqual(limits.font);
            expect(sum('image') / KB, 'images (kB)').toBeLessThanOrEqual(limits.image);
            expect(total / KB, 'everything (kB)').toBeLessThanOrEqual(limits.total);

            const elements = await page.evaluate(() => document.querySelectorAll('*').length);

            expect(elements, 'elements in the page').toBeLessThanOrEqual(limits.elements);
            expect(await page.evaluate(() => window.layoutShift), 'cumulative layout shift').toBeLessThanOrEqual(limits.layoutShift);

            test.info().annotations.push({
                type: 'weight',
                description: `${path}: ${(total / KB).toFixed(1)} kB in ${responses.length} requests `
                    + `(document ${(sum('document') / KB).toFixed(1)}, css ${(sum('stylesheet') / KB).toFixed(1)}, js ${(sum('script') / KB).toFixed(1)}, `
                    + `fonts ${(sum('font') / KB).toFixed(1)}, images ${(sum('image') / KB).toFixed(1)}), ${elements} elements`,
            });
        });
    }
});
