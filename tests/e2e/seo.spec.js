import { test, expect, cli } from './fixtures.js';

/**
 * What a page tells search engines. The test site asks them to stay away
 * (Einstellungen › Lesen), and then the theme describes no page: the tests
 * that read descriptions let search engines in first, and put the setting
 * back afterwards.
 */

/** The page's description, or null – never more than one. */
async function description(page) {
    const tags = page.locator('meta[name="description"]');
    const count = await tags.count();

    expect(count).toBeLessThanOrEqual(1);

    return count === 1 ? tags.getAttribute('content') : null;
}

/** Search engines let in, or asked to stay away, for the tests of one block. */
function searchEngines(allowed) {
    let before;

    test.beforeAll(() => {
        before = cli('option', 'get', 'blog_public');
        cli('option', 'update', 'blog_public', allowed ? '1' : '0');
    });

    test.afterAll(() => {
        cli('option', 'update', 'blog_public', before);
    });
}

test.describe('a site open to search engines', () => {
    searchEngines(true);

    test('the home page says what the shop is, under one address', async ({ page, baseURL }) => {
        await page.goto('/?orderby=price&utm_source=newsletter');

        expect(await description(page)).toMatch(/^Werbemittel mit Ihrem Motiv – Sticker, Flyer/);
        // WordPress names no canonical address for a home page that lists: the theme does.
        await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', `${baseURL}/`);
    });

    test('an area is described by its lead, a product by its short description', async ({ page }) => {
        await page.goto('/sticker/');
        expect(await description(page)).toBe((await page.locator('h1 + p').textContent()).trim());

        await page.goto('/produkt/runde-sticker/');
        expect(await description(page)).toBe((await page.locator('.woocommerce-product-details__short-description').textContent()).trim());
    });

    test('a written page is described by its excerpt, once it has one', async ({ page }) => {
        const id = cli('post', 'list', '--post_type=page', '--name=impressum', '--field=ID');
        const excerpt = cli('post', 'get', id, '--field=post_excerpt');

        cli('post', 'update', id, '--post_excerpt=');
        await page.goto('/impressum/');
        expect(await description(page)).toBeNull();

        try {
            cli('post', 'update', id, '--post_excerpt=Wer hinter Stiqon steht: Anschrift, Kontakt, Register.');
            await page.goto('/impressum/');
            expect(await description(page)).toBe('Wer hinter Stiqon steht: Anschrift, Kontakt, Register.');
        } finally {
            cli('post', 'update', id, `--post_excerpt=${excerpt}`);
        }
    });

    test('a page search engines are asked to leave out is not described', async ({ page }) => {
        for (const path of ['/warenkorb/', '/?s=flyer']) {
            await page.goto(path);
            await expect(page.locator('meta[name="robots"]'), path).toHaveAttribute('content', /noindex/);
            expect(await description(page), path).toBeNull();
            await expect(page.locator('meta[property^="og:"]'), path).toHaveCount(0);
        }
    });

    test('a shared link shows the page\'s title, description and picture', async ({ page, request, baseURL }) => {
        // The tags of the link preview, each once.
        const preview = async (path) => {
            await page.goto(path);

            const tags = await page.locator('meta[property^="og:"], meta[name^="twitter:"]').evaluateAll((found) => found.map((tag) => [tag.getAttribute('property') ?? tag.getAttribute('name'), tag.content]));
            const names = tags.map(([name]) => name);

            expect(names, path).toEqual([...new Set(names)]);

            return Object.fromEntries(tags);
        };

        // The picture is there, and is one.
        const shown = async (tags) => {
            const response = await request.get(tags['og:image']);

            expect(response.status(), tags['og:image']).toBe(200);
            expect(response.headers()['content-type'], tags['og:image']).toMatch(/^image\//);
            expect(Number(tags['og:image:width'])).toBeGreaterThan(0);
            expect(Number(tags['og:image:height'])).toBeGreaterThan(0);
            expect(tags['og:image:alt']).not.toBe('');
        };

        const home = await preview('/');

        expect(home).toMatchObject({ 'og:site_name': 'Stiqon', 'og:type': 'website', 'og:locale': 'de_DE', 'og:title': await page.title(), 'og:url': `${baseURL}/`, 'og:description': await description(page), 'twitter:card': 'summary' });
        await shown(home);

        // The photo an area is shown with on the home page, with its text.
        const photo = page.locator('img[src$="/sortiment/aufkleber.webp"]').first();
        const photoText = await photo.getAttribute('alt');

        for (const path of ['/sticker/', '/produkt/runde-sticker/']) {
            const tags = await preview(path);

            expect(tags, path).toMatchObject({ 'og:title': (await page.getByRole('heading', { level: 1 }).textContent()).trim(), 'og:url': await page.locator('link[rel="canonical"]').getAttribute('href'), 'og:description': await description(page) });
            // A product has no photo of its own: it is shown with the photo of its area.
            expect(tags['og:image'], path).toMatch(/\/sortiment\/aufkleber\.webp$/);
            expect(tags['og:image:alt'], path).toBe(photoText);
            await shown(tags);
        }

        // An area without a photo, and a page of text: the shop's icon.
        for (const path of ['/flyer/', '/impressum/']) {
            const tags = await preview(path);

            expect(tags['og:image'], path).toMatch(/\/brand\/icon-512\.png$/);
            expect(tags['og:image:alt'], path).toBe('Stiqon');
            await shown(tags);
        }
    });
});

test.describe('a site closed to search engines', () => {
    searchEngines(false);

    test('describes no page, and still names the home page\'s one address', async ({ page, baseURL }) => {
        await page.goto('/');

        await expect(page.locator('meta[name="robots"]')).toHaveAttribute('content', /noindex/);
        expect(await description(page)).toBeNull();
        await expect(page.locator('link[rel="canonical"]')).toHaveAttribute('href', `${baseURL}/`);
    });
});
