<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Index;

use Doctrine\DBAL\Driver;
use Doctrine\DBAL\Driver\Middleware\AbstractDriverMiddleware;
use Doctrine\DBAL\Platforms\AbstractMySQLPlatform;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\ServerVersionProvider;
use Doctrine\DBAL\Types\Types;
use TYPO3\CMS\Core\Database\Middleware\UsableForConnectionInterface;

/**
 * Doctrine knows no VECTOR type and throws when it reads a table with such a column,
 * which breaks the database analyser of the install tool for the whole installation.
 * The platform is only reachable while the driver creates it, hence a driver middleware.
 * Vectors are read and written as text in SQL, so BLOB is only what schema tools see.
 *
 * @internal
 */
final class VectorTypeDriverMiddleware implements UsableForConnectionInterface
{
    public function wrap(Driver $driver): Driver
    {
        return new class($driver) extends AbstractDriverMiddleware {
            public function getDatabasePlatform(ServerVersionProvider $versionProvider): AbstractPlatform
            {
                $platform = parent::getDatabasePlatform($versionProvider);
                if ($platform instanceof AbstractMySQLPlatform && !$platform->hasDoctrineTypeMappingFor('vector')) {
                    $platform->registerDoctrineTypeMapping('vector', Types::BLOB);
                }

                return $platform;
            }
        };
    }

    /**
     * @param array<string, mixed> $connectionParams
     */
    public function canBeUsedForConnection(string $identifier, array $connectionParams): bool
    {
        return str_contains((string)($connectionParams['driver'] ?? ''), 'mysql');
    }
}
