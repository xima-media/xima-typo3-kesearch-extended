<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Locking\LockFactory;
use Xima\XimaTypo3KesearchExtended\Configuration\Export\ConfigurationExporter;

/**
 * @internal
 */
#[AsCommand(
    name: self::NAME,
    description: 'Writes the search records of a site that no YAML file owns yet into YAML files.',
)]
final class ExportConfigurationCommand extends Command
{
    public const NAME = 'kesearch-extended:config:export';

    public function __construct(
        private readonly ConfigurationExporter $exporter,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Identifier of the site.')
            ->addOption('type', null, InputOption::VALUE_REQUIRED, 'Only one of ' . implode(', ', ConfigurationExporter::TYPES) . '.')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Overwrite existing files.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $site = (string)$input->getOption('site');
        $type = (string)$input->getOption('type');
        if ($site === '' || ($type !== '' && !in_array($type, ConfigurationExporter::TYPES, true))) {
            $output->writeln('<error>Usage: ' . self::NAME . ' --site=ID [--type=' . implode('|', ConfigurationExporter::TYPES) . '] [--force]</error>');

            return Command::INVALID;
        }

        // No import may read the files while they are written and checked.
        $locker = $this->lockFactory->createLocker(SynchroniseConfigurationCommand::LOCK);
        $locker->acquire();
        try {
            $result = $this->exporter->export($site, $type === '' ? ConfigurationExporter::TYPES : [$type], (bool)$input->getOption('force'));
        } finally {
            $locker->release();
        }

        foreach ($result->warnings as $warning) {
            $output->writeln('<comment>' . $warning . '</comment>');
        }
        foreach ($result->errors as $error) {
            $output->writeln('<error>' . $error . '</error>');
        }
        if ($result->errors !== []) {
            return Command::FAILURE;
        }
        foreach ($result->files as $file) {
            $output->writeln('Wrote ' . $file);
        }
        $output->writeln($result->files === [] ? 'Nothing to export.' : 'Review the files, then import them with ' . SynchroniseConfigurationCommand::NAME . '.');

        return Command::SUCCESS;
    }
}
