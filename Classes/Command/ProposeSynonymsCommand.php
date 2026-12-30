<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Locking\Exception\LockAcquireWouldBlockException;
use TYPO3\CMS\Core\Locking\LockFactory;
use TYPO3\CMS\Core\Locking\LockingStrategyInterface;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggesterInterface;
use Xima\XimaTypo3KesearchExtended\Synonym\ProposalRun;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymProposer;

/**
 * @internal
 */
#[AsCommand(
    name: 'kesearch-extended:synonyms',
    description: 'Lets AiM propose hidden synonym groups for frequent search phrases, for editors to review.',
)]
final class ProposeSynonymsCommand extends Command
{
    private const DEFAULT_LIMIT = 20;

    public function __construct(
        private readonly SynonymProposer $proposer,
        private readonly SynonymSuggesterInterface $synonymSuggester,
        private readonly SiteFinder $siteFinder,
        private readonly LockFactory $lockFactory,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('site', null, InputOption::VALUE_REQUIRED, 'Identifier of the site, all sites if empty');
        $this->addOption('language', null, InputOption::VALUE_REQUIRED, 'Language ID, all languages if empty');
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Maximum number of phrases sent to the provider per run', (string)self::DEFAULT_LIMIT);
        $this->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print the proposals, nothing is stored; the provider is still asked');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $unavailabilityReason = $this->synonymSuggester->findUnavailabilityReason();
        if ($unavailabilityReason !== null) {
            $io->error($unavailabilityReason);
            return Command::FAILURE;
        }

        $limit = (string)$input->getOption('limit');
        $languageId = (string)$input->getOption('language');
        if (!ctype_digit($limit) || (int)$limit === 0 || ($languageId !== '' && !ctype_digit($languageId))) {
            $io->error('--limit needs a positive number and --language a language ID.');
            return Command::INVALID;
        }

        $sites = $this->siteFinder->getAllSites();
        $identifier = (string)$input->getOption('site');
        if ($identifier !== '') {
            $sites = array_intersect_key($sites, [$identifier => true]);
        }
        $sites = array_filter($sites, fn (Site $site): bool => $this->proposer->findStartingPoints($site) !== []);
        if ($sites === []) {
            $io->error('No matching site has the setting kesearchExtended.autocomplete.startingPoints with pages of its own.');
            return Command::FAILURE;
        }

        $targets = [];
        foreach ($sites as $site) {
            foreach ($this->getLanguages($site, $languageId) as $language) {
                $targets[] = [$site, $language];
            }
        }
        if ($targets === []) {
            $io->error(sprintf('No matching site has an enabled language %s.', $languageId));
            return Command::FAILURE;
        }

        // Two runs at once would both propose the same phrases.
        $lock = $this->lockFactory->createLocker(self::class, LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        try {
            $lock->acquire(LockingStrategyInterface::LOCK_CAPABILITY_EXCLUSIVE | LockingStrategyInterface::LOCK_CAPABILITY_NOBLOCK);
        } catch (LockAcquireWouldBlockException) {
            $io->error('Another run is still proposing synonyms.');
            return Command::FAILURE;
        }

        $run = new ProposalRun((int)$limit, (bool)$input->getOption('dry-run'));
        try {
            Bootstrap::initializeBackendAuthentication();
            foreach ($targets as [$site, $language]) {
                $this->proposer->propose($site, $language, $run);
            }
        } finally {
            $lock->release();
        }

        // Search phrases can contain personal data, keep them out of scheduled logs.
        if ($run->dryRun || $io->isVerbose()) {
            foreach ($run->proposals as $proposal) {
                $io->writeln(sprintf(
                    'Page %d, language %d: %s → %s%s',
                    $proposal->pageId,
                    $proposal->languageId,
                    $proposal->phrase,
                    implode(', ', $proposal->synonyms),
                    $proposal->withoutResults ? ' (search without results)' : '',
                ));
            }
        }
        $io->writeln(sprintf(
            $run->dryRun
                ? 'Dry run: asked for %d phrases, %d proposals, nothing stored.'
                : 'Asked for %d phrases, created %d hidden synonym groups.',
            $run->requests,
            count($run->proposals),
        ));
        if ($run->errors === []) {
            return Command::SUCCESS;
        }

        foreach (array_unique($run->errors) as $error) {
            $io->writeln($error);
        }
        if ($run->isAborted()) {
            $io->error('Stopped after several failures in a row. Check the AI provider and run the command again.');
        }

        return Command::FAILURE;
    }

    /**
     * @return list<SiteLanguage>
     */
    private function getLanguages(Site $site, string $languageId): array
    {
        return array_values(array_filter(
            $site->getLanguages(),
            static fn (SiteLanguage $language): bool => $languageId === '' || $language->getLanguageId() === (int)$languageId,
        ));
    }
}
