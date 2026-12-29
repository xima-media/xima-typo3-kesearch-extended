<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\AbstractLogger;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorRequestLimiter;

final class VisitorRequestLimiterTest extends UnitTestCase
{
    private StorageInterface $storage;

    /** @var list<string> */
    private array $savedStates = [];

    /** @var list<array<mixed>> */
    private array $loggedContexts = [];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'test-encryption-key';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP'] = '';

        $savedStates = &$this->savedStates;
        $this->storage = new class($savedStates) implements StorageInterface {
            private readonly InMemoryStorage $storage;

            /**
             * @param list<string> $savedStates
             */
            public function __construct(
                private array &$savedStates,
            ) {
                $this->storage = new InMemoryStorage();
            }

            public function save(LimiterStateInterface $limiterState): void
            {
                $this->savedStates[] = serialize($limiterState);
                $this->storage->save($limiterState);
            }

            public function fetch(string $limiterStateId): ?LimiterStateInterface
            {
                return $this->storage->fetch($limiterStateId);
            }

            public function delete(string $limiterStateId): void
            {
                $this->storage->delete($limiterStateId);
            }
        };
    }

    #[Test]
    public function refusesAnAddressAboveItsLimitPerMinute(): void
    {
        $limiter = $this->limiter(['visitorRequestsPerMinute' => '2']);

        self::assertTrue($limiter->accept($this->request('203.0.113.7')));
        self::assertTrue($limiter->accept($this->request('203.0.113.7')));
        self::assertFalse($limiter->accept($this->request('203.0.113.7')));
        self::assertTrue($limiter->accept($this->request('203.0.113.8')));
    }

    #[Test]
    public function uncountedRequestsUseUpNoLimitButRespectTheSwitch(): void
    {
        $limiter = $this->limiter(['visitorRequestsPerMinute' => '1', 'visitorRequestsPerDay' => '1']);
        $request = $this->request('203.0.113.7');
        $uncounted = $request->withAttribute(VisitorRequestLimiter::UNCOUNTED, true);

        self::assertTrue($limiter->accept($uncounted));
        self::assertTrue($limiter->accept($uncounted));
        self::assertTrue($limiter->accept($request));
        self::assertFalse($this->limiter(['visitorRequestsPerDay' => '0'])->accept($uncounted));
    }

    #[Test]
    public function countsAnIpv6NetworkAsOneAddress(): void
    {
        $limiter = $this->limiter(['visitorRequestsPerMinute' => '1']);

        self::assertTrue($limiter->accept($this->request('2001:db8:1:2::a')));
        self::assertFalse($limiter->accept($this->request('2001:db8:1:2:ffff::b')));
        self::assertTrue($limiter->accept($this->request('2001:db8:1:3::a')));
    }

    #[Test]
    public function countsAnIpv4MappedAddressAsItsIpv4Address(): void
    {
        $limiter = $this->limiter(['visitorRequestsPerMinute' => '1']);

        self::assertTrue($limiter->accept($this->request('::ffff:203.0.113.7')));
        self::assertTrue($limiter->accept($this->request('::ffff:203.0.113.8')));
        self::assertFalse($limiter->accept($this->request('203.0.113.7')));
    }

    #[Test]
    public function refusesAllVisitorsOnceTheDailyBudgetIsUsedUp(): void
    {
        $limiter = $this->limiter(['visitorRequestsPerDay' => '2']);

        self::assertTrue($limiter->accept($this->request('203.0.113.1')));
        self::assertTrue($limiter->accept($this->request('203.0.113.2')));
        self::assertFalse($limiter->accept($this->request('203.0.113.3')));
    }

    #[Test]
    public function zeroRefusesEveryRequest(): void
    {
        self::assertFalse($this->limiter(['visitorRequestsPerMinute' => '0'])->accept($this->request('203.0.113.7')));
        self::assertFalse($this->limiter(['visitorRequestsPerDay' => '0'])->accept($this->request('203.0.113.7')));
    }

    #[Test]
    public function storesNoAddress(): void
    {
        $this->limiter([])->accept($this->request('203.0.113.7'));

        self::assertNotSame([], $this->savedStates);
        foreach ($this->savedStates as $state) {
            self::assertStringNotContainsString('203.0.113.7', $state);
        }
    }

    #[Test]
    public function refusesTheRequestWhenTheLimitsCannotBeChecked(): void
    {
        $this->storage = new class() implements StorageInterface {
            public function save(LimiterStateInterface $limiterState): void
            {
                throw new \RuntimeException('cache is not writable', 3572268849);
            }

            public function fetch(string $limiterStateId): ?LimiterStateInterface
            {
                return null;
            }

            public function delete(string $limiterStateId): void
            {
            }
        };

        self::assertFalse($this->limiter([])->accept($this->request('203.0.113.7')));
        self::assertNotSame([], $this->loggedContexts);
        foreach ($this->loggedContexts as $context) {
            self::assertStringNotContainsString('203.0.113.7', print_r($context, true));
            self::assertSame([], array_filter($context, static fn (mixed $value): bool => $value instanceof \Throwable));
        }
    }

    #[Test]
    public function eachScopeHasItsOwnCountersAndSettings(): void
    {
        $settings = ['visitorRequestsPerMinute' => '1', 'answerRequestsPerMinute' => '2', 'visitorRequestsPerDay' => '2', 'answerRequestsPerDay' => '3'];
        $search = $this->limiter($settings);
        $answer = $this->limiter($settings, 'answer');

        self::assertTrue($search->accept($this->request('203.0.113.7')));
        self::assertFalse($search->accept($this->request('203.0.113.7')));
        self::assertTrue($answer->accept($this->request('203.0.113.7')));
        self::assertTrue($answer->accept($this->request('203.0.113.7')));
        self::assertFalse($answer->accept($this->request('203.0.113.7')));

        self::assertTrue($search->accept($this->request('203.0.113.8')));
        self::assertFalse($search->accept($this->request('203.0.113.9')));
        self::assertTrue($answer->accept($this->request('203.0.113.8')));
        self::assertFalse($answer->accept($this->request('203.0.113.9')));
    }

    #[Test]
    public function aScopeUsesItsDefaultsWithoutSettings(): void
    {
        $answer = $this->limiter([], 'answer', 1, 2);

        self::assertTrue($answer->accept($this->request('203.0.113.7')));
        self::assertFalse($answer->accept($this->request('203.0.113.7')));
        self::assertTrue($answer->accept($this->request('203.0.113.8')));
        self::assertFalse($answer->accept($this->request('203.0.113.9')));
    }

    /**
     * @param array<string, string> $settings
     */
    private function limiter(array $settings, string $scope = 'visitor', int $defaultRequestsPerMinute = 20, int $defaultRequestsPerDay = 5000): VisitorRequestLimiter
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturnCallback(
            static fn (string $extension, string $path): mixed => $settings[$path] ?? '',
        );
        $loggedContexts = &$this->loggedContexts;
        $logger = new class($loggedContexts) extends AbstractLogger {
            /**
             * @param list<array<mixed>> $loggedContexts
             */
            public function __construct(
                private array &$loggedContexts,
            ) {
            }

            public function log($level, \Stringable|string $message, array $context = []): void
            {
                $this->loggedContexts[] = $context;
            }
        };

        return new VisitorRequestLimiter($extensionConfiguration, $this->storage, new HashService(), $logger, $scope, $defaultRequestsPerMinute, $defaultRequestsPerDay);
    }

    private function request(string $address): ServerRequest
    {
        return new ServerRequest('https://example.com/', 'GET', null, [], ['REMOTE_ADDR' => $address]);
    }
}
