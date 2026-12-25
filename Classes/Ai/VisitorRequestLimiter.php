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
 */
final readonly class VisitorRequestLimiter
{
    private const DEFAULT_REQUESTS_PER_MINUTE = 20;
    private const DEFAULT_REQUESTS_PER_DAY = 5000;
    private const IPV4_MAPPED_PREFIX = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    public function __construct(
        private ExtensionConfiguration $extensionConfiguration,
        private StorageInterface $storage,
        private HashService $hashService,
        private LoggerInterface $logger,
    ) {
    }

    /**
     * Counts the request, so call it once per request to the provider.
     */
    public function accept(ServerRequestInterface $request): bool
    {
        $requestsPerMinute = $this->limit('visitorRequestsPerMinute', self::DEFAULT_REQUESTS_PER_MINUTE);
        $requestsPerDay = $this->limit('visitorRequestsPerDay', self::DEFAULT_REQUESTS_PER_DAY);
        if ($requestsPerMinute === 0 || $requestsPerDay === 0) {
            return false;
        }

        try {
            $address = $this->limiter('visitor-address', 'sliding_window', $requestsPerMinute, '1 minute', $this->addressKey($request));
            if (!$address->consume()->isAccepted()) {
                $this->logger->info('A visitor reached the limit of AI requests per minute.');
                return false;
            }

            $budget = $this->limiter('visitor-budget', 'fixed_window', $requestsPerDay, '1 day', 'all');
            if (!$budget->consume()->isAccepted()) {
                $this->logger->warning('The daily budget of AI requests for visitors is used up.');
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
