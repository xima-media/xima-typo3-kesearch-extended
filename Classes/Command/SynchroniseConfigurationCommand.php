<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Locking\LockFactory;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ConfigurationSynchronizer;

/**
 * @internal
 */
#[AsCommand(
    name: self::NAME,
    description: 'Imports the search configuration from the YAML files of all sites.',
)]
final class SynchroniseConfigurationCommand extends Command
{
    public const NAME = 'kesearch-extended:config:sync';

    public const LOCK = 'kesearch_extended_configuration';

    public function __construct(
        private readonly ConfigurationSynchronizer $synchronizer,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would change.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool)$input->getOption('dry-run');
        $locker = $this->lockFactory->createLocker(self::LOCK);
        $locker->acquire();
        try {
            $results = $this->synchronizer->synchronize($dryRun);
        } finally {
            $locker->release();
        }

        $exitCode = Command::SUCCESS;
        $changed = false;
        $needsIndexing = false;
        foreach ($results as $result) {
            $needsIndexing = $needsIndexing || $result->needsIndexing();
            foreach ($result->describeChanges() as $change) {
                $output->writeln($result->site . ': ' . ($dryRun ? 'would be ' : '') . $change);
                $changed = true;
            }
            foreach ($result->warnings as $warning) {
                $output->writeln('<comment>' . $result->site . ': ' . $warning . '</comment>');
            }
            foreach ($result->errors as $error) {
                $output->writeln('<error>' . $result->site . ': ' . $error . '</error>');
                $exitCode = Command::FAILURE;
            }
        }
        if ($needsIndexing && !$dryRun) {
            $output->writeln('Changes reach the index with the next full indexing run.');
        }
        if (!$changed && $exitCode === Command::SUCCESS) {
            $output->writeln('Nothing to change.');
        }

        return $exitCode;
    }
}
