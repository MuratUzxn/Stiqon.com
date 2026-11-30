import { createHmac } from 'node:crypto';
import { test, expect, cli, logInAsAdministrator } from './fixtures.js';

/**
 * The code an authenticator app shows for a secret at a moment, as RFC 6238
 * defines it and Two Factor checks it: HMAC-SHA1 over the number of 30-second
 * steps since 1970, six digits. The secret comes in base32, as the page shows it.
 */
function authenticatorCode(secret, at = Date.now()) {
    const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
    const bits = [...secret.toUpperCase().replace(/=+$/, '')].map((character) => alphabet.indexOf(character).toString(2).padStart(5, '0')).join('');
    const key = Buffer.from(bits.match(/.{8}/g).map((byte) => parseInt(byte, 2)));
    const counter = Buffer.alloc(8);

    counter.writeBigUInt64BE(BigInt(Math.floor(at / 30_000)));

    const hash = createHmac('sha1', key).update(counter).digest();
    const offset = hash[hash.length - 1] & 0xf;

    return String((hash.readUInt32BE(offset) & 0x7fffffff) % 1_000_000).padStart(6, '0');
}

/** Fills WordPress' own login form and sends it; where it leads is up to the test. */
async function logInAt(page, login, password) {
    await page.goto('/wp-login.php');
    await page.locator('#user_login').fill(login);
    // Not with fill(): a failing step prints the calls before it, values included.
    await page.locator('#user_pass').evaluate((field, value) => {
        field.value = value;
    }, password);
    await page.locator('#wp-submit').click();
}

/** Fills the shop's own login (the account page) and sends it. */
async function logInAtTheShop(page, login, password) {
    await page.locator('#username').fill(login);
    await page.locator('#password').evaluate((field, value) => {
        field.value = value;
    }, password);
    await page.getByRole('button', { name: 'Anmelden', exact: true }).click();
}

/** A name for an account of this test run that no other run or project uses. */
function unique(prefix, testInfo) {
    return `${prefix}${testInfo.project.name.replace(/\W/g, '')}${Date.now()}`;
}

test.describe('what every page tells the browser', () => {
    test('the shop, the account, the login and the administration come with the protective headers', async ({ page }) => {
        const paths = ['/', '/sticker/', '/produkt/runde-sticker/', '/warenkorb/', '/mein-konto/', '/wp-login.php'];

        for (const path of paths) {
            const headers = (await page.goto(path)).headers();

            expect(headers['x-content-type-options'], path).toBe('nosniff');
            expect(headers['referrer-policy'], path).toBe('strict-origin-when-cross-origin');
            expect(headers['x-frame-options'], path).toBe('SAMEORIGIN');
            expect(headers['content-security-policy'], path).toContain("frame-ancestors 'self'");
            expect(headers['permissions-policy'], path).toBe('camera=(), microphone=(), geolocation=()');
            // This site answers over plain HTTP: keeping browsers to HTTPS is promised over HTTPS alone.
            expect(headers['strict-transport-security'], path).toBeUndefined();
        }

        await logInAsAdministrator(page);

        const admin = (await page.goto('/wp-admin/edit.php?post_type=page')).headers();

        expect(admin['x-frame-options']).toBe('SAMEORIGIN');
        expect(admin['content-security-policy']).toContain("frame-ancestors 'self'");
    });
});

test.describe('what the shop does not give away', () => {
    test.use({ expectedStatuses: [404] });

    test('author pages and feeds are not there, and no address leads to an account\'s name', async ({ page }) => {
        for (const path of ['/?author=1', '/author/admin/', '/feed/', '/comments/feed/', '/produkt/runde-sticker/feed/']) {
            const response = await page.goto(path);

            expect(response.status(), path).toBe(404);
            // Answered where it was asked: WordPress would forward /?author=1 to /author/<name>/.
            expect(response.request().redirectedFrom(), path).toBeNull();
            await expect(page.getByRole('heading', { level: 1 }), path).toHaveText('Diese Seite gibt es nicht.');
        }
    });

    test('the accounts behind the shop are for its staff only, also through the REST interface', async ({ request, baseURL }) => {
        for (const route of ['/wp-json/wp/v2/users', '/wp-json/wp/v2/users/1', '/wp-json/wp/v2/Users', '/?rest_route=/wp/v2/users']) {
            const response = await request.get(route);

            expect(response.status(), route).toBe(401);
            expect(await response.text(), route).not.toContain('"slug"');
        }

        // An embed of a page (oEmbed) says which site it is from, not who wrote it.
        const embed = await (await request.get(`/wp-json/oembed/1.0/embed?url=${encodeURIComponent(new URL('/sticker/', baseURL).href)}`)).json();

        expect(embed.title).toBeTruthy();
        expect(embed).not.toHaveProperty('author_name');
        expect(embed).not.toHaveProperty('author_url');
    });

    test('XML-RPC answers no method: no pingbacks, no logins that skip the brake and the second factor', async ({ request }) => {
        const call = (method) => request.post('/xmlrpc.php', {
            headers: { 'Content-Type': 'text/xml' },
            data: `<?xml version="1.0"?><methodCall><methodName>${method}</methodName><params></params></methodCall>`,
        });

        for (const method of ['pingback.ping', 'wp.getUsersBlogs', 'wp.getOptions']) {
            expect(await (await call(method)).text(), method).toContain('does not exist');
        }

        const listed = await (await call('system.listMethods')).text();

        expect(listed).not.toMatch(/<string>(wp|pingback|metaWeblog|blogger|mt)\./);
    });
});

test.describe('the login brake', () => {
    // Each run stands for an address of its own (a local site reads it from this header,
    // tools/dev/mu-plugins/stiqon-dev-login.php), so that runs and the other tests that log in
    // are not locked out by this one.
    test.use({ extraHTTPHeaders: { 'X-Stiqon-Test-Address': `198.51.100.${1 + Math.floor(Math.random() * 250)}` } });

    test('five wrong passwords lock a name at an address – the right one too – whether or not it has an account', async ({ page }, testInfo) => {
        const login = unique('bremse', testInfo);
        const password = `Richtig-${Date.now()}`;
        const nobody = unique('niemand', testInfo);
        const answers = {};

        cli('user', 'create', login, `${login}@example.com`, '--role=customer', `--user_pass=${password}`);

        for (const name of [login, nobody]) {
            await page.goto('/mein-konto/');

            for (let attempt = 1; attempt <= 5; attempt++) {
                await logInAtTheShop(page, name, `falsch-${attempt}`);
                await expect(page.locator('ul.woocommerce-error')).toContainText('passen nicht zusammen');
            }

            await logInAtTheShop(page, name, password);
            await expect(page.locator('ul.woocommerce-error')).toContainText('Zu viele fehlgeschlagene Anmeldungen');
            answers[name] = (await page.locator('ul.woocommerce-error').innerText()).trim();
        }

        // The same answer for an account and for a name that has none: the brake tells neither.
        expect(answers[nobody]).toBe(answers[login]);
        expect(answers[login]).toMatch(/in 15 Minuten noch einmal/);
        await expect(page.locator('.woocommerce-MyAccount-navigation')).toHaveCount(0);

        // The right password does not get through WordPress' own login either.
        await logInAt(page, login, password);
        await expect(page.locator('#login_error')).toContainText('Zu viele fehlgeschlagene Anmeldungen');
        await expect(page).toHaveURL(/wp-login\.php/);

        // Other customers at the same address are not affected.
        const other = unique('kundschaft', testInfo);

        cli('user', 'create', other, `${other}@example.com`, '--role=customer', `--user_pass=${password}`);
        await page.goto('/mein-konto/');
        await logInAtTheShop(page, other, password);
        await expect(page.locator('.woocommerce-MyAccount-navigation')).toBeVisible();
    });
});

test.describe('a second factor for everyone who runs the shop', () => {
    test('a new member of staff sets it up before anything else, and logs in with it from then on', async ({ page }, testInfo) => {
        const login = unique('team', testInfo);
        const password = `Team-${Date.now()}-Passwort`;

        cli('user', 'create', login, `${login}@example.com`, '--role=shop_manager', `--user_pass=${password}`);

        // Every page of the administration leads to the profile, which says why.
        await logInAt(page, login, password);
        await expect(page).toHaveURL(/\/wp-admin\/profile\.php$/);
        // Left before it has loaded, WordPress' profile page trips over its own check for unsaved
        // changes (user-profile.js reads its form before it has found it).
        await page.waitForLoadState('load');
        await expect(page.locator('.stiqon-two-factor-notice')).toContainText('Bitte richten Sie zuerst die Zwei-Faktor-Anmeldung ein');

        await page.goto('/wp-admin/edit.php?post_type=product');
        await expect(page).toHaveURL(/\/wp-admin\/profile\.php$/);

        // Two Factor's method for trying things out is no second factor: it is not offered.
        await expect(page.locator('#enabled-Two_Factor_Totp')).toBeVisible();
        await expect(page.locator('#enabled-Two_Factor_Dummy')).toHaveCount(0);

        // The authenticator app – played by the test, from the secret the page shows.
        const secret = await page.locator('#two-factor-totp-key').inputValue();

        await page.locator('#two-factor-totp-authcode').fill(authenticatorCode(secret));
        await page.locator('#two-factor-totp-options .totp-submit').click();
        await expect(page.locator('#two-factor-totp-options .success')).toBeVisible();

        // From now on the administration is open...
        await page.goto('/wp-admin/edit.php?post_type=product');
        await expect(page).toHaveURL(/\/wp-admin\/edit\.php\?post_type=product$/);
        await expect(page.locator('.stiqon-two-factor-notice')).toHaveCount(0);

        // ...and the password alone no longer gets in.
        await page.context().clearCookies();
        await logInAt(page, login, password);
        await expect(page.locator('#authcode')).toBeVisible();
        await page.goto('/wp-admin/');
        await expect(page).toHaveURL(/wp-login\.php/);

        // With the code it does (the form sends itself once six digits are in).
        await logInAt(page, login, password);
        await page.locator('#authcode').fill(authenticatorCode(secret, Date.now() + 30_000));
        await page.waitForURL(/\/wp-admin\//);
        await page.goto('/wp-admin/edit.php?post_type=product');
        await expect(page).toHaveURL(/\/wp-admin\/edit\.php\?post_type=product$/);
    });

    test('customers log in with their password, as before', async ({ page }, testInfo) => {
        const login = unique('kunde', testInfo);
        const password = `Kunde-${Date.now()}`;

        cli('user', 'create', login, `${login}@example.com`, '--role=customer', `--user_pass=${password}`);

        await page.goto('/mein-konto/');
        await logInAtTheShop(page, login, password);
        await expect(page.locator('.woocommerce-MyAccount-navigation')).toBeVisible();
        await expect(page.locator('#authcode')).toHaveCount(0);
    });
});
