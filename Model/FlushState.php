<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Model;

class FlushState
{
    private bool $flushed = false;

    public function markAsFlushed(): void
    {
        $this->flushed = true;
    }

    public function isFlushed(): bool
    {
        return $this->flushed;
    }
}
