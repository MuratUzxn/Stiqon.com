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
// The phone's menu leaves the registers to their row above it: every page has two
// links fewer, and the dot that marked the current one – about 0.1 kB of each document,
// 3 elements (2 on a page of no register) and 0.1 kB of the theme's stylesheet.
const pages = {
    // The home page's assortment: ten pictures of together 53 kB. The test's browser fetches them
    // with the page – without a known connection type Chromium loads lazy pictures up to about
    // 5000 px ahead – where a phone on 4G waits until they are about 1250 px away.
    // Its document shows the whole range drawn inline: a shirt, a tote, a calendar, a roll-up
    // or a mug weighs 1.3 to 1.8 kB compressed where a sticker weighs 0.8 kB – 20.4 kB in all.
    // Since pull request #8 the areas' own pictures carry a motif each: 0.6 kB more.
    // Measured: document 21.3, images 69.3, all 175.2 kB in 15 requests, 1120 elements.
    '/': { document: 21.6, total: 180, elements: 1170, image: 73, requests: 16 },
    // Twenty cards, each an inline drawing: about 800 elements. On top of what the
    // home page loads come the gallery's own script and the serif face of the samples.
    // Every page carries about 0.3 kB for a header that knows when it is older than
    // the cart (the Back button, a cache in front of the shop) and asks again.
    // The pages of "Produkte" name the twelve areas three times – in the register's row, the
    // phone's menu and the footer –, the others twice: in the menu and the footer. That is
    // about 0.7 kB and 50 elements more than the two areas were.
    // Measured: document 12.2, all 139.9 kB in 8 requests, 949 elements.
    '/sticker/': { document: 12.5, total: 143, elements: 990 },
    // The heaviest of the other areas: shirts, hoodies and totes, drawn with their folds and fabric.
    // Measured: document 15.3, all 143.0 kB in 8 requests, 839 elements.
    '/textilien/': { document: 15.5, total: 146, elements: 870 },
    // The designs: eight example pictures – stickers, flyers, a poster, a shirt –, in the small
    // sizes WordPress keeps of each (a card is half the phone wide). One request per picture on top
    // of the shared ones. The examples are drawn and scaled on each site, so their bytes depend on
    // the machine's image libraries (libgd, libpng, zlib): on CI they come out about 19 % heavier
    // than on Ubuntu 24.04 (six of them weighed 81 kB there against 68 kB here) – the same on
    // PHP 8.1 and 8.3. The limits follow CI, the run that decides: logos plus the examples × 1.19,
    // and a few percent on top.
    // Measured on Ubuntu 24.04: document 7.7, images 130.9 (logos 41.8, examples 89.1 – about
    // 106 on CI), all 201.6 kB (about 219 on CI) in 14 requests, 258 elements.
    '/design/': { document: 8, total: 225, elements: 275, image: 153, requests: 14 },
    // One design large, two more below it, and the small script that hands it to the motif.
    // Measured on Ubuntu 24.04: document 6.9, images 92.7 (logos 41.8, pictures 50.9 – about 61
    // on CI), all 163.1 kB (about 173 on CI) in 10 requests, 204 elements.
    '/design/beispiel-neu-eroeffnet/': { document: 7.2, total: 178, elements: 216, image: 107, requests: 10 },
    // A page of text from the editor – the legal pages. It carries the styles for
    // editor content in its document and nothing of WooCommerce: no stylesheet, no
    // script, no jQuery (it used to load 180 kB of each). It belongs to no register: the
    // areas are in the menu and the footer only.
    // Measured: document 8.8, all 113.6 kB in 6 requests, 174 elements.
    '/impressum/': { document: 9.2, total: 116, elements: 185 },
    // The pages WooCommerce draws, measured with a product in the cart. They bring
    // what its cart and checkout run on: jQuery (30 kB), the script behind the
    // select fields (21 kB), its own scripts and Germanized's. The classic pages,
    // that is – the ones built from blocks weighed 1,5 MB each.
    // Measured: document 10.4, stylesheets 18.0, scripts 91.0, all 212.1 kB in 20 requests, 337 elements.
    '/warenkorb/': { withCart: true, document: 10.7, total: 218, elements: 350, stylesheet: 18.2, script: 94, requests: 21 },
    // Mollie adds three small files of its own to the checkout (2 kB): the styles of its card fields
    // and payment icons, and a script for surcharges. With an API key its card fields come on top (W4a).
    // The theme's own stylesheet grew by 0.5 kB with the outline of every kind in search results.
    // The note on personal data above the terms – WooCommerce's sentence, put back where Germanized
    // takes it out – adds 0.2 kB to the document.
    // Measured: document 13.5, stylesheets 19.2, scripts 104.7, all 233.4 kB in 27 requests, 524 elements.
    '/kasse/': { withCart: true, document: 13.9, total: 238, elements: 540, stylesheet: 19.5, script: 108, requests: 28 },
};

// Stylesheets: the theme's own, measured at 11.6 kB on every page outside WooCommerce's.
// Scripts: the theme's own script with Alpine bundled in.
// Images: the two logo versions (header and footer), kept lossless on purpose – a lossy
// encoding saved a third of the bytes but left visible fringes on the letter edges.
const shared = { stylesheet: 12, script: 25, font: 60, image: 45, requests: 10, layoutShift: 0.05 };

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
