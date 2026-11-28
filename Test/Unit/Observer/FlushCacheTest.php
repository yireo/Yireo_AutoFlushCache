<?php declare(strict_types=1);

namespace Yireo\AutoFlushCache\Test\Unit\Observer;

use Magento\Backend\Model\Auth\Session as AuthSession;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\State;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Event\Observer;
use Magento\User\Model\User;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Yireo\AutoFlushCache\Model\FlushState;
use Yireo\AutoFlushCache\Observer\FlushCache;

class FlushCacheTest extends TestCase
{
    /** @var TypeListInterface&MockObject */
    private TypeListInterface $cacheTypeList;

    /** @var AuthorizationInterface&MockObject */
    private AuthorizationInterface $authorization;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    private FlushState $flushState;

    protected function setUp(): void
    {
        $this->cacheTypeList = $this->createMock(TypeListInterface::class);
        $this->authorization = $this->createMock(AuthorizationInterface::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->flushState = new FlushState();
    }

    public function testPublicConstants(): void
    {
        $this->assertSame('Magento_Backend::refresh_cache_type', FlushCache::ACL_RESOURCE);
        $this->assertSame(['config', 'block_html', 'full_page'], FlushCache::CACHE_TYPES);
    }

    /**
     * @dataProvider getNonDeveloperModes
     */
    public function testDoesNothingOutsideDeveloperMode(string $mode): void
    {
        $this->authorization->expects($this->never())->method('isAllowed');
        $this->cacheTypeList->expects($this->never())->method('cleanType');
        $this->logger->expects($this->never())->method('info');

        $this->createObserver($mode)->execute(new Observer());

        $this->assertFalse($this->flushState->isFlushed());
    }

    /**
     * @return array<string, array<int, string>>
     */
    public static function getNonDeveloperModes(): array
    {
        return [
            'production' => [State::MODE_PRODUCTION],
            'default' => [State::MODE_DEFAULT],
        ];
    }

    public function testDoesNothingWithoutAclPermission(): void
    {
        $this->authorization->expects($this->once())
            ->method('isAllowed')
            ->with('Magento_Backend::refresh_cache_type')
            ->willReturn(false);
        $this->cacheTypeList->expects($this->never())->method('cleanType');
        $this->logger->expects($this->never())->method('info');

        $this->createObserver(State::MODE_DEVELOPER)->execute(new Observer());

        $this->assertFalse($this->flushState->isFlushed());
    }

    public function testCleansOnlyConfiguredCacheTypesInOrder(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);

        $cleanedTypes = [];
        $this->cacheTypeList->expects($this->exactly(3))
            ->method('cleanType')
            ->willReturnCallback(function (string $type) use (&$cleanedTypes): void {
                $cleanedTypes[] = $type;
            });
        $this->cacheTypeList->expects($this->never())->method('invalidate');

        $this->createObserver(State::MODE_DEVELOPER)->execute(new Observer());

        $this->assertSame(['config', 'block_html', 'full_page'], $cleanedTypes);
        $this->assertTrue($this->flushState->isFlushed());
    }

    public function testLogsCleanedTypesAndAdminUser(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);

        $user = $this->createMock(User::class);
        $user->method('getUserName')->willReturn('jdoe');

        $this->logger->expects($this->once())
            ->method('info')
            ->with(
                $this->stringContains('Yireo_AutoFlushCache'),
                ['types' => ['config', 'block_html', 'full_page'], 'admin_user' => 'jdoe']
            );

        $this->createObserver(State::MODE_DEVELOPER, $user)->execute(new Observer());
    }

    public function testLogsEmptyAdminUserWithoutSessionUser(): void
    {
        $this->authorization->method('isAllowed')->willReturn(true);

        $this->logger->expects($this->once())
            ->method('info')
            ->with(
                $this->anything(),
                ['types' => ['config', 'block_html', 'full_page'], 'admin_user' => '']
            );

        $this->createObserver(State::MODE_DEVELOPER)->execute(new Observer());
    }

    private function createObserver(string $mode, ?User $user = null): FlushCache
    {
        $appState = $this->createMock(State::class);
        $appState->method('getMode')->willReturn($mode);

        $authSession = $this->getMockBuilder(AuthSession::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['__call'])
            ->getMock();
        $authSession->method('__call')->willReturnCallback(
            fn (string $method) => $method === 'getUser' ? $user : null
        );

        return new FlushCache(
            $this->cacheTypeList,
            $this->authorization,
            $appState,
            $authSession,
            $this->logger,
            $this->flushState
        );
    }
}
