<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Test\Unit\Observer;

use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\Event\Observer;
use PHPUnit\Framework\TestCase;
use Yireo\AutoFlushCache\Model\FlushState;
use Yireo\AutoFlushCache\Observer\ClearFullPageInvalidation;

class ClearFullPageInvalidationTest extends TestCase
{
    public function testDoesNothingWhenCacheWasNotFlushed(): void
    {
        $cacheTypeList = $this->createMock(TypeListInterface::class);
        $cacheTypeList->expects($this->never())->method('cleanType');

        (new ClearFullPageInvalidation($cacheTypeList, new FlushState()))->execute(new Observer());
    }

    public function testCleansFullPageCacheWhenCacheWasFlushed(): void
    {
        $cacheTypeList = $this->createMock(TypeListInterface::class);
        $cacheTypeList->expects($this->once())->method('cleanType')->with('full_page');

        $flushState = new FlushState();
        $flushState->markAsFlushed();

        (new ClearFullPageInvalidation($cacheTypeList, $flushState))->execute(new Observer());
    }
}
