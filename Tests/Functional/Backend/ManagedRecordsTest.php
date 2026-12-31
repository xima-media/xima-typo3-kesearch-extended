<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Backend;

use PHPUnit\Framework\Attributes\Test;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Backend\RecordList\DatabaseRecordList;
use TYPO3\CMS\Backend\RecordList\Event\ModifyRecordListRecordActionsEvent;
use TYPO3\CMS\Backend\Routing\Route;
use TYPO3\CMS\Backend\Template\Components\ComponentGroup;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Domain\RecordFactory;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\IndexerConfiguration\IndexerDefinitions;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;

final class ManagedRecordsTest extends FunctionalTestCase
{
    use SiteTrait;

    private const FILE = 'typo3conf/sites/main/kesearch/search.yaml';

    private const CONFIGURATION = <<<'YAML'
        synonyms:
          laptop:
            terms: [laptop, notebook]
        filters:
          topic:
            title: 'Topic'
            options:
              news: { title: 'News' }
              events: { title: 'Events' }
        indexer_configurations:
          pages:
            title: 'Pages'
            type: page
            startingpoints_recursive: '@root'
            replaces: 5
        ranking:
          pages:
            '@root': 2.0
        YAML;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
        $this->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $user = $this->setUpBackendUser(1);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($user);

        $this->insert(SynonymRepository::TABLE, ['uid' => 90, 'pid' => 20, 'terms' => "bike\nbicycle"]);
        $this->insert(FilterRecords::OPTION_TABLE, ['uid' => 90, 'pid' => 20, 'title' => 'Manual', 'tag' => 'manual']);
        $this->insert(FilterRecords::TABLE, ['uid' => 90, 'pid' => 20, 'title' => 'By hand', 'rendertype' => 'select', 'options' => '90']);
        $this->insert(IndexerDefinitions::TABLE, ['uid' => 5, 'pid' => 20, 'title' => 'Old pages', 'type' => 'page', 'storagepid' => 20]);
        $this->insert(IndexerDefinitions::TABLE, ['uid' => 6, 'pid' => 20, 'title' => 'News', 'type' => 'news', 'storagepid' => 30]);

        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20]);
        $this->writeFile(self::CONFIGURATION);
        $this->sync();
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function badgesMarkTheRecordsOfTheFilesOnly(): void
    {
        foreach ([[SynonymRepository::TABLE, $this->managedUid(SynonymRepository::TABLE)], [FilterRecords::TABLE, $this->managedUid(FilterRecords::TABLE)], [FilterRecords::OPTION_TABLE, $this->managedUid(FilterRecords::OPTION_TABLE)], [IndexerDefinitions::TABLE, 5]] as [$table, $uid]) {
            $badge = $this->badge($table, $uid);
            self::assertStringContainsString('>Managed in file</span>', $badge, $table);
            self::assertStringContainsString('title="' . self::FILE . '"', $badge, $table);
        }
        foreach ([[SynonymRepository::TABLE, 90], [FilterRecords::TABLE, 90], [FilterRecords::OPTION_TABLE, 90], [IndexerDefinitions::TABLE, 6], ['pages', 1]] as [$table, $uid]) {
            self::assertSame('', $this->badge($table, $uid), $table . ':' . $uid);
        }
    }

    #[Test]
    public function badgeShowsRecordsThatDifferFromTheImport(): void
    {
        $synonym = $this->managedUid(SynonymRepository::TABLE);
        $filter = $this->managedUid(FilterRecords::TABLE);
        [$news, $events] = explode(',', $this->column(FilterRecords::TABLE, $filter, 'options'));

        // Options of categories and editors are not the files' business.
        $this->update(FilterRecords::TABLE, $filter, ['options' => $news . ',' . $events . ',90']);
        self::assertStringContainsString('Managed in file', $this->badge(FilterRecords::TABLE, $filter));
        $this->writeFile(self::CONFIGURATION . "\n");
        $this->sync();
        self::assertStringContainsString('Managed in file', $this->badge(FilterRecords::TABLE, $filter));

        $this->update(FilterRecords::TABLE, $filter, ['options' => $events . ',' . $news . ',90']);
        self::assertStringContainsString('Out of sync', $this->badge(FilterRecords::TABLE, $filter));
        $this->update(SynonymRepository::TABLE, $synonym, ['terms' => 'changed by a script']);
        self::assertStringContainsString('Out of sync', $this->badge(SynonymRepository::TABLE, $synonym));
        $this->update(IndexerDefinitions::TABLE, 5, ['hidden' => 0]);
        self::assertStringContainsString('Out of sync', $this->badge(IndexerDefinitions::TABLE, 5));

        $this->writeFile(self::CONFIGURATION . "\n\n");
        $this->sync();
        foreach ([[FilterRecords::TABLE, $filter], [SynonymRepository::TABLE, $synonym], [IndexerDefinitions::TABLE, 5]] as [$table, $uid]) {
            self::assertStringContainsString('Managed in file', $this->badge($table, $uid), $table);
        }
    }

    #[Test]
    public function badgeShowsRemovedAndDisabledDefinitions(): void
    {
        $synonym = $this->managedUid(SynonymRepository::TABLE);
        $filter = $this->managedUid(FilterRecords::TABLE);

        $this->writeFile("synonyms:\n  laptop: { disabled: true }\n");
        $this->sync();

        self::assertStringContainsString('File removed', $this->badge(FilterRecords::TABLE, $filter));
        self::assertStringContainsString('File removed', $this->badge(IndexerDefinitions::TABLE, 5));
        self::assertStringContainsString('Managed in file', $this->badge(SynonymRepository::TABLE, $synonym));
        $this->update(SynonymRepository::TABLE, $synonym, ['hidden' => 0]);
        self::assertStringContainsString('Out of sync', $this->badge(SynonymRepository::TABLE, $synonym));
        self::assertSame([], $this->readOnly($this->compile(FilterRecords::TABLE, $filter)));
    }

    #[Test]
    public function disabledDefinitionsLockOnlyTheirVisibilityField(): void
    {
        $synonym = $this->managedUid(SynonymRepository::TABLE);
        $this->writeFile("synonyms:\n  laptop: { disabled: true }\n");
        $this->sync();

        self::assertSame(['hidden'], $this->readOnly($this->compile(SynonymRepository::TABLE, $synonym)));
        self::assertStringContainsString('Managed in file', $this->badge(SynonymRepository::TABLE, $synonym));
    }

    #[Test]
    public function disabledIndexerDefinitionLocksOnlyItsVisibilityField(): void
    {
        $this->writeFile("indexer_configurations:\n  pages: { disabled: true }\n");
        $this->sync();

        self::assertSame(['hidden'], $this->readOnly($this->compile(IndexerDefinitions::TABLE, 5)));
        self::assertStringContainsString('Managed in file', $this->badge(IndexerDefinitions::TABLE, 5));
    }

    #[Test]
    public function unchangedImportsBackfillTheirManagedColumns(): void
    {
        $table = 'tx_ximatypo3kesearchextended_managed';
        $connection = $this->getConnectionPool()->getConnectionForTable($table);
        $connection->update($table, ['payload' => ''], ['tablename' => SynonymRepository::TABLE]);

        $this->sync();

        $uid = $this->managedUid(SynonymRepository::TABLE);
        self::assertStringContainsString('Managed in file', $this->badge(SynonymRepository::TABLE, $uid));
        self::assertContains('terms', $this->readOnly($this->compile(SynonymRepository::TABLE, $uid)));
    }

    #[Test]
    public function formLocksTheFieldsTheFileManages(): void
    {
        $synonym = $this->compile(SynonymRepository::TABLE, $this->managedUid(SynonymRepository::TABLE));
        self::assertEqualsCanonicalizing(['terms', 'mode', 'hidden'], array_intersect($this->readOnly($synonym), ['terms', 'mode', 'hidden', 'source_phrase']));
        self::assertStringContainsString('This record is managed in ' . self::FILE . '.', $this->renderForm($synonym));
        self::assertStringContainsString('overwrites changes', $this->renderForm($synonym));

        $filterUid = $this->managedUid(FilterRecords::TABLE);
        $filter = $this->readOnly($this->compile(FilterRecords::TABLE, $filterUid));
        self::assertContains('title', $filter);
        self::assertContains('rendertype', $filter);
        self::assertNotContains('options', $filter);
        self::assertContains('title', $this->readOnly($this->compile(FilterRecords::OPTION_TABLE, $this->managedUid(FilterRecords::OPTION_TABLE))));

        $indexer = $this->compile(IndexerDefinitions::TABLE, 5);
        self::assertSame(array_keys($indexer['processedTca']['columns']), $this->readOnly($indexer));
        self::assertStringContainsString('takes the place of this record', $this->renderForm($indexer));

        foreach ([[SynonymRepository::TABLE, 90], [FilterRecords::TABLE, 90], [FilterRecords::OPTION_TABLE, 90], [IndexerDefinitions::TABLE, 6]] as [$table, $uid]) {
            $form = $this->compile($table, $uid);
            self::assertSame([], $this->readOnly($form), $table);
            self::assertStringNotContainsString('is managed in', $this->renderForm($form), $table);
        }
    }

    #[Test]
    public function pageRankingShowsTheValueOfTheFile(): void
    {
        $this->update('pages', 1, [RankingField::FACTOR => '5.00']);
        $this->insert('pages', ['uid' => 2, 'pid' => 0, 'sys_language_uid' => 1, 'l10n_parent' => 1, 'title' => 'Start', 'doktype' => 1]);

        foreach ([1, 2] as $uid) {
            $form = $this->compile('pages', $uid);
            $config = $form['processedTca']['columns'][RankingField::FACTOR];
            self::assertSame('2.00', $form['databaseRow'][RankingField::FACTOR], 'page ' . $uid);
            self::assertTrue($config['config']['readOnly']);
            self::assertSame('Set in file: 2.00', $config['description']);
        }
        self::assertNotTrue($this->compile('pages', 30)['processedTca']['columns'][RankingField::FACTOR]['config']['readOnly'] ?? false);
    }

    private function badge(string $table, int $uid): string
    {
        $row = $this->row($table, $uid);
        $recordList = GeneralUtility::makeInstance(DatabaseRecordList::class);
        $dispatcher = $this->get(EventDispatcherInterface::class);
        // makeInstance() takes the constructor arguments of both supported TYPO3 versions.
        if (!class_exists(ComponentGroup::class)) {
            $event = $dispatcher->dispatch(GeneralUtility::makeInstance(ModifyRecordListRecordActionsEvent::class, [], $table, $row, $recordList));

            // @phpstan-ignore method.notFound
            return implode('', $event->getActions()['primary'] ?? []);
        }
        $primary = new ComponentGroup('primary');
        $dispatcher->dispatch(GeneralUtility::makeInstance(
            ModifyRecordListRecordActionsEvent::class,
            $primary,
            new ComponentGroup('secondary'),
            $this->get(RecordFactory::class)->createResolvedRecordFromDatabaseRow($table, $row),
            $recordList,
            $this->request(),
        ));
        return implode('', $primary->getItems());
    }

    /**
     * @return array<string, mixed>
     */
    private function compile(string $table, int $uid): array
    {
        $request = $this->request();
        $GLOBALS['TYPO3_REQUEST'] = $request;

        return $this->get(FormDataCompiler::class)->compile(
            ['request' => $request, 'tableName' => $table, 'vanillaUid' => $uid, 'command' => 'edit'],
            $this->get(TcaDatabaseRecord::class),
        );
    }

    /**
     * @param array<string, mixed> $form
     */
    private function renderForm(array $form): string
    {
        $form['renderType'] = (new Typo3Version())->getMajorVersion() < 14 ? 'outerWrapContainer' : 'formWrapContainer';

        return $this->get(NodeFactory::class)->create($form)->render()['html'];
    }

    /**
     * @param array<string, mixed> $form
     * @return list<string>
     */
    private function readOnly(array $form): array
    {
        return array_keys(array_filter($form['processedTca']['columns'], static fn (array $column): bool => (bool)($column['config']['readOnly'] ?? false)));
    }

    private function request(): ServerRequest
    {
        $request = (new ServerRequest('https://main.example.com/typo3/record/edit', 'GET', 'php://input', [], ['HTTP_HOST' => 'main.example.com', 'HTTPS' => 'on', 'SCRIPT_NAME' => '/typo3/index.php']))
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('route', new Route('/record/edit', ['packageName' => 'typo3/cms-backend']));

        return $request->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
    }

    private function writeFile(string $content): void
    {
        $directory = Environment::getConfigPath() . '/sites/main/kesearch';
        GeneralUtility::mkdir_deep($directory);
        file_put_contents($directory . '/search.yaml', $content);
        clearstatcache();
    }

    private function sync(): void
    {
        $tester = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        self::assertSame(0, $tester->execute([]), $tester->getDisplay());
    }

    private function managedUid(string $table): int
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('tx_ximatypo3kesearchextended_managed');

        return (int)$queryBuilder->select('record_uid')->from('tx_ximatypo3kesearchextended_managed')
            ->where($queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter($table)))
            ->orderBy('uid')->setMaxResults(1)->executeQuery()->fetchOne();
    }

    /**
     * @param array<string, int|string> $values
     */
    private function insert(string $table, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->insert($table, $values);
    }

    /**
     * @param array<string, int|string> $values
     */
    private function update(string $table, int $uid, array $values): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, $values, ['uid' => $uid]);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $table, int $uid): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        $row = $queryBuilder->select('*')->from($table)->where($queryBuilder->expr()->eq('uid', $uid))->executeQuery()->fetchAssociative();
        self::assertIsArray($row);

        return $row;
    }

    private function column(string $table, int $uid, string $column): string
    {
        return (string)$this->row($table, $uid)[$column];
    }
}
