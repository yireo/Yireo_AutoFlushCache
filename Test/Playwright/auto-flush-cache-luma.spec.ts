import {test} from '@playwright/test';
import {LUMA_THEME} from './lib/auto-flush-cache';
import {defineAutoFlushCacheTests} from './lib/auto-flush-cache-tests';

test.describe('AutoFlushCache (Luma)', function () {
    defineAutoFlushCacheTests(LUMA_THEME);
});
