import {
    test,
    expect,
} from '@playwright/test';
import {
    CACHE_NOTICE,
    FULL_ADMIN,
    NEWSLETTER_FORM,
    RESTRICTED_ADMIN,
    configure,
    getHomepage,
    saveInvalidCookieLifetime,
    setNewsletterActive,
    warmUpHomepage,
} from './auto-flush-cache';

/**
 * Shared test cases for Luma and Hyva: the storefront shows the newsletter form in the footer when the newsletter is
 * enabled, so saving that setting shows immediately whether the full page cache was cleaned or not
 */
export function defineAutoFlushCacheTests(theme: string) {
    test.describe.configure({mode: 'serial'});

    test.beforeEach(async ({page}) => {
        await configure(page, theme);
    });

    test('the homepage is served from the full page cache', async ({page}) => {
        const homepage = await warmUpHomepage(page);
        expect(homepage.body, 'Newsletter form on homepage').toContain('newsletter/subscriber/new');
    });

    test('saving the configuration cleans the cache without an invalidated cache notice', async ({page}) => {
        await warmUpHomepage(page);

        await setNewsletterActive(page, FULL_ADMIN, false);
        await expect(page.locator('.message-success')).toContainText('You saved the configuration.');
        expect(await page.content(), 'Invalidated cache notice').not.toContain(CACHE_NOTICE);

        const homepage = await getHomepage(page);
        expect(homepage.cacheStatus, 'Homepage after saving').toBe('MISS');
        expect(homepage.body, 'Newsletter form on homepage').not.toContain('newsletter/subscriber/new');

        await page.goto('/');
        await expect(page.locator(NEWSLETTER_FORM)).toHaveCount(0);
    });

    test('saving the configuration without permission to refresh cache types keeps the cache', async ({page}) => {
        await warmUpHomepage(page);

        await setNewsletterActive(page, RESTRICTED_ADMIN, false);
        await expect(page.locator('.message-success')).toContainText('You saved the configuration.');
        expect(await page.content(), 'Invalidated cache notice').toContain(CACHE_NOTICE);
        await expect(page.locator('body')).toContainText(CACHE_NOTICE);

        const homepage = await getHomepage(page);
        expect(homepage.cacheStatus, 'Homepage after saving').toBe('HIT');
        expect(homepage.body, 'Newsletter form on homepage').toContain('newsletter/subscriber/new');
    });

    test('a configuration save that fails keeps the cache', async ({page}) => {
        await warmUpHomepage(page);

        await saveInvalidCookieLifetime(page, FULL_ADMIN);
        await expect(page.locator('.message-error')).toContainText('Invalid cookie lifetime');
        await expect(page.locator('.message-success')).toHaveCount(0);

        const homepage = await getHomepage(page);
        expect(homepage.cacheStatus, 'Homepage after failed save').toBe('HIT');
    });
}
