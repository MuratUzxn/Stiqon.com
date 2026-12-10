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
            expect(tags['og:image:alt'], tags['og:image']).toMatch(/\S/);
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

    test('search engines learn who runs the shop, and where a product belongs', async ({ page, request, baseURL }) => {
        // Every node of the page's structured data, from all its blocks.
        const nodes = () => page.locator('script[type="application/ld+json"]').evaluateAll((scripts) => scripts.flatMap((script) => {
            const data = JSON.parse(script.textContent);

            return data['@graph'] ?? [data];
        }));

        await page.goto('/');

        const home = await nodes();
        const store = home.find((node) => node['@type'] === 'OnlineStore');

        expect(store).toMatchObject({ name: 'Stiqon', url: `${baseURL}/`, logo: { '@type': 'ImageObject' } });
        expect(home.find((node) => node['@type'] === 'WebSite')).toMatchObject({ name: 'Stiqon', url: `${baseURL}/`, inLanguage: 'de', publisher: { '@id': store['@id'] } });
        expect((await request.get(store.logo.url)).status()).toBe(200);

        // On a product page: the path the page shows, and the product itself at its end.
        await page.goto('/produkt/runde-sticker/');

        const product = await nodes();
        const shown = await page.getByRole('navigation', { name: 'Pfad' }).getByRole('link').evaluateAll((links) => links.map((link) => [link.textContent.trim(), link.href]));
        const path = product.filter((node) => node['@type'] === 'BreadcrumbList');

        expect(shown).toEqual([['Start', `${baseURL}/`], ['Sticker', `${baseURL}/sticker/`]]);
        expect(path).toHaveLength(1);
        expect(path[0].itemListElement.map((item) => [item.position, item.item.name, item.item['@id']])).toEqual([
            ...shown.map(([name, address], index) => [index + 1, name, address]),
            [3, (await page.getByRole('heading', { level: 1 }).textContent()).trim(), page.url()],
        ]);
        expect(product.filter((node) => node['@type'] === 'Product')).toHaveLength(1);
        expect(product.filter((node) => ['OnlineStore', 'WebSite'].includes(node['@type']))).toEqual([]);
    });

    test('the sitemap lists only pages search engines may take in', async ({ request, isMobile }) => {
        test.skip(isMobile, 'The sitemap is the same on every screen.');
        test.setTimeout(120_000);

        // The addresses a sitemap lists.
        const addresses = async (sitemap) => {
            const response = await request.get(sitemap);

            expect(response.status(), sitemap).toBe(200);

            return [...(await response.text()).matchAll(/<loc>([^<]+)<\/loc>/g)].map(([, address]) => address);
        };

        const sitemaps = await addresses('/wp-sitemap.xml');

        // WooCommerce's lists of a category or another property of products lead elsewhere (inc/shop.php).
        expect(sitemaps.filter((sitemap) => /taxonomies-(product_|pa_)/.test(sitemap))).toEqual([]);

        const listed = (await Promise.all(sitemaps.map(addresses))).flat();
        const shopPages = JSON.parse(cli('eval', 'echo wp_json_encode(array_map("get_permalink", [wc_get_page_id("shop"), wc_get_page_id("cart"), wc_get_page_id("checkout"), wc_get_page_id("myaccount"), eu_owb_get_withdrawal_page_id()]));'));

        expect(listed).toEqual(expect.arrayContaining([expect.stringMatching(/\/sticker\/$/), expect.stringMatching(/\/produkt\/runde-sticker\/$/), expect.stringMatching(/\/impressum\/$/)]));
        expect(shopPages).toHaveLength(5);
        expect(listed.filter((address) => shopPages.includes(address))).toEqual([]);

        // Every address listed answers itself – no redirect, no error – and lets search engines in.
        for (let start = 0; start < listed.length; start += 6) {
            await Promise.all(listed.slice(start, start + 6).map(async (address) => {
                const response = await request.get(address, { maxRedirects: 0 });

                expect(response.status(), address).toBe(200);
                expect(response.headers()['x-robots-tag'] ?? '', address).not.toContain('noindex');
                expect(await response.text(), address).not.toMatch(/<meta name=["']robots["'] content=["'][^"']*noindex/);
            }));
        }
    });

    test('while the shop is announced, there is no sitemap', async ({ request, baseURL, isMobile }) => {
        test.skip(isMobile, 'The sitemap is the same on every screen.');

        const before = cli('option', 'get', 'woocommerce_coming_soon');

        try {
            cli('option', 'update', 'woocommerce_coming_soon', 'yes');
            expect((await request.get('/wp-sitemap.xml')).status()).toBe(404);
            expect(await (await request.get('/robots.txt')).text()).not.toContain('Sitemap:');
        } finally {
            cli('option', 'update', 'woocommerce_coming_soon', before);
        }

        expect(await (await request.get('/robots.txt')).text()).toContain(`Sitemap: ${baseURL}/wp-sitemap.xml`);
    });
});

test.describe('addresses that lead elsewhere', () => {
    test('lead there for good, so search engines keep the one address', async ({ request, baseURL, isMobile }) => {
        test.skip(isMobile, 'Addresses are the same on every screen.');

        const where = async (address) => {
            const response = await request.get(address, { maxRedirects: 0 });

            return [response.status(), response.headers().location ?? null];
        };

        // WooCommerce's lists lead to the shop's own (inc/shop.php) …
        expect(await where('/shop/')).toEqual([301, `${baseURL}/`]);
        expect(await where('/?post_type=product')).toEqual([301, `${baseURL}/`]);
        expect(await where('/produktkategorie/sticker/')).toEqual([301, `${baseURL}/sticker/`]);
        // … but the private link of the announcement only for now: where it leads depends on its key.
        expect(await where('/shop/?woo-share=abc')).toEqual([302, `${baseURL}/sticker/?woo-share=abc`]);

        // A single page has no second page.
        expect(await where('/sticker/page/2/')).toEqual([301, `${baseURL}/sticker/`]);
        expect(await where('/produkt/runde-sticker/page/2/?utm_source=x')).toEqual([301, `${baseURL}/produkt/runde-sticker/`]);
        // The lists in an account count their pages by other means.
        expect(await where(cli('eval', 'echo wc_get_endpoint_url("orders", "2", get_permalink(wc_get_page_id("myaccount")));'))).toEqual([200, null]);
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
