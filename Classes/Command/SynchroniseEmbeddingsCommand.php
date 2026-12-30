<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchemaException;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSynchronizer;

/**
 * @internal
 */
#[AsCommand(
    name: 'kesearch-extended:embeddings',
    description: 'Calculates embeddings for new and changed records of the search index. Run it after ke_search:indexing.',
)]
final class SynchroniseEmbeddingsCommand extends Command
{
    private const LISTED_FAILURES = 10;

    public function __construct(
        private readonly EmbeddingSynchronizer $synchronizer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('all', null, InputOption::VALUE_NONE, 'Also calculate embeddings of unchanged records');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $start = microtime(true);
        try {
            $result = $this->synchronizer->synchronise((bool)$input->getOption('all'));
        } catch (EmbeddingFailedException|EmbeddingSchemaException $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }

        $io->writeln(sprintf(
            'Embedded %d records in %d chunks, %d unchanged, %d removed, %d failed, in %.1f seconds.',
            $result->embedded,
            $result->chunks,
            $result->unchanged,
            $result->removed,
            count($result->failures),
            microtime(true) - $start,
        ));
        if ($result->failures === []) {
            return Command::SUCCESS;
        }

        foreach (array_slice($result->failures, 0, self::LISTED_FAILURES, true) as $uid => $message) {
            $io->writeln(sprintf('Index record %d: %s', $uid, $message));
        }
        if ($result->aborted) {
            $io->error('Stopped after several failures in a row. Check the AI provider and run the command again.');
        }

        return Command::FAILURE;
    }
}
