import {test, expect, Page} from '@playwright/test';

export const HYVA_THEME = 'Hyva/default-csp';
export const LUMA_THEME = 'Magento/luma';

/**
 * The notice is part of the server-rendered data of the notification area, which is rendered with Knockout afterwards
 */
export const CACHE_NOTICE = 'One or more of the Cache Types are invalidated';
export const NEWSLETTER_FORM = 'form[action*="newsletter/subscriber/new"]';

type AdminUser = {username: string, password: string, email: string, resources: string[]};

const password = process.env.AUTOFLUSHCACHE_ADMIN_PASSWORD || 'AutoFlush123!';

export const FULL_ADMIN: AdminUser = {
    username: 'autoflushcache_full',
    password,
    email: 'autoflushcache_full@example.com',
    resources: ['Magento_Backend::all'],
};

export const RESTRICTED_ADMIN: AdminUser = {
    username: 'autoflushcache_restricted',
    password,
    email: 'autoflushcache_restricted@example.com',
    resources: [
        'Magento_Backend::admin',
        'Magento_Backend::dashboard',
        'Magento_Backend::stores',
        'Magento_Backend::stores_settings',
        'Magento_Config::config',
        'Magento_Newsletter::newsletter',
        'Magento_Backend::system',
        'Magento_Backend::tools',
        'Magento_Backend::cache',
        'Magento_Backend::system_other_settings',
        'Magento_AdminNotification::adminnotification',
        'Magento_AdminNotification::show_list',
    ],
};

export const adminPath = (): string => (process.env.ADMIN_PATH ?? '').trim().replace(/^\/+|\/+$/g, '') || 'admin';

/**
 * Configure the theme, both admin users and an enabled newsletter; the configure endpoint also cleans all caches.
 * The theme is passed with every call, because the endpoint resets the theme to Magento/luma when it is missing.
 */
export async function configure(page: Page, theme: string) {
    const response = await page.request.post('/loki_functional_tests/index/configure?token=' + process.env.TEST_TOKEN, {
        form: {
            config: JSON.stringify({
                theme,
                adminUser: [FULL_ADMIN, RESTRICTED_ADMIN],
                config: {
                    'admin/security/use_form_key': 0,
                    'newsletter/general/active': 1,
                    'web/cookie/cookie_lifetime': 3600,
                },
            }),
        },
    });

    const body = await response.text();
    let data: any;
    try {
        data = JSON.parse(body);
    } catch (error) {
        throw new Error(`Configure endpoint returned no JSON (status ${response.status()}): ${body.slice(0, 500)}`);
    }

    expect(data.error, 'Configure error').toBeFalsy();

    const themeErrors: string[] = data.result?.theme?.errors ?? [];
    test.skip(themeErrors.some(error => error.includes('not found')), `Theme "${theme}" is not installed`);
    expect(themeErrors, 'Configure theme errors').toEqual([]);

    for (const user of data.result?.adminUser ?? []) {
        expect(user.errors ?? [], `Admin user "${user.username}" could not be created`).toEqual([]);
    }
}

export type StorefrontPage = {cacheStatus: string, body: string};

/**
 * Fetch the homepage and return the full page cache status (HIT or MISS), which Magento sends in developer mode
 */
export async function getHomepage(page: Page): Promise<StorefrontPage> {
    const response = await page.request.get('/');
    expect(response.status(), 'Status of homepage').toBe(200);

    const cacheStatus = response.headers()['x-magento-cache-debug'] ?? '';
    test.skip(cacheStatus === '', 'No X-Magento-Cache-Debug header: Full Page Cache disabled or no developer mode');

    return {cacheStatus, body: await response.text()};
}

/**
 * Load the homepage until it is served from the full page cache
 */
export async function warmUpHomepage(page: Page): Promise<StorefrontPage> {
    let homepage = await getHomepage(page);
    for (let i = 0; i < 3 && homepage.cacheStatus !== 'HIT'; i++) {
        homepage = await getHomepage(page);
    }

    expect(homepage.cacheStatus, 'Homepage is not cached').toBe('HIT');
    return homepage;
}

/**
 * Open a System Configuration section, logging in first when the login form is shown
 */
export async function openConfigSection(page: Page, user: AdminUser, section: string) {
    await page.goto(`/${adminPath()}/admin/system_config/edit/section/${section}/`);

    const usernameField = page.locator('#username');
    if (await usernameField.count() > 0) {
        await usernameField.fill(user.username);
        await page.locator('#login').fill(user.password);
        await page.locator('.action-login').click();
        await expect(page.locator('#username'), 'Admin login failed').toHaveCount(0);
    }

    await expect(page.locator('#config-edit-form')).toBeVisible();
    await page.waitForLoadState('networkidle');
}

/**
 * Show the field of a configuration group and stop it from using the system value
 */
async function prepareField(page: Page, groupId: string, fieldId: string) {
    const field = page.locator('#' + fieldId);
    await expect(async () => {
        if (!await field.isVisible()) {
            await page.locator(`#${groupId}-head`).click();
        }

        await expect(field).toBeVisible({timeout: 1000});
    }).toPass();

    const inherit = page.locator(`#${fieldId}_inherit`);
    if (await inherit.count() > 0 && await inherit.isChecked()) {
        await inherit.uncheck();
    }

    await expect(field).toBeEnabled();
}

export async function setNewsletterActive(page: Page, user: AdminUser, active: boolean) {
    await openConfigSection(page, user, 'newsletter');
    await prepareField(page, 'newsletter_general', 'newsletter_general_active');
    await page.locator('#newsletter_general_active').selectOption(active ? '1' : '0');
    await saveConfig(page);
}

/**
 * Save an invalid cookie lifetime, which is rejected by its backend model; the form is submitted natively to bypass
 * the client-side validation
 */
export async function saveInvalidCookieLifetime(page: Page, user: AdminUser) {
    await openConfigSection(page, user, 'web');
    await prepareField(page, 'web_cookie', 'web_cookie_cookie_lifetime');
    await page.locator('#web_cookie_cookie_lifetime').fill('not-a-number');

    await submitAndWaitForRedirect(page, () => page.locator('#config-edit-form').evaluate(form => {
        (form as HTMLFormElement).submit();
    }));
}

async function saveConfig(page: Page) {
    await submitAndWaitForRedirect(page, () => page.locator('#save').click());
}

/**
 * Wait for the configuration page that the save request redirects to; waiting for its URL is not enough, because
 * that URL is already open before saving
 */
async function submitAndWaitForRedirect(page: Page, submit: () => Promise<void>) {
    await Promise.all([
        page.waitForResponse(response => !!response.request().redirectedFrom()?.url().includes('/system_config/save')),
        submit(),
    ]);

    await page.waitForLoadState('domcontentloaded');
}
