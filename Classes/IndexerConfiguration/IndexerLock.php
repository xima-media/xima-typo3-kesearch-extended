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
 * It is written past the Registry: that one does not see a lock another process
 * took after its first read, and cannot take one only if it is free.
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

    /**
     * @return bool false while the indexer holds the lock
     */
    public function acquire(): bool
    {
        try {
            $this->connectionPool->getConnectionForTable('sys_registry')->insert(
                'sys_registry',
                [...self::ENTRY, 'entry_value' => serialize(time())],
                ['entry_value' => Connection::PARAM_LOB]
            );
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        return true;
    }

    public function release(): void
    {
        $this->connectionPool->getConnectionForTable('sys_registry')->delete('sys_registry', self::ENTRY);
    }
}
