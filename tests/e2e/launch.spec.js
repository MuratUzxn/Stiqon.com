import { test, expect, cli, logInAsAdministrator, siteSettings } from './fixtures.js';

/**
 * Administration → Stiqon → Go-Live-Prüfung: what has to be in place before the
 * shop opens. This site is full of examples (tools/dev/shop-settings.php), so it
 * shows the page as a new shop sees it.
 */
test.describe('the check before opening the shop', () => {
    test('names what is still missing and where to put it right', async ({ page }) => {
        await logInAsAdministrator(page);
        await page.goto('/wp-admin/admin.php?page=stiqon');

        await expect(page.getByRole('heading', { level: 1, name: 'Go-Live-Prüfung' })).toBeVisible();
        // In the menu – which a phone folds away behind its button.
        await expect(page.locator('#adminmenu a[href="admin.php?page=stiqon"]').first()).toBeAttached();

        const legal = page.locator('tr[data-check="legal-pages"]');

        await expect(legal).toHaveAttribute('data-ok', 'no');
        await expect(legal).toContainText('Offen');
        await expect(legal).toContainText('„Impressum“');
        await expect(legal.getByRole('link', { name: 'Seiten bearbeiten' })).toHaveAttribute('href', /\/wp-admin\/edit\.php\?post_type=page$/);

        await expect(page.locator('tr[data-check="example-products"]')).toContainText('Beispielprodukte');

        // The example designs the site shows keep it from opening as its example products do.
        const designs = page.locator('tr[data-check="example-designs"]');

        await expect(designs).toHaveAttribute('data-ok', 'no');
        await expect(designs).toContainText(/\d+ Beispieldesigns aus der Entwicklung sind noch veröffentlicht\./);
        await expect(designs.getByRole('link', { name: 'Designs', exact: true })).toHaveAttribute('href', /\/wp-admin\/edit\.php\?post_type=stiqon_design$/);

        await expect(page.locator('tr[data-check="privacy"]')).toHaveAttribute('data-ok', 'yes');
        await expect(page.locator('tr[data-check="privacy"]')).toContainText('Erfüllt');
        await expect(page.getByText(/\d+ von 11 Pflichtpunkten sind noch offen\./)).toBeVisible();

        // This site is open already: there is nothing to open, and the page says where WooCommerce's own switch is.
        await expect(page.getByText('Der Shop ist geöffnet')).toBeVisible();
        await expect(page.getByRole('button', { name: 'Shop eröffnen' })).toHaveCount(0);
        await expect(page.getByRole('link', { name: /Sichtbarkeit der Website/ })).toHaveAttribute('href', /tab=site-visibility/);

        // Every finding fits the screen, also a phone's.
        const checks = page.locator('table.stiqon-launch-checks').first();

        expect(await checks.evaluate((table) => table.scrollWidth - table.parentElement.clientWidth)).toBeLessThanOrEqual(0);
    });

    test('while the shop is announced, it opens only once every required point is met', async ({ page }) => {
        cli('option', 'update', 'woocommerce_coming_soon', 'yes');

        try {
            await logInAsAdministrator(page);
            await page.goto('/wp-admin/admin.php?page=stiqon');

            const open = page.getByRole('button', { name: 'Shop eröffnen' });

            await expect(open).toBeDisabled();
            await expect(page.getByText('sobald alle Pflichtpunkte erfüllt sind')).toBeVisible();

            // Sent all the same – the button switched on by hand: refused, and the shop stays announced.
            await open.evaluate((button) => {
                button.disabled = false;
            });
            await open.click();

            await expect(page).toHaveURL(/stiqon-opened=refused/);
            await expect(page.locator('.notice-error')).toContainText('Der Shop ist noch nicht eröffnet');
            expect(cli('option', 'get', 'woocommerce_coming_soon')).toBe('yes');
        } finally {
            cli('option', 'update', 'woocommerce_coming_soon', 'no');
        }
    });
});

/**
 * How a customer's data is used, said where it is asked for. Germanized takes
 * WooCommerce's sentences out; the plugin puts them back (src/Legal/PrivacyNotes.php).
 */
test.describe('the note on personal data', () => {
    test('the registration says how the data is used and links the privacy policy', async ({ page }) => {
        await page.goto('/mein-konto/');

        const note = page.locator('form.woocommerce-form-register .woocommerce-privacy-policy-text');

        await expect(note).toHaveCount(1);
        await expect(note).toContainText('personenbezogenen Daten');
        await expect(note.getByRole('link', { name: 'Datenschutzerklärung' })).toHaveAttribute('href', /\/datenschutz\/$/);
    });

    test('the checkout says it too, also after WooCommerce has fetched its parts anew', async ({ page }) => {
        await page.goto('/produkt/runde-sticker/');
        await page.getByRole('button', { name: 'In den Warenkorb' }).click();
        await expect(page.getByText('wurde Ihrem Warenkorb hinzugefügt')).toBeVisible();

        const refreshed = page.waitForResponse((response) => response.url().includes('wc-ajax=update_order_review'));

        await page.goto('/kasse/');
        await refreshed;
        await expect(page.locator('.blockUI')).toHaveCount(0);

        const note = page.locator('form.checkout .woocommerce-privacy-policy-text');

        await expect(note).toHaveCount(1);
        await expect(note).toContainText('personenbezogenen Daten');
        await expect(note.getByRole('link', { name: 'Datenschutzerklärung' })).toHaveAttribute('href', /\/datenschutz\/$/);

        // Beside the checkbox for the terms, not inside its row: there the note would end the row
        // early, and the checkbox's error would have nowhere to go.
        await expect(page.locator('.form-row #legal')).toHaveCount(1);
        await expect(page.locator('.form-row .woocommerce-privacy-policy-text')).toHaveCount(0);
    });

    test('without Germanized\'s checkbox for the terms, the note stands right before the order button', async ({ page }) => {
        await withTermsCheckbox({ is_enabled: 'no' }, async () => {
            await page.goto('/produkt/runde-sticker/');
            await page.getByRole('button', { name: 'In den Warenkorb' }).click();
            await expect(page.getByText('wurde Ihrem Warenkorb hinzugefügt')).toBeVisible();

            let refreshed = page.waitForResponse((response) => response.url().includes('wc-ajax=update_order_review'));

            await page.goto('/kasse/');
            await refreshed;
            await expect(page.locator('.blockUI')).toHaveCount(0);

            const note = page.locator('form.checkout .woocommerce-privacy-policy-text');

            await expect(page.locator('#legal')).toHaveCount(0);
            await expect(note).toHaveCount(1);
            await expect(note.getByRole('link', { name: 'Datenschutzerklärung' })).toHaveAttribute('href', /\/datenschutz\/$/);
            await expect(page.locator('.woocommerce-privacy-policy-text + #place_order')).toHaveCount(1);

            // WooCommerce fetches the order's parts anew whenever the address changes – still one note.
            refreshed = page.waitForResponse((response) => response.url().includes('wc-ajax=update_order_review'));
            await page.evaluate(() => window.jQuery(document.body).trigger('update_checkout'));
            await refreshed;
            await expect(page.locator('.blockUI')).toHaveCount(0);
            await expect(note).toHaveCount(1);
        });
    });

    test('the page for paying an order later says it too, with or without the checkbox for the terms', async ({ page }) => {
        const { ADMIN_USER } = siteSettings();
        const [order, url] = cli('eval', `
            $product = wc_get_product(get_page_by_path('runde-sticker', OBJECT, 'product')->ID);
            $order = wc_create_order(['customer_id' => get_user_by('login', '${ADMIN_USER}')->ID, 'status' => 'pending']);
            $order->add_product(wc_get_product($product->get_children()[0]), 1);
            $order->set_billing_email('bezahlen@example.com');
            $order->calculate_totals();
            echo $order->get_id(), ' ', $order->get_checkout_payment_url();
        `).split(' ');

        try {
            await logInAsAdministrator(page);

            const note = page.locator('#order_review .woocommerce-privacy-policy-text');

            await page.goto(url);
            await expect(page.locator('#order_review #place_order')).toBeVisible();
            await expect(note).toHaveCount(1);
            await expect(note).toContainText('personenbezogenen Daten');

            // The owner may leave the terms out of this page (Germanized → Checkboxen → „Allgemein“ → Orte).
            await withTermsCheckbox({ locations: ['checkout'] }, async () => {
                await page.goto(url);
                await expect(page.locator('#order_review #place_order')).toBeVisible();
                await expect(page.locator('#order_review #legal')).toHaveCount(0);
                await expect(note).toHaveCount(1);
            });
        } finally {
            cli('eval', `wc_get_order(${Number(order)})?->delete(true);`);
        }
    });
});

/**
 * Runs `use` with Germanized's checkbox for the terms changed as given, and puts its
 * settings back afterwards – whatever happens.
 */
async function withTermsCheckbox(change, use) {
    const option = 'woocommerce_gzd_legal_checkboxes_settings';
    const saved = cli('eval', `echo base64_encode(serialize(get_option('${option}', null)));`);
    const encoded = Buffer.from(JSON.stringify(change)).toString('base64');

    cli('eval', `
        $settings = (array) get_option('${option}', []);
        $settings['terms'] = array_merge((array) ($settings['terms'] ?? []), json_decode(base64_decode('${encoded}'), true));
        update_option('${option}', $settings, false);
    `);

    try {
        await use();
    } finally {
        cli('eval', `
            $saved = unserialize(base64_decode('${saved}'), ['allowed_classes' => false]);
            $saved === null ? delete_option('${option}') : update_option('${option}', $saved, false);
        `);
    }
}
