<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use TYPO3\CMS\Core\Site\SiteFinder;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationChecker;
use Xima\XimaTypo3KesearchExtended\Quality\ExpectationResult;

/**
 * @internal
 */
#[AsCommand(
    name: self::NAME,
    description: 'Checks whether searches still find the results the search expectations name.',
)]
final class CheckExpectationsCommand extends Command
{
    public const NAME = 'kesearch-extended:expectations';

    private const FORMATS = ['text', 'json'];

    public function __construct(
        private readonly ExpectationChecker $checker,
        private readonly SiteFinder $siteFinder,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('site', null, InputOption::VALUE_REQUIRED, 'Identifier of the site, all sites if empty')
            ->addOption('format', null, InputOption::VALUE_REQUIRED, 'One of ' . implode(', ', self::FORMATS), 'text');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $errorStyle = (new SymfonyStyle($input, $output))->getErrorStyle();
        $site = (string)$input->getOption('site');
        $format = (string)$input->getOption('format');
        if (!in_array($format, self::FORMATS, true)) {
            $errorStyle->error('--format needs one of ' . implode(', ', self::FORMATS) . '.');

            return Command::INVALID;
        }
        if ($site !== '' && !isset($this->siteFinder->getAllSites()[$site])) {
            $errorStyle->error('There is no site "' . $site . '".');

            return Command::INVALID;
        }

        $results = $this->checker->check($site);
        $failed = count(array_filter($results, static fn (ExpectationResult $result): bool => !$result->isMet()));
        if ($format === 'json') {
            $this->writeJson($output, $results, $failed);
        } else {
            $this->writeTable($output, $results, $failed);
        }

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * @param list<ExpectationResult> $results
     */
    private function writeJson(OutputInterface $output, array $results, int $failed): void
    {
        $output->writeln(json_encode([
            'total' => count($results),
            'failed' => $failed,
            'expectations' => array_map(static fn (ExpectationResult $result): array => [
                'uid' => $result->expectation->uid,
                'site' => $result->site,
                'language' => $result->language,
                'userGroups' => $result->expectation->userGroups,
                'phrase' => $result->expectation->phrase,
                'result' => $result->expectation->record,
                'absent' => $result->expectation->isAbsent,
                'within' => $result->expectation->isAbsent ? null : $result->expectation->maxPosition,
                'position' => $result->position,
                'met' => $result->isMet(),
                'error' => $result->error,
            ], $results),
        ], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), OutputInterface::OUTPUT_RAW);
    }

    /**
     * @param list<ExpectationResult> $results
     */
    private function writeTable(OutputInterface $output, array $results, int $failed): void
    {
        if ($results === []) {
            $output->writeln('There are no search expectations.');

            return;
        }
        $table = new Table($output);
        $table->setHeaders(['', 'Site', 'Language', 'Groups', 'Phrase', 'Result', 'Expected', 'Actual']);
        foreach ($results as $result) {
            $expectation = $result->expectation;
            $table->addRow([
                $result->isMet() ? '<info>OK</info>' : '<error>FAILED</error>',
                $result->site,
                $result->language,
                implode(', ', $expectation->userGroups),
                OutputFormatter::escape($expectation->phrase),
                OutputFormatter::escape($expectation->record),
                match (true) {
                    $expectation->isAbsent => 'not found',
                    $expectation->maxPosition === 1 => 'position 1',
                    default => 'position 1 to ' . $expectation->maxPosition,
                },
                match (true) {
                    $result->error !== '' => 'not checked',
                    $result->position === null => 'not found',
                    default => 'position ' . $result->position,
                },
            ]);
        }
        $table->render();
        foreach ($results as $result) {
            if ($result->error !== '') {
                $output->writeln('<error>Expectation ' . $result->expectation->uid . ': ' . OutputFormatter::escape($result->error) . '</error>');
            }
        }
        $output->writeln(sprintf('%d checked, %d failed.', count($results), $failed));
    }
}
