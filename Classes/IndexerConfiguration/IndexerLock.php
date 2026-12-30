<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\IndexerConfiguration;

use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Tpwd\KeSearch\Service\IndexerStatusService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

/**
 * The lock ke_search holds while it indexes, so that no run starts with the
 * old configurations while they change.
 *
 * It is never committed: a run that starts waits until the change is written,
 * and a killed process leaves no lock behind. It is used past the Registry,
 * which does not see a lock another process took after its first read.
 *
 * @internal
 */
final readonly class IndexerLock
{
    private const ENTRY = [
        'entry_namespace' => IndexerStatusService::INDEXER_STATUS_REGISTRY_NAMESPACE,
        'entry_key' => IndexerStatusService::INDEXER_STATUS_REGISTRY_START_TIME_KEY,
    ];

    public function __construct(
        private ConnectionPool $connectionPool,
    ) {
    }

    public function isHeld(): bool
    {
        return $this->connectionPool->getConnectionForTable('sys_registry')->count('*', 'sys_registry', self::ENTRY) > 0;
    }

    /**
     * @param \Closure(): void $write
     * @return bool false while the indexer runs, without calling $write
     */
    public function runWhileIdle(\Closure $write): bool
    {
        return $this->connectionPool->getConnectionForTable('sys_registry')->transactional(
            static function (Connection $connection) use ($write): bool {
                try {
                    $connection->insert(
                        'sys_registry',
                        [...self::ENTRY, 'entry_value' => serialize(time())],
                        ['entry_value' => Connection::PARAM_LOB]
                    );
                } catch (UniqueConstraintViolationException) {
                    return false;
                }
                $write();
                $connection->delete('sys_registry', self::ENTRY);

                return true;
            }
        );
    }
}
