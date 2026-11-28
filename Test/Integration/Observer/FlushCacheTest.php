<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Test\Integration\Observer;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Config\Reader as EventConfigReader;
use Magento\Framework\Event\ConfigInterface as EventConfigInterface;
use Magento\Framework\Event\ManagerInterface as EventManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\AutoFlushCache\Model\FlushState;
use Yireo\AutoFlushCache\Observer\ClearFullPageInvalidation;
use Yireo\AutoFlushCache\Observer\FlushCache;

class FlushCacheTest extends TestCase
{
    private const BLOCK_CACHE_ID = 'yireo_autoflushcache_test_block';
    private const OTHER_CACHE_ID = 'yireo_autoflushcache_test_other';
    private const OTHER_CACHE_TAG = 'YIREO_AUTOFLUSHCACHE_TEST';

    private const OBSERVERS = [
        'auto_flush_cache' => [
            'event' => 'admin_system_config_save',
            'instance' => FlushCache::class,
        ],
        'auto_flush_cache_clear_full_page_invalidation' => [
            'event' => 'controller_action_postdispatch_adminhtml_system_config_save',
            'instance' => ClearFullPageInvalidation::class,
        ],
    ];

    protected function tearDown(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        if ($objectManager instanceof ObjectManager) {
            $objectManager->removeSharedInstance(FlushCache::class);
            $objectManager->removeSharedInstance(FlushState::class);
        }

        $objectManager->get(CacheInterface::class)->remove(self::OTHER_CACHE_ID);
        $objectManager->get(BlockCache::class)->remove(self::BLOCK_CACHE_ID);
    }

    public function testObserversAreOnlyRegisteredForTheirEventsInAdminhtml(): void
    {
        $reader = Bootstrap::getObjectManager()->get(EventConfigReader::class);
        $adminhtmlEvents = $reader->read('adminhtml');

        foreach (self::OBSERVERS as $observerName => $observer) {
            $this->assertSame(
                $observer['instance'],
                $adminhtmlEvents[$observer['event']][$observerName]['instance'] ?? null,
                $observerName
            );

            foreach ($adminhtmlEvents as $eventName => $observers) {
                if ($eventName !== $observer['event']) {
                    $this->assertArrayNotHasKey($observerName, $observers, 'adminhtml: ' . $eventName);
                }
            }

            foreach (['global', 'frontend'] as $scope) {
                foreach ($reader->read($scope) as $eventName => $observers) {
                    $this->assertArrayNotHasKey($observerName, $observers, $scope . ': ' . $eventName);
                }
            }
        }
    }

    /**
     * @magentoAppArea adminhtml
     */
    public function testFullPageInvalidationIsClearedAfterPageCacheInvalidatesIt(): void
    {
        $observerNames = array_keys(Bootstrap::getObjectManager()->get(EventConfigInterface::class)
            ->getObservers('controller_action_postdispatch_adminhtml_system_config_save'));

        $position = array_search('auto_flush_cache_clear_full_page_invalidation', $observerNames, true);
        $this->assertIsInt($position);

        $pageCachePosition = array_search('flush_all_pagecache', $observerNames, true);
        if ($pageCachePosition === false) {
            $this->markTestSkipped('Magento_PageCache is not enabled');
        }

        $this->assertGreaterThan($pageCachePosition, $position);
    }

    /**
     * @magentoAppArea adminhtml
     * @magentoCache block_html enabled
     */
    public function testConfigSaveEventCleansCacheTypesWithoutFlushingCacheStorage(): void
    {
        $this->registerAllowedObserver();
        $this->saveCacheEntries();

        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(EventManagerInterface::class)->dispatch('admin_system_config_save', [
            'configData' => ['section' => 'general', 'website' => null, 'store' => null, 'groups' => []],
            'request' => $objectManager->get(RequestInterface::class),
        ]);

        $this->assertFalse($objectManager->get(BlockCache::class)->load(self::BLOCK_CACHE_ID));
        $this->assertSame('other', $objectManager->get(CacheInterface::class)->load(self::OTHER_CACHE_ID));
        $this->assertTrue($objectManager->get(FlushState::class)->isFlushed());
    }

    /**
     * @magentoAppArea adminhtml
     * @magentoCache all enabled
     */
    public function testConfigSavePostDispatchEventDoesNotCleanCacheWithoutConfigSaveEvent(): void
    {
        $this->registerAllowedObserver();
        $this->saveCacheEntries();

        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(EventManagerInterface::class)
            ->dispatch('controller_action_postdispatch_adminhtml_system_config_save');

        $this->assertSame('block', $objectManager->get(BlockCache::class)->load(self::BLOCK_CACHE_ID));
        $this->assertFalse($objectManager->get(FlushState::class)->isFlushed());
    }

    private function registerAllowedObserver(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->assertInstanceOf(ObjectManager::class, $objectManager);

        $authorization = $this->createMock(AuthorizationInterface::class);
        $authorization->method('isAllowed')->willReturn(true);

        $appState = $this->createMock(State::class);
        $appState->method('getMode')->willReturn(State::MODE_DEVELOPER);

        $observer = new FlushCache(
            $objectManager->get(TypeListInterface::class),
            $authorization,
            $appState,
            $objectManager->create(AuthSession::class),
            $this->createMock(LoggerInterface::class),
            $objectManager->get(FlushState::class)
        );
        $objectManager->addSharedInstance($observer, FlushCache::class);
    }

    private function saveCacheEntries(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $objectManager->get(BlockCache::class)->save('block', self::BLOCK_CACHE_ID);
        $objectManager->get(CacheInterface::class)->save('other', self::OTHER_CACHE_ID, [self::OTHER_CACHE_TAG]);

        $this->assertSame('block', $objectManager->get(BlockCache::class)->load(self::BLOCK_CACHE_ID));
        $this->assertSame('other', $objectManager->get(CacheInterface::class)->load(self::OTHER_CACHE_ID));
    }
}
