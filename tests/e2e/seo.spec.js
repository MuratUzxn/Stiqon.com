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
