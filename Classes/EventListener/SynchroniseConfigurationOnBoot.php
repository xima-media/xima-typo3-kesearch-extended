<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\EventListener;

use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Attribute\AsEventListener;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\Event\BootCompletedEvent;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationFiles;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationSynchronizer;

/**
 * Imports the configuration files when they changed or the caches were flushed,
 * so a deployment needs no extra step. Runs on every boot: without a change it
 * costs a stat per file and a cache read, and it never fails the request.
 *
 * @internal
 */
#[AsEventListener(identifier: 'ximaTypo3KesearchExtendedSynchroniseConfiguration')]
final readonly class SynchroniseConfigurationOnBoot
{
    private const CACHE_ENTRY = 'fingerprint';

    private const RETRY_AFTER_SECONDS = 300;

    /** The name of the sync command and every abbreviation the console accepts. */
    private const SYNC_COMMAND_PATTERN = '/^(k[\w-]*)?:(c\w*)?:(s\w*)?$/i';

    public function __construct(
        private ConfigurationFiles $files,
        private ConfigurationSynchronizer $synchronizer,
        private FrontendInterface $configurationCache,
        private LockFactory $lockFactory,
        private LoggerInterface $logger,
    ) {
    }

    public function __invoke(BootCompletedEvent $event): void
    {
        // The command applies the changes itself and reports them, or none with --dry-run.
        if (Environment::isCli() && preg_grep(self::SYNC_COMMAND_PATTERN, $_SERVER['argv'] ?? []) !== []) {
            return;
        }
        try {
            $this->synchronizeChangedFiles();
        } catch (\Throwable $exception) {
            $this->logger->error('The search configuration files were not imported: {message}', ['message' => $exception->getMessage()]);
        }
    }

    private function synchronizeChangedFiles(): void
    {
        $fingerprint = $this->files->getFingerprint();
        if ($this->configurationCache->get(self::CACHE_ENTRY) === $fingerprint) {
            return;
        }

        $capabilities = LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK;
        $locker = $this->lockFactory->createLocker(SynchroniseConfigurationCommand::LOCK, $capabilities);
        try {
            if (!$locker->acquire($capabilities)) {
                return;
            }
        } catch (LockAcquireWouldBlockException) {
            return;
        }

        try {
            // Stays for this time if the run fails or ends with a retryable error.
            $this->configurationCache->set(self::CACHE_ENTRY, $fingerprint, [], self::RETRY_AFTER_SECONDS);
            $retry = false;
            foreach ($this->synchronizer->synchronize() as $result) {
                foreach ($result->describeChanges() as $change) {
                    $this->logger->info('Search configuration of site {site}: {change}', ['site' => $result->site, 'change' => $change]);
                }
                foreach ($result->warnings as $warning) {
                    $this->logger->warning('Search configuration of site {site}: {warning}', ['site' => $result->site, 'warning' => $warning]);
                }
                foreach ($result->errors as $error) {
                    $this->logger->error('Search configuration of site {site} was not imported: {error}', ['site' => $result->site, 'error' => (string)$error]);
                    $retry = $retry || $error->retryable;
                }
            }
            if (!$retry) {
                $this->configurationCache->set(self::CACHE_ENTRY, $fingerprint, [], 0);
            }
        } finally {
            $locker->release();
        }
    }
}
