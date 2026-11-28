# Yireo AutoFlushCache

<!-- badges.specs.start -->
<div class="github-specs-badges">

![Magento version](https://img.shields.io/badge/Magento-2.4.6%20%7C%202.4.9-orange)
![PHP version](https://img.shields.io/badge/PHP-8.2%E2%80%938.5-777BB4)
![License](https://img.shields.io/badge/License-OSL--3.0-blue)
![Latest Version](https://img.shields.io/packagist/v/yireo/magento2-autoflushcache)

</div>
<!-- badges.specs.end -->

Magento 2 module to automatically flush the cache whenever you save
something in the System Configuration.

**Do NOT use this in production.**

## Overview
When saving the System Configuration within Magento 2, the core
behaviour is to add a reminder in the backend that you should manually
flush the cache. In production, this is a good practice: Instead of
flushing the cache with every change, the cache is only flushed when
needed. In development, I always keep caching on, and then this becomes
annoying. This module automatically flushes the cache for you.

## Installation
Install this module within Magento 2 using composer:

    composer require yireo/magento2-autoflushcache --dev
    bin/magento module:enable Yireo_AutoFlushCache

## Technical architecture
This module listens to the event `admin_system_config_save`, which is
only dispatched after the System Configuration has been saved
successfully. It then refreshes the following cache types:

- `config`
- `block_html`
- `full_page`

The cache types are only refreshed when:

- Magento runs in developer mode;
- The current admin user is allowed to refresh cache types (ACL
  resource `Magento_Backend::refresh_cache_type`).

Other cache entries are left alone: The entire cache storage is not
flushed. Every refresh is logged (including the admin username) to the
system log.

`Magento_PageCache` marks the `full_page` cache as invalidated once the
save request is finished (event
`controller_action_postdispatch_adminhtml_system_config_save`). When the
cache types were refreshed during that request, this module refreshes
`full_page` once more, so that the backend does not show the
"One or more of the Cache Types are invalidated" notice.

## Current status

<!-- badges.test.start -->
<div class="github-pipeline-badges">

![Static Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_AutoFlushCache/static-tests.yml?label=static-tests)
![Unit Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_AutoFlushCache/unit-tests.yml?label=unit-tests)
![Integration Tests](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_AutoFlushCache/integration-tests.yml?label=integration-tests)
![Playwright](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_AutoFlushCache/playwright.yml?label=playwright)
![DI Compilation](https://img.shields.io/github/actions/workflow/status/yireo/Yireo_AutoFlushCache/compile.yml?label=compile)

</div>
<!-- badges.test.end -->
