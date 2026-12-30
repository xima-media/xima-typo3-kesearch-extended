<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Xima\XimaTypo3KesearchExtended\Suggestion\VocabularyBuilder;

/**
 * @internal
 */
#[AsCommand(
    name: 'kesearch-extended:vocabulary',
    description: 'Rebuilds the vocabulary for spelling suggestions from the search index. Run it after ke_search:indexing.',
)]
final class BuildVocabularyCommand extends Command
{
    public function __construct(
        private readonly VocabularyBuilder $vocabularyBuilder,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $start = microtime(true);
        $result = $this->vocabularyBuilder->build();
        $output->writeln(sprintf(
            'Stored %d words from %d index records in %.1f seconds.',
            $result['words'],
            $result['records'],
            microtime(true) - $start,
        ));

        return Command::SUCCESS;
    }
}
