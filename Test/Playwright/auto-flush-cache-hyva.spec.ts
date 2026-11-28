import {test} from '@playwright/test';
import {HYVA_THEME} from './lib/auto-flush-cache';
import {defineAutoFlushCacheTests} from './lib/auto-flush-cache-tests';

test.describe('AutoFlushCache (Hyva)', function () {
    defineAutoFlushCacheTests(HYVA_THEME);
});
