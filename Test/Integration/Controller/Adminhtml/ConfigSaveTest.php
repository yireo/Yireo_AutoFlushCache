<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Test\Integration\Controller\Adminhtml;

use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\App\Cache\Type\Block as BlockCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Message\MessageInterface;
use Magento\TestFramework\TestCase\AbstractBackendController;
use Magento\User\Model\User;
use Yireo\AutoFlushCache\Observer\FlushCache;

/**
 * @magentoAppArea adminhtml
 * @magentoAppIsolation enabled
 * @magentoDbIsolation enabled
 * @magentoCache all enabled
 */
class ConfigSaveTest extends AbstractBackendController
{
    private const BLOCK_CACHE_ID = 'yireo_autoflushcache_controller_block';
    private const OTHER_CACHE_ID = 'yireo_autoflushcache_controller_other';
    private const OTHER_CACHE_TAG = 'YIREO_AUTOFLUSHCACHE_CONTROLLER';

    protected function setUp(): void
    {
        parent::setUp();

        $this->_objectManager->get(BlockCache::class)->save('block', self::BLOCK_CACHE_ID);
        $this->_objectManager->get(CacheInterface::class)
            ->save('other', self::OTHER_CACHE_ID, [self::OTHER_CACHE_TAG]);

        $typeList = $this->_objectManager->get(TypeListInterface::class);
        foreach (FlushCache::CACHE_TYPES as $type) {
            $typeList->invalidate($type);
        }
    }

    protected function tearDown(): void
    {
        $this->_objectManager->get(CacheInterface::class)->remove(self::OTHER_CACHE_ID);
        $this->_objectManager->get(BlockCache::class)->remove(self::BLOCK_CACHE_ID);
        $this->_objectManager->get(TypeListInterface::class)->cleanType('full_page');

        parent::tearDown();
    }

    public function testSavingConfigurationCleansCacheTypesAndLeavesNoInvalidatedTypes(): void
    {
        $this->saveConfig('general', 'store_information', 'name', 'AutoFlushCache Store ' . time());

        $this->assertSessionMessages(
            $this->equalTo(['You saved the configuration.']),
            MessageInterface::TYPE_SUCCESS
        );

        $this->assertFalse($this->_objectManager->get(BlockCache::class)->load(self::BLOCK_CACHE_ID));
        $this->assertSame('other', $this->_objectManager->get(CacheInterface::class)->load(self::OTHER_CACHE_ID));
        $this->assertSame([], $this->getInvalidatedTypes());
    }

    public function testFailingSaveDoesNotCleanCache(): void
    {
        $this->saveConfig('web', 'cookie', 'cookie_lifetime', 'not-a-number');

        $this->assertSessionMessages($this->isEmpty(), MessageInterface::TYPE_SUCCESS);
        $this->assertSessionMessages($this->logicalNot($this->isEmpty()), MessageInterface::TYPE_ERROR);

        $this->assertSame('block', $this->_objectManager->get(BlockCache::class)->load(self::BLOCK_CACHE_ID));
        $this->assertSame(FlushCache::CACHE_TYPES, $this->getInvalidatedTypes());
    }

    public function testSavingConfigurationWithoutAclPermissionDoesNotCleanCache(): void
    {
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $user = $this->_auth->getUser();
        $this->assertInstanceOf(User::class, $user);
        $acl->deny($user->getRoles(), FlushCache::ACL_RESOURCE);

        $this->saveConfig('general', 'store_information', 'name', 'AutoFlushCache Store ' . time());

        $this->assertSessionMessages(
            $this->equalTo(['You saved the configuration.']),
            MessageInterface::TYPE_SUCCESS
        );

        $this->assertSame('block', $this->_objectManager->get(BlockCache::class)->load(self::BLOCK_CACHE_ID));
        $this->assertSame(FlushCache::CACHE_TYPES, $this->getInvalidatedTypes());
    }

    private function saveConfig(string $section, string $group, string $field, string $value): void
    {
        $request = $this->getRequest();
        $this->assertInstanceOf(HttpRequest::class, $request);
        $request
            ->setPostValue(['groups' => [$group => ['fields' => [$field => ['value' => $value]]]]])
            ->setParam('section', $section)
            ->setMethod(HttpRequest::METHOD_POST);

        $this->dispatch('backend/admin/system_config/save');

        $response = $this->getResponse();
        $this->assertInstanceOf(HttpResponse::class, $response);
        $this->assertTrue($response->isRedirect(), 'Redirect was expected after saving');
    }

    /**
     * @return string[]
     */
    private function getInvalidatedTypes(): array
    {
        $invalidatedTypes = array_keys($this->_objectManager->get(TypeListInterface::class)->getInvalidated());

        return array_values(array_intersect(FlushCache::CACHE_TYPES, $invalidatedTypes));
    }
}
