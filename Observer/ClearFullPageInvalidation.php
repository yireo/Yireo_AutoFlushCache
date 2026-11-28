<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Observer;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Yireo\AutoFlushCache\Model\FlushState;

/**
 * Magento_PageCache invalidates the full_page cache after the configuration is saved, so after FlushCache has
 * cleaned it. Clean it again, so that the cache type is not reported as invalidated in the backend.
 */
class ClearFullPageInvalidation implements ObserverInterface
{
    public const CACHE_TYPE = 'full_page';

    private TypeListInterface $cacheTypeList;
    private FlushState $flushState;

    public function __construct(
        TypeListInterface $cacheTypeList,
        FlushState $flushState
    ) {
        $this->cacheTypeList = $cacheTypeList;
        $this->flushState = $flushState;
    }

    public function execute(Observer $observer): void
    {
        if (!$this->flushState->isFlushed()) {
            return;
        }

        $this->cacheTypeList->cleanType(self::CACHE_TYPE);
    }
}
