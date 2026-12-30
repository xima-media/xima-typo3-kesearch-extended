<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\RateLimiter\LimiterInterface;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\StorageInterface;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationExtensionNotConfiguredException;
use TYPO3\CMS\Core\Configuration\Exception\ExtensionConfigurationPathDoesNotExistException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\NormalizedParams;

/**
 * AiM limits and budgets belong to backend users, so visitors get their own: a limit
 * per address and a daily budget shared by all visitors, because the provider and its
 * costs are shared by all sites. Addresses are only stored as a keyed hash.
 *
 * Each scope has its own counters and settings `<scope>RequestsPerMinute` and
 * `<scope>RequestsPerDay`, because an answer costs far more than an embedding.
 *
 * @internal
 */
final readonly class VisitorRequestLimiter
{
    /**
     * Request attribute for searches run by the operator of the site. They count
     * against no visitor, but a limit of 0 still sends nothing to the provider.
     */
    public const UNCOUNTED = 'kesearch_extended.uncounted_ai_requests';

    private const IPV4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
        private StorageInterface $storage,
        private HashService $hashService,
        private LoggerInterface $logger,
        private string $scope = 'visitor',
        private int $defaultRequestsPerMinute = 20,
        private int $defaultRequestsPerDay = 5000,
    ) {
    }

    /**
     * Counts the request, so call it once per request to the provider.
     */
    public function accept(ServerRequestInterface $request): bool
    {
        $requestsPerMinute = $this->limit($this->scope . 'RequestsPerMinute', $this->defaultRequestsPerMinute);
        $requestsPerDay = $this->limit($this->scope . 'RequestsPerDay', $this->defaultRequestsPerDay);
        if ($requestsPerMinute === 0 || $requestsPerDay === 0) {
            return false;
        }
        if ($request->getAttribute(self::UNCOUNTED) === true) {
            return true;
        }

        try {
            $address = $this->limiter($this->scope . '-address', 'sliding_window', $requestsPerMinute, '1 minute', $this->addressKey($request));
            if (!$address->consume()->isAccepted()) {
                $this->logger->info('A visitor reached the limit of {scope} requests per minute.', ['scope' => $this->scope]);
                return false;
            }

            $budget = $this->limiter($this->scope . '-budget', 'fixed_window', $requestsPerDay, '1 day', 'all');
            if (!$budget->consume()->isAccepted()) {
                $this->logger->warning('The daily budget of {scope} requests for visitors is used up.', ['scope' => $this->scope]);
                return false;
            }
        } catch (\Throwable $exception) {
            // A rendered exception trace could carry the search word or the address.
            $this->logger->error(
                'The AI request limits for visitors could not be checked, the request is refused. {class} {code}',
                ['class' => $exception::class, 'code' => $exception->getCode()],
            );
            return false;
        }

        return true;
    }

    private function limiter(string $id, string $policy, int $limit, string $interval, string $key): LimiterInterface
    {
        $factory = new RateLimiterFactory(
            ['id' => EmbeddingConfiguration::EXTENSION_KEY . '-' . $id, 'policy' => $policy, 'limit' => $limit, 'interval' => $interval],
            $this->storage,
        );

        return $factory->create($key);
    }

    /**
     * One IPv6 connection usually owns a whole /64 network, so it counts as one address.
     * Dual-stack servers report IPv4 visitors as ::ffff:a.b.c.d, which are no such network.
     */
    private function addressKey(ServerRequestInterface $request): string
    {
        $normalizedParams = $request->getAttribute('normalizedParams') ?? NormalizedParams::createFromRequest($request);
        $address = $normalizedParams->getRemoteAddress();
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false) {
            $packedAddress = (string)inet_pton($address);
            $address = str_starts_with($packedAddress, self::IPV4_MAPPED_PREFIX)
                ? (string)inet_ntop(substr($packedAddress, 12))
                : (string)inet_ntop(substr($packedAddress, 0, 8) . str_repeat("\0", 8));
        }

        return $this->hashService->hmac($address, self::class);
    }

    private function limit(string $path, int $default): int
    {
        try {
            $value = $this->extensionConfiguration->get(EmbeddingConfiguration::EXTENSION_KEY, $path);
        } catch (ExtensionConfigurationExtensionNotConfiguredException|ExtensionConfigurationPathDoesNotExistException) {
            return $default;
        }

        return is_numeric($value) ? max(0, (int)$value) : $default;
    }
}
