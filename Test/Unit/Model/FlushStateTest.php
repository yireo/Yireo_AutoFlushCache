<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Test\Unit\Model;

use PHPUnit\Framework\TestCase;
use Yireo\AutoFlushCache\Model\FlushState;

class FlushStateTest extends TestCase
{
    public function testIsFlushedAfterBeingMarked(): void
    {
        $flushState = new FlushState();
        $this->assertFalse($flushState->isFlushed());

        $flushState->markAsFlushed();
        $this->assertTrue($flushState->isFlushed());
    }
}
