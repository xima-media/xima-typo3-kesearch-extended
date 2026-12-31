<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\SynchroniseConfigurationCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\FilterRecords;
use Xima\XimaTypo3KesearchExtended\Configuration\Sync\ManagedRecordRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingDriverMiddleware;

final class FilterSyncTest extends FunctionalTestCase
{
    use SiteTrait;

    private const FILTERS = <<<'YAML'
        filters:
          content_type:
            title: 'Content type'
            rendertype: checkbox
            translations:
              de: { title: 'Inhaltstyp' }
              fr: { title: 'Type' }
            options:
              news:
                title: 'News'
                automated_tagging: ['@root', 30]
                translations:
                  de-DE: { title: 'Neuigkeiten' }
              events:
                title: 'Events'
        YAML;

    private const TOPIC = <<<'YAML'
        filters:
          topic:
            title: 'Topic'
            options:
              news: { title: 'News', translations: { de: { title: 'Neuigkeiten' } } }
              products: { title: 'Products' }
        YAML;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
        'DB' => [
            'globalDriverMiddlewares' => [
                'recording' => ['target' => RecordingDriverMiddleware::class],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/configuration.csv');
    }

    protected function tearDown(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
        $this->get(CacheManager::class)->flushCaches();
        parent::tearDown();
    }

    #[Test]
    public function filterWithOptionsAndTranslationsIsCreated(): void
    {
        $this->createSiteWithFile(self::FILTERS);

        $output = $this->sync();

        self::assertStringContainsString('created: filter content_type@0', $output);
        self::assertStringContainsString('created: option news@0', $output);
        self::assertStringContainsString('filters.content_type.translations: The site has no language "fr", skipped.', $output);
        self::assertStringContainsString('next full indexing run', $output);

        [$filter, $translation] = $this->filters();
        [$news, $newsDe, $events] = $this->options();
        self::assertEquals(
            ['pid' => 20, 'sys_language_uid' => 0, 'l10n_parent' => 0, 'title' => 'Content type', 'rendertype' => 'checkbox'],
            array_intersect_key($filter, ['pid' => 0, 'sys_language_uid' => 0, 'l10n_parent' => 0, 'title' => 0, 'rendertype' => 0])
        );
        self::assertSame($news['uid'] . ',' . $events['uid'], $filter['options']);
        self::assertSame([1, 1, 1], [$filter['shownumberofresults'], $filter['alphabeticalsorting'], $translation['sys_language_uid']]);
        self::assertSame([$filter['uid'], 'Inhaltstyp', 'checkbox', $this->translatedOptions($filter['options'])], [$translation['l10n_parent'], $translation['title'], $translation['rendertype'], $translation['options']]);

        self::assertSame(['news', 'news', '1,30', 256, 'news'], [$news['tag'], $news['slug'], $news['automated_tagging'], $news['sorting'], $newsDe['tag']]);
        self::assertSame([1, $news['uid'], 'Neuigkeiten', 'neuigkeiten', '1,30'], [$newsDe['sys_language_uid'], $newsDe['l10n_parent'], $newsDe['title'], $newsDe['slug'], $newsDe['automated_tagging']]);
        self::assertSame(['events', 512], [$events['slug'], $events['sorting']]);

        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function existingFilterIsAdoptedWithItsUidsAndSlugs(): void
    {
        $this->addOption(1, 'products', 'Products', slug: 'old-products');
        $this->addOption(2, 'news', 'Old news', slug: 'old-news');
        $this->addOption(3, 'news', 'Neuigkeiten', language: 1, parent: 2, slug: 'alt');
        $this->addFilter(7, 'Old topic', '1,2');
        $this->addFilter(8, 'Thema', '1,2', language: 1, parent: 7);
        $this->createSiteWithFile(self::TOPIC);

        $dryRun = $this->sync(['--dry-run' => true]);
        self::assertStringContainsString('would be adopted with changes: filter topic@0 (uid 7)', $dryRun);
        self::assertSame(['Old topic', 'Thema'], array_column($this->filters(), 'title'));
        self::assertSame([], $this->rows(ManagedRecordRepository::TRACKING_TABLE));

        $output = $this->sync();

        self::assertSame(1, substr_count($output, 'created'));
        self::assertStringContainsString('created: option products@1', $output);
        self::assertSame([7, 8], array_column($this->filters(), 'uid'));
        self::assertSame(['Topic', 'Thema'], array_column($this->filters(), 'title'), 'A translation the file lacks keeps its title.');
        self::assertSame(['2,1', '3,4'], array_column($this->filters(), 'options'));
        self::assertSame([1, 2, 3, 4], array_column($this->options(), 'uid'));
        self::assertSame(['old-products', 'old-news', 'alt', 'products'], array_column($this->options(), 'slug'));
        self::assertSame(['Products', 'News', 'Neuigkeiten', 'Products'], array_column($this->options(), 'title'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function optionsFollowTheFileAndKeepTheirSlugs(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, , $products] = array_column($this->options(), 'uid');

        $this->writeFile("filters:\n  topic:\n    title: 'Topic'\n    options:\n      events: { title: 'Events' }\n      news: { title: 'Latest news' }\n");
        $output = $this->sync();

        self::assertStringContainsString('created: option events@0', $output);
        self::assertStringContainsString('hidden, definition removed: option products@0', $output);
        self::assertStringContainsString('hidden, definition removed: option news@1', $output);
        $events = $this->options()[3]['uid'];
        self::assertSame($events . ',' . $news . ',' . $products, $this->filters()[0]['options']);
        self::assertSame(['news', 'neuigkeiten', 'products', 'events'], array_column($this->options(), 'slug'));
        self::assertSame(['Latest news', 'Neuigkeiten', 'Products', 'Events'], array_column($this->options(), 'title'));
        self::assertSame([0, 1, 1, 0], array_column($this->options(), 'hidden'));

        $this->writeFile(self::TOPIC);
        $this->sync();
        self::assertSame([0, 0, 0, 1], array_column($this->options(), 'hidden'));
        self::assertCount(4, $this->options());
    }

    #[Test]
    public function unmanagedOptionLinksOnTranslationsArePreserved(): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $this->addOption(90, 'syscat7', 'Category');
        [$filter, $translation] = $this->filters();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['options' => $filter['options'] . ',90'], ['uid' => $filter['uid']]);
        $connection->update(FilterRecords::TABLE, ['options' => $translation['options'] . ',90'], ['uid' => $translation['uid']]);
        $this->writeFile(self::FILTERS . "\n");

        $this->sync();

        self::assertStringEndsWith(',90', $this->filters()[1]['options']);
        self::assertStringEndsWith(',90', $this->filters()[0]['options']);

        $this->addOption(91, 'syscat7', 'Kategorie', language: 1, parent: 90);
        $this->writeFile(self::FILTERS . "\n\n");
        $this->sync();

        self::assertStringEndsWith(',91', $this->filters()[1]['options']);
        self::assertStringEndsWith(',90', $this->filters()[0]['options']);
    }

    #[Test]
    public function movingATranslationKeepsItsUnmanagedOptionLinks(): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $this->addOption(90, 'syscat7', 'Category');
        [$filter, $translation] = $this->filters();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(
            FilterRecords::TABLE,
            ['options' => $translation['options'] . ',90', 'pid' => 30],
            ['uid' => $translation['uid']]
        );
        $this->writeFile(self::FILTERS . "\n");

        $this->sync();

        self::assertSame($translation['options'] . ',90', $this->filters()[1]['options']);
    }

    #[Test]
    public function savingATranslatedFilterInTheBackendKeepsItsOptions(): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')->insert('be_users', ['uid' => 1, 'username' => 'admin', 'admin' => 1]);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($this->setUpBackendUser(1));
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $options = array_column($this->options(), null, 'uid');
        [$filter, $translation] = $this->filters();
        $translated = array_map(static fn (string $uid): array => $options[(int)$uid], explode(',', $translation['options']));
        self::assertSame(['Neuigkeiten', 'Events'], array_column($translated, 'title'));
        self::assertSame([1, 1], array_column($translated, 'sys_language_uid'));

        $this->addOption(90, 'syscat12', 'Category');
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['options' => $filter['options'] . ',90'], ['uid' => $filter['uid']]);
        $this->writeFile(self::FILTERS . "\n");
        $this->sync();
        [$filter, $translation] = $this->filters();
        self::assertStringNotContainsString('90', $translation['options']);
        self::assertStringEndsWith(',90', $filter['options']);

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start([FilterRecords::TABLE => [$filter['uid'] => ['options' => $filter['options']]]], []);
        $dataHandler->process_datamap();

        self::assertSame([], $dataHandler->errorLog);
        self::assertSame([0], array_values(array_unique(array_map(intval(...), array_column($this->options(), 'deleted')))));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function translationsOfOneFilterMayShareAnUntranslatedOption(): void
    {
        $languages = [
            ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
            ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/', 'fallbackType' => 'free'],
            ['languageId' => 2, 'title' => 'Français', 'locale' => 'fr_FR.UTF-8', 'base' => '/fr/', 'fallbackType' => 'free'],
        ];
        $this->createSiteWithFile(self::FILTERS, $languages);
        $this->sync();
        $this->addOption(90, 'syscat12', 'Category');
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        foreach ($this->filters() as $filter) {
            $connection->update(FilterRecords::TABLE, ['options' => $filter['options'] . ',90'], ['uid' => $filter['uid']]);
        }
        $this->writeFile(self::FILTERS . "\n");
        $this->sync();

        self::assertSame([true, true, true], array_map(static fn (string $list): bool => str_ends_with($list, ',90'), array_column($this->filters(), 'options')));
        $this->writeFile(self::FILTERS . "\n\n");
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function translatedOptionListedByAnotherFilterIsAnError(): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $newsTranslation = (string)$this->options()[1]['uid'];
        $this->addFilter(40, 'Manual', '');
        $this->addFilter(41, 'Sujet', $newsTranslation, language: 1, parent: 40);
        $this->writeFile(self::FILTERS . "\n");

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The option with uid ' . $newsTranslation . ' is also assigned to the filter with uid 41', $output);
    }

    #[Test]
    public function twoTranslationsGainingTheSameOptionAreAnError(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'products', 'Products');
        $this->addFilter(7, 'Topic', '1,2');
        $this->addFilter(8, 'Thema', '1,2', language: 1, parent: 7);
        $this->addFilter(9, 'Thema', '1,2', language: 1, parent: 7);
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The option news@1 would be assigned to the filters with uid 8 and 9', $output);
        self::assertSame(['1,2', '1,2', '1,2'], array_column($this->filters(), 'options'));
        self::assertCount(2, $this->options());
    }

    #[Test]
    public function onlyTheLanguagesOfAFilterAddOptionTranslations(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->addFilter(40, 'Manual', '');
        $this->addFilter(41, 'Sujet', '', language: 1, parent: 40);
        $this->sync();
        self::assertSame([0, 1, 0], array_column($this->options(), 'sys_language_uid'));

        $this->addFilter(90, 'Thema', '', language: 1, parent: (int)$this->filters()[2]['uid']);
        $this->writeFile(self::TOPIC . "\n");
        $this->sync();

        $filters = array_column($this->filters(), 'options', 'uid');
        self::assertSame($this->translatedOptions($filters[(int)$this->filters()[2]['uid']]), $filters[90]);
        self::assertSame('', $filters[41]);
    }

    #[Test]
    public function translatedManualOptionListedByAnotherFilterIsAnError(): void
    {
        $this->addOption(1, 'manual', 'Manual');
        $this->addOption(2, 'manual', 'Manuell', language: 1, parent: 1);
        $this->addFilter(7, 'Topic', '1');
        $this->addFilter(8, 'Thema', '', language: 1, parent: 7);
        $this->addFilter(40, 'Other', '');
        $this->addFilter(41, 'Andere', '2', language: 1, parent: 40);
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The option with uid 2 is also assigned to the filter with uid 41', $output);
    }

    #[Test]
    public function retiringFilterMustReleaseAManualTranslationBeforeAnotherFilterListsIt(): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $retiringTranslation = $this->filters()[1];
        $this->addOption(90, 'manual', 'Manual');
        $this->addOption(91, 'manual', 'Manuell', language: 1, parent: 90);
        $this->addFilter(70, 'Manual topic', '90');
        $this->addFilter(71, 'Manuelles Thema', '', language: 1, parent: 70);
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(
            FilterRecords::TABLE,
            ['options' => $retiringTranslation['options'] . ',91'],
            ['uid' => $retiringTranslation['uid']]
        );
        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 70", self::TOPIC));

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The option with uid 91 is also assigned to the filter with uid ' . $retiringTranslation['uid'], $output);
        self::assertSame('', array_column($this->filters(), 'options', 'uid')[71]);
        self::assertSame(0, array_column($this->options(), 'deleted', 'uid')[91]);
    }

    #[Test]
    public function movedTranslationOfAMovedFilterGetsItsOptionsBack(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $filter = (int)$this->filters()[0]['uid'];
        $this->addFilter(90, 'Thema', '', language: 1, parent: $filter, pid: 30);
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['pid' => 30], ['uid' => $filter]);
        $this->writeFile(self::TOPIC . "\n");

        $this->sync();

        $filters = array_column($this->filters(), null, 'uid');
        self::assertSame(20, $filters[90]['pid']);
        self::assertSame($this->translatedOptions($filters[$filter]['options']), $filters[90]['options']);
    }

    #[Test]
    public function removedFilterTranslationDoesNotCreateFallbackOptions(): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $content = str_replace('  topic:', '  content_type:', self::TOPIC);
        $this->writeFile($content . "\n      extra: { title: 'Extra' }\n");

        $this->sync();

        $extras = array_filter($this->options(), static fn (array $row): bool => $row['tag'] === 'extra');
        self::assertSame([0], array_column($extras, 'sys_language_uid'));
        self::assertSame(1, array_column($this->filters(), 'hidden', 'title')['Inhaltstyp']);
    }

    #[Test]
    public function editorsKeepTheTitleOfOptionTranslationsTheFileLacks(): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        [, , , $eventsTranslation] = $this->options();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)
            ->update(FilterRecords::OPTION_TABLE, ['title' => 'Termine'], ['uid' => $eventsTranslation['uid']]);
        $this->writeFile(self::FILTERS . "\n");

        $this->sync();

        self::assertSame('Termine', array_column($this->options(), 'title', 'uid')[$eventsTranslation['uid']]);
    }

    #[Test]
    public function manualChangesAreRepaired(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $news = $this->options()[0]['uid'];
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);

        $output = $this->sync();

        self::assertStringContainsString('repaired: option news@0', $output);
        self::assertStringContainsString('repaired: filter topic@0', $output);
        $options = array_column($this->options(), null, 'tag');
        $restored = $this->options()[2]['uid'];
        self::assertSame($restored . ',' . $options['products']['uid'], $this->filters()[0]['options']);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function generatedCategoryOptionsStayUntouched(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'products', 'Products');
        $this->addOption(3, 'syscat12', 'Category');
        $this->addFilter(7, 'Topic', '1,2,3');
        $this->createSiteWithFile(self::TOPIC);
        $before = $this->options()[2];

        $output = $this->sync();

        self::assertStringContainsString('adopted with changes: filter topic@0 (uid 7)', $output);
        self::assertStringNotContainsString('syscat', $output);
        self::assertSame('1,2,3', $this->filters()[0]['options']);
        self::assertSame($before, $this->options()[2]);

        // ke_search appends options for new categories.
        $this->addOption(9, 'syscat13', 'Another category');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => '1,2,3,9'], ['uid' => 7]);
        $this->writeFile(self::TOPIC . "\n");
        $this->sync();
        self::assertSame('1,2,3,9', $this->filters()[0]['options']);
    }

    #[Test]
    public function replacesTakesOverTheNamedFilter(): void
    {
        $this->addOption(1, 'news', 'News', slug: 'kept');
        $this->addOption(2, 'manual', 'Manual');
        $this->addFilter(7, 'Old', '1,2');
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        self::assertStringContainsString('adopted with changes: filter topic@0 (uid 7)', $this->sync());

        $options = array_column($this->options(), null, 'uid');
        $uidsByTag = array_column($this->options(), 'uid', 'tag');
        self::assertSame('1,' . $uidsByTag['products'] . ',2', $this->filters()[0]['options']);
        self::assertSame(['kept', 'Manual'], [$options[1]['slug'], $options[2]['title']]);
    }

    #[Test]
    public function replacesAddedLaterMovesTheDefinitionToTheNamedFilter(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addOption(20, 'news', 'News', slug: 'kept');
        $this->addFilter(7, 'Old', '20');

        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));
        $output = $this->sync();

        self::assertStringContainsString('hidden, replaced: filter topic@0', $output);
        $filters = array_column($this->filters(), null, 'uid');
        self::assertSame(['Topic', 0], [$filters[7]['title'], $filters[7]['hidden']]);
        self::assertSame(1, $this->filters()[0]['hidden']);
        self::assertStringStartsWith('20,', $filters[7]['options']);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function foreignUidProvider(): array
    {
        return [
            'filter of another folder' => [7],
            'translation' => [9],
            'uid of another table' => [33],
        ];
    }

    #[Test]
    #[DataProvider('foreignUidProvider')]
    public function replacesRejectsForeignRecords(int $uid): void
    {
        $this->addFilter(7, 'Other site', '', pid: 30);
        $this->addFilter(9, 'Translation', '', language: 1, parent: 7);
        $this->addOption(33, 'other', 'Option');
        $this->createSiteWithFile("filters:\n  topic:\n    title: 'Topic'\n    replaces: " . $uid . "\n");

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('filters.topic.replaces: There is no filter with uid ' . $uid, $output);
        self::assertSame(['Other site', 'Translation'], array_column($this->filters(), 'title'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidDefinitionProvider(): array
    {
        $option = static fn (string $tag): string => "filters:\n  a:\n    title: A\n    options:\n      " . $tag . ": { title: T }\n";

        return [
            'too short tag' => [$option('tv'), 'filters.a.options.tv: Not a valid tag, ke_search would use "tvAA".'],
            'tag with dash' => [$option('two-words'), 'would use "twowords"'],
            'category tag' => [$option('syscat5'), 'filters.a.options.syscat5: Tags starting with "syscat" belong to categories.'],
            'duplicate tag' => [$option('news') . "  b:\n    title: B\n    options:\n      News: { title: T }\n", 'filters.b.options.News: The tag is also used by filters.a.'],
            'controlled column' => [$option('news') . "    sorting: 1\n", 'filters.a.sorting: Unknown field.'],
            'controlled option column' => ["filters:\n  a:\n    title: A\n    options:\n      news: { title: T, slug: s }\n", 'filters.a.options.news.slug: Unknown field.'],
            'missing title' => ["filters:\n  a: {}\n", 'filters.a.title: Expected a text'],
            'render type' => ["filters:\n  a:\n    title: A\n    rendertype: radio\n", 'filters.a.rendertype: Expected one of select'],
            'switch' => ["filters:\n  a:\n    title: A\n    markAllCheckboxes: 1\n", 'filters.a.markAllCheckboxes: Expected true or false.'],
            'missing page' => ["filters:\n  a:\n    title: A\n    target_pid: 999\n", 'filters.a.target_pid: Page 999 does not exist.'],
            'translation field' => ["filters:\n  a:\n    title: A\n    translations:\n      de: { title: B, amount: 1 }\n", 'filters.a.translations.de.amount: Unknown field.'],
        ];
    }

    #[Test]
    #[DataProvider('invalidDefinitionProvider')]
    public function invalidDefinitionWritesNothing(string $content, string $expectedError): void
    {
        $this->createSiteWithFile($content);

        self::assertStringContainsString($expectedError, $this->sync(expectedExitCode: 1));
        self::assertSame([], $this->filters());
        self::assertSame([], $this->options());
    }

    #[Test]
    public function tagOfAnOptionOutsideTheAdoptedFilterFails(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addFilter(7, 'Elsewhere', '1');
        $this->createSiteWithFile(self::TOPIC);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid 1', $output);
        self::assertCount(1, $this->filters());
        self::assertCount(1, $this->options());
    }

    #[Test]
    public function twoFiltersWithTheSameOptionsFail(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'products', 'Products');
        $this->addFilter(7, 'One', '1,2');
        $this->addFilter(8, 'Two', '2,1');
        $this->createSiteWithFile(self::TOPIC);

        self::assertStringContainsString('choose one of the uids 7, 8 with "replaces"', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function filterWithoutOptionsIsOnlyAdoptedWithSameTitleAndType(): void
    {
        $this->addFilter(7, 'Something else', '', renderType: 'dateRange');
        $this->addFilter(8, 'Date', '', renderType: 'dateRange');
        $this->createSiteWithFile("filters:\n  date:\n    title: Date\n    rendertype: dateRange\n");

        self::assertStringContainsString('filter date@0 (uid 8)', $this->sync());
        self::assertSame(['Something else', 'Date'], array_column($this->filters(), 'title'));
    }

    #[Test]
    public function disabledAndRemovedFiltersAreHidden(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();

        $this->writeFile("filters:\n  topic:\n    disabled: true\n");
        self::assertStringContainsString('disabled: filter topic@0', $this->sync());
        self::assertSame([1], array_column($this->filters(), 'hidden'));
        self::assertSame([1, 1, 1], array_column($this->options(), 'hidden'));

        $this->writeFile(self::TOPIC);
        $this->sync();
        self::assertSame([0], array_column($this->filters(), 'hidden'));
        self::assertSame([0, 0, 0], array_column($this->options(), 'hidden'));
    }

    #[Test]
    public function renamedFilterAndMovedOptionKeepTheirUids(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();

        $this->writeFile(str_replace('  topic:', '  subject:', self::TOPIC));
        $this->sync();
        self::assertSame([1], array_column($this->filters(), 'uid'));
        self::assertSame(0, $this->filters()[0]['hidden']);

        $uids = array_column($this->options(), 'uid', 'slug');
        $this->writeFile("filters:\n  subject:\n    title: 'Topic'\n    options:\n      products: { title: 'Products' }\n  other:\n    title: 'Other'\n    options:\n      news: { title: 'News', translations: { de: { title: 'Neuigkeiten' } } }\n");
        $this->sync();

        self::assertSame($uids, array_column($this->options(), 'uid', 'slug'));
        self::assertSame([(string)$uids['products'], (string)$uids['news']], array_column($this->filters(), 'options'));
    }

    #[Test]
    public function replacesUnderANewKeyAdoptsTheOptionsOfTheNamedFilter(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addOption(20, 'news', 'News', slug: 'kept');
        $this->addFilter(7, 'Old', '20');

        $this->writeFile(str_replace(['  topic:', "    title: 'Topic'"], ['  subject:', "    title: 'Topic'\n    replaces: 7"], self::TOPIC));
        $output = $this->sync();

        self::assertStringContainsString('hidden, replaced: option news@0', $output);
        $options = array_column($this->options(), null, 'uid');
        $filters = array_column($this->filters(), null, 'uid');
        self::assertContains('20', explode(',', $filters[7]['options']));
        self::assertNotContains((string)array_key_first($options), explode(',', $filters[7]['options']));
        self::assertSame(['kept', 0], [$options[20]['slug'], $options[20]['hidden']]);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function replacesIsCheckedWhenTheOwnedFilterIsGone(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->delete(FilterRecords::TABLE, ['uid' => 1]);
        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 99", self::TOPIC));

        self::assertStringContainsString('There is no filter with uid 99', $this->sync(expectedExitCode: 1));
        self::assertSame([], $this->filters());
    }

    #[Test]
    public function tagAddedByHandAfterTheImportFails(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addOption(20, 'News', 'Duplicate');

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid 20', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function optionMovedByHandToAFilterForAllLanguagesIsAnError(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$filter] = $this->filters();
        [$news, , $products] = $this->options();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => (string)$products['uid']], ['uid' => $filter['uid']]);
        $this->addFilter(40, 'All', (string)$news['uid'], language: -1);

        self::assertStringContainsString('The option with uid ' . $news['uid'] . ' is also assigned to the filter with uid 40', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function optionListedByTheTranslationOfAnotherFilterIsAnError(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$filter] = $this->filters();
        [$news, , $products] = $this->options();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => (string)$products['uid']], ['uid' => $filter['uid']]);
        $this->addFilter(40, 'Other', '');
        $this->addFilter(41, 'Andere', (string)$news['uid'], language: 1, parent: 40);

        self::assertStringContainsString('The option with uid ' . $news['uid'] . ' is also assigned to the filter with uid 41', $this->sync(expectedExitCode: 1));
    }

    /**
     * Who maintains the filter, who maintains its translation that lists the option,
     * what happened to the filter, and whether the sync sets the options of the translation.
     *
     * @return array<string, array{string, string, string, bool}>
     */
    public static function translationAsSecondOwnerProvider(): array
    {
        return [
            'translation of this file' => ['file', 'file', 'exists', true],
            'translation of this file, filter hidden' => ['file', 'file', 'hidden', true],
            'translation of this file, filter deleted' => ['file', 'file', 'deleted', true],
            'manual translation of a filter of this file' => ['file', 'manual', 'exists', false],
            'manual translation of a filter of this file, filter hidden' => ['file', 'manual', 'hidden', false],
            'manual translation of a filter of this file, filter deleted' => ['file', 'manual', 'deleted', false],
            'translation of a manual filter, filter hidden' => ['manual', 'manual', 'hidden', false],
            'translation of a manual filter, filter deleted' => ['manual', 'manual', 'deleted', false],
            'translation of another site' => ['site', 'site', 'exists', false],
            'translation of another site, filter hidden' => ['site', 'site', 'hidden', false],
            'translation of another site, filter deleted' => ['site', 'site', 'deleted', false],
        ];
    }

    #[Test]
    #[DataProvider('translationAsSecondOwnerProvider')]
    public function translationListingAnOptionMustBeRewrittenByTheSync(string $filterOwner, string $translationOwner, string $filterState, bool $isRewritten): void
    {
        $content = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC);
        $this->createSiteWithFile($content);
        if ($filterOwner === 'site') {
            $this->createSite('other', 2, ['kesearchExtended.storagePid' => 30]);
            $this->writeFile("filters:\n  elsewhere:\n    title: 'Elsewhere'\n    translations: { de: { title: 'Anderswo' } }\n", 'other');
        }
        $this->sync();
        if ($filterOwner === 'manual') {
            $this->addFilter(40, 'Manual', '');
        }
        $filters = array_column($this->filters(), 'uid', 'title');
        $filterUid = $filters[['file' => 'Topic', 'manual' => 'Manual', 'site' => 'Elsewhere'][$filterOwner]];
        if ($translationOwner === 'manual') {
            $this->addFilter(41, 'Sujet', '', language: 1, parent: $filterUid);
            $translationUid = 41;
        } else {
            $translationUid = $filters[$filterOwner === 'file' ? 'Thema' : 'Anderswo'];
        }
        $news = (string)array_column($this->options(), 'uid', 'title')['News'];
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['options' => $news], ['uid' => $translationUid]);
        if ($filterState === 'hidden') {
            $connection->update(FilterRecords::TABLE, ['hidden' => 1], ['uid' => $filterUid]);
        } elseif ($filterState === 'deleted') {
            $connection->delete(FilterRecords::TABLE, ['uid' => $filterUid]);
        }
        $this->writeFile(str_replace("title: 'Topic'", "title: 'Subject'", $content));

        $output = $this->sync(expectedExitCode: $isRewritten ? 0 : 1);

        $filters = array_column($this->filters(), null, 'title');
        if (!$isRewritten) {
            self::assertStringContainsString('is also assigned to the filter with uid ', $output);
            self::assertArrayNotHasKey('Subject', $filters);

            return;
        }
        $translation = array_column($this->filters(), null, 'uid')[$translationUid];
        self::assertSame($this->translatedOptions($filters['Subject']['options']), $translation['options']);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    private function translatedOptions(string $options): string
    {
        $translations = array_column($this->options(), 'uid', 'l10n_parent');

        return implode(',', array_map(static fn (string $uid): int => $translations[(int)$uid], explode(',', $options)));
    }

    #[Test]
    public function optionsThatMovedLeaveTheTranslationOfADeletedFilter(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addFilter(41, 'Sujet', (string)$this->options()[0]['uid'], language: 1, parent: 1);
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->delete(FilterRecords::TABLE, ['uid' => 1]);
        $this->writeFile(str_replace('  topic:', '  subject:', self::TOPIC));

        $this->sync();

        self::assertSame('', array_column($this->filters(), 'options', 'uid')[41]);
    }

    #[Test]
    public function filterWithAnOptionOfAnotherFolderIsNotAdopted(): void
    {
        $this->addOption(1, 'news', 'News', pid: 30);
        $this->addOption(2, 'products', 'Products');
        $this->addFilter(7, 'Topic', '1,2');
        $this->createSiteWithFile(self::TOPIC);

        self::assertStringContainsString('filters.topic.options.products: The tag is already used', $this->sync(expectedExitCode: 1));
        self::assertCount(2, $this->options());
    }

    #[Test]
    public function optionsThatMovedLeaveTheReplacedFilter(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addOption(20, 'news', 'News');
        $this->addFilter(7, 'Old', '20');
        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        $this->sync();

        $products = array_column($this->options(), 'uid', 'tag')['products'];
        $filters = array_column($this->filters(), 'options', 'uid');
        self::assertNotContains((string)$products, explode(',', $filters[1]));
        self::assertContains((string)$products, explode(',', $filters[7]));
    }

    #[Test]
    public function aFilterCanBeReplacedTwice(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        foreach ([7 => 20, 8 => 30] as $filter => $option) {
            $this->addOption($option, 'news', 'News');
            $this->addFilter($filter, 'Old', (string)$option);
            $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: " . $filter, self::TOPIC));
            $this->sync();
        }

        self::assertSame('30', explode(',', array_column($this->filters(), 'options', 'uid')[8])[0]);
        self::assertStringContainsString('Nothing to change.', $this->sync());

        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['hidden' => 0], ['uid' => 20]);
        self::assertStringContainsString('already used by the option with uid 20', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function aReplacedFilterThatIsGoneIsAnError(): void
    {
        $this->addFilter(7, 'Old', '');
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));
        $this->sync();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->delete(FilterRecords::TABLE, ['uid' => 7]);

        self::assertStringContainsString('There is no filter with uid 7', $this->sync(expectedExitCode: 1));
        self::assertSame([], $this->filters());
    }

    #[Test]
    public function filterWithAFurtherOptionOfAnotherFolderIsNotAdopted(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'products', 'Products');
        $this->addOption(3, 'other', 'Other', pid: 30);
        $this->addFilter(7, 'Topic', '1,2,3');
        $this->createSiteWithFile(self::TOPIC);

        self::assertStringContainsString('which this filter does not adopt', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function optionsThatMovedLeaveADisabledFilter(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();

        $this->writeFile("filters:\n  topic:\n    disabled: true\n  other:\n    title: 'Other'\n    options:\n      news: { title: 'News' }\n");
        $this->sync();

        $uids = array_column($this->options(), 'uid', 'slug');
        $filters = array_column($this->filters(), 'options', 'title');
        self::assertSame((string)$uids['products'], $filters['Topic']);
        self::assertSame((string)$uids['news'], $filters['Other']);
    }

    #[Test]
    public function replacesRejectsAFilterWithTheSameTagInAnotherFolder(): void
    {
        $this->addOption(1, 'news', 'News', pid: 30);
        $this->addFilter(7, 'Old', '1');
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        self::assertStringContainsString('already used by the option with uid 1', $this->sync(expectedExitCode: 1));
        self::assertCount(1, $this->options());
    }

    #[Test]
    public function hiddenOptionAddedByHandFailsTheFirstImport(): void
    {
        $this->addOption(1, 'news', 'News');
        $this->addOption(2, 'products', 'Products');
        $this->addFilter(7, 'Topic', '1,2');
        $this->addOption(3, 'news', 'Forgotten');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['hidden' => 1], ['uid' => 3]);
        $this->createSiteWithFile(self::TOPIC);

        self::assertStringContainsString('already used by the option with uid 1, 3', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function foreignOptionOfAReplacedFilterCollidesWithATagAddedLater(): void
    {
        $this->addOption(1, 'events', 'Events', pid: 30);
        $this->addFilter(7, 'Old', '1');
        $content = str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC);
        $this->createSiteWithFile($content);
        $this->sync();

        $this->writeFile($content . "\n      events: { title: 'Events' }");

        self::assertStringContainsString('filters.topic.options.events: The tag is already used by the option with uid 1', $this->sync(expectedExitCode: 1));
    }

    #[Test]
    public function optionMovedByHandToAnotherFilterIsAnError(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $news = $this->options()[0]['uid'];
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => ''], ['uid' => 1]);
        $this->addFilter(9, 'By hand', (string)$news);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The option with uid ' . $news . ' is also assigned to the filter with uid 9', $output);
        self::assertSame('', $this->filters()[0]['options']);
    }

    #[Test]
    public function optionMovedByHandToAFilterOfAnotherSiteIsAnError(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->createSite('other', 2, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("filters:\n  elsewhere:\n    title: 'Elsewhere'\n", 'other');
        $this->sync();
        $news = $this->options()[0]['uid'];
        $filters = array_column($this->filters(), 'uid', 'title');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => (string)$news], ['uid' => $filters['Elsewhere']]);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The option with uid ' . $news . ' is also assigned to the filter with uid ' . $filters['Elsewhere'], $output);
    }

    #[Test]
    public function optionMovedByHandToAFilterThatIsReplacedLaterInTheFileIsTakenBack(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, , $products] = array_column($this->options(), 'uid');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => (string)$products], ['uid' => 1]);
        $this->addFilter(7, 'By hand', (string)$news);

        $this->writeFile(self::TOPIC . "\n  manual:\n    title: 'Manual'\n    replaces: 7\n");
        $this->sync();

        $filters = array_column($this->filters(), 'options', 'uid');
        self::assertSame($news . ',' . $products, $filters[1]);
        self::assertSame('', $filters[7]);
    }

    #[Test]
    public function replacesTargetIsNotTakenByAnEarlierDefinition(): void
    {
        $this->addFilter(7, 'Date', '', renderType: 'dateRange');
        $this->createSiteWithFile("filters:\n  first:\n    title: Date\n    rendertype: dateRange\n  second:\n    title: Date\n    rendertype: dateRange\n    replaces: 7\n");

        $output = $this->sync();

        self::assertStringContainsString('adopted with changes: filter second@0 (uid 7)', $output);
        self::assertStringContainsString('created: filter first@0', $output);
    }

    #[Test]
    public function translationsNoFileDefinesMoveToTheFolderOfTheirRecord(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addFilter(40, 'Sujet', '', language: 2, parent: 1, pid: 30);
        $this->addOption(41, 'news', 'Actualites', language: 2, parent: 1, pid: 30);

        $this->sync();

        self::assertSame(20, array_column($this->filters(), 'pid', 'uid')[40]);
        self::assertSame(20, array_column($this->options(), 'pid', 'uid')[41]);
    }

    #[Test]
    public function repairedTagOfATranslationNoFileDefinesNeedsIndexing(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addOption(41, 'stale', 'Actualites', language: 2, parent: 1);

        $output = $this->sync();

        self::assertSame('news', array_column($this->options(), 'tag', 'uid')[41]);
        self::assertStringContainsString('next full indexing run', $output);
    }

    #[Test]
    public function movedTranslationNoFileDefinesNeedsNoIndexing(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->addOption(41, 'news', 'Actualites', language: 2, parent: 1, pid: 30);

        $output = $this->sync();

        self::assertStringContainsString('updated translation', $output);
        self::assertStringNotContainsString('next full indexing run', $output);
    }

    #[Test]
    public function optionOfAnotherSiteWithTheSameTagInTheFolderIsAnError(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->createSite('other', 2, ['kesearchExtended.storagePid' => 30]);
        $this->writeFile("filters:\n  elsewhere:\n    title: 'Elsewhere'\n    options:\n      news: { title: 'News' }\n", 'other');
        $this->sync();
        [$ownNews, , $products, $otherNews] = array_column($this->options(), 'uid');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['pid' => 20], ['uid' => $otherNews]);
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => $otherNews . ',' . $products], ['uid' => 1]);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid ' . $otherNews, $output);
    }

    #[Test]
    public function dryRunOfASiteTakeoverIgnoresOptionsTheReleaseHides(): void
    {
        $this->createSite('before', 1, ['kesearchExtended.storagePid' => 20]);
        $this->writeFile(self::TOPIC, 'before');
        $this->sync();
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites/before', true);
        $this->get(CacheManager::class)->flushCaches();
        $this->addOption(20, 'news', 'News');
        $this->addOption(21, 'products', 'Products');
        $this->addFilter(7, 'Old', '20,21');
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        self::assertStringContainsString('would be adopted with changes: filter topic@0 (uid 7)', $this->sync(['--dry-run' => true]));
    }

    #[Test]
    public function optionForAllLanguagesWithATagOfTheFileIsAnError(): void
    {
        $this->addOption(1, 'news', 'News', language: -1);
        $this->addOption(2, 'products', 'Products');
        $this->addFilter(7, 'Topic', '1,2');
        $this->createSiteWithFile(self::TOPIC);

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid 1', $this->sync(expectedExitCode: 1));
        self::assertCount(2, $this->options());
    }

    #[Test]
    public function optionForAllLanguagesOutsideTheFilterIsAnError(): void
    {
        $this->addOption(1, 'news', 'News', language: -1);
        $this->createSiteWithFile(self::TOPIC);

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid 1', $this->sync(expectedExitCode: 1));
        self::assertCount(1, $this->options());
    }

    #[Test]
    public function tablesOnAnotherConnectionAreNotWritten(): void
    {
        $databaseConfiguration = $GLOBALS['TYPO3_CONF_VARS']['DB'];
        $GLOBALS['TYPO3_CONF_VARS']['DB']['Connections']['Filters'] = $databaseConfiguration['Connections']['Default'];
        $GLOBALS['TYPO3_CONF_VARS']['DB']['TableMapping'][FilterRecords::TABLE] = 'Filters';
        $this->createSiteWithFile(self::TOPIC);

        try {
            self::assertStringContainsString('is mapped to another database connection', $this->sync(['--dry-run' => true], 1));
            self::assertStringContainsString('is mapped to another database connection', $this->sync(expectedExitCode: 1));
            self::assertSame([], $this->options());
        } finally {
            $GLOBALS['TYPO3_CONF_VARS']['DB'] = $databaseConfiguration;
        }
    }

    #[Test]
    public function replacesAdoptsTheOwnOptionOfTheTargetIfTheTrackedOneIsGone(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->delete(FilterRecords::OPTION_TABLE, ['uid' => $this->options()[0]['uid']]);
        $this->addOption(20, 'news', 'News');
        $this->addFilter(7, 'Old', '20');
        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));

        $output = $this->sync();

        self::assertStringContainsString('option news@0 (uid 20)', $output);
        self::assertContains('20', explode(',', array_column($this->filters(), 'options', 'uid')[7]));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function optionThatReturnsAfterItsFilterWasReplacedAdoptsTheOneOfTheNewFilter(bool $isRemovedFromDatabase): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $news = $this->options()[0]['uid'];
        if ($isRemovedFromDatabase) {
            $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);
        }
        $this->addOption(20, 'news', 'News');
        $this->addFilter(7, 'Old', '20');
        $this->writeFile("filters:\n  topic:\n    title: 'Topic'\n    replaces: 7\n    options:\n      products: { title: 'Products' }\n");
        $this->sync();

        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", self::TOPIC));
        $output = $this->sync();

        self::assertStringContainsString('option news@0 (uid 20)', $output);
        self::assertContains('20', explode(',', array_column($this->filters(), 'options', 'uid')[7]));
        self::assertSame($isRemovedFromDatabase ? null : 1, array_column($this->options(), 'hidden', 'uid')[$news] ?? null);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @return iterable<string, array{array<string, int>}>
     */
    public static function replacedByHandProvider(): iterable
    {
        yield 'tracked option deleted' => [['deleted' => 1]];
        yield 'tracked option only removed from the filter' => [['deleted' => 0]];
    }

    /**
     * @param array<string, int> $state
     */
    #[Test]
    #[DataProvider('replacedByHandProvider')]
    public function optionReplacedByHandIsReportedAsDuplicate(array $state): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, , $products] = array_column($this->options(), 'uid');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, $state, ['uid' => $news]);
        $this->addOption(20, 'news', 'News');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => '20,' . $products], ['uid' => 1]);
        $tracking = $this->rows(ManagedRecordRepository::TRACKING_TABLE);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid 20', $output);
        self::assertSame($tracking, $this->rows(ManagedRecordRepository::TRACKING_TABLE));
        self::assertSame('20,' . $products, $this->filters()[0]['options']);
    }

    #[Test]
    public function optionReplacedByHandIsReportedForARowWithoutRecordedParent(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, , $products] = array_column($this->options(), 'uid');
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->update(ManagedRecordRepository::TRACKING_TABLE, ['parent_uid' => 0], ['record_uid' => $news]);
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);
        $this->addOption(20, 'news', 'News');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => '20,' . $products], ['uid' => 1]);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('already used by the option with uid 20', $output);
    }

    #[Test]
    public function optionMovedByHandAndReplacedIsReportedAsDuplicate(): void
    {
        $this->createSiteWithFile(self::TOPIC . "\n  other:\n    title: 'Other'\n");
        $this->sync();
        [$news, , $products] = array_column($this->options(), 'uid');
        $this->addOption(30, 'news', 'By hand');
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['options' => (string)$news], ['title' => 'Other']);
        $connection->update(FilterRecords::TABLE, ['options' => '30,' . $products], ['title' => 'Topic']);
        $tracking = $this->rows(ManagedRecordRepository::TRACKING_TABLE);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('filters.topic.options.news: The tag is already used by the option with uid 30', $output);
        self::assertSame($tracking, $this->rows(ManagedRecordRepository::TRACKING_TABLE));
    }

    #[Test]
    public function optionMovedByTheFileGivesWayToTheOwnOptionOfTheFilter(): void
    {
        $content = self::TOPIC . "\n  other:\n    title: 'Other'\n";
        $this->createSiteWithFile($content);
        $this->sync();
        $this->addOption(30, 'news', 'By hand');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => '30'], ['title' => 'Other']);

        $this->writeFile("filters:\n  topic:\n    title: 'Topic'\n    options:\n      products: { title: 'Products' }\n  other:\n    title: 'Other'\n    options:\n      news: { title: 'News' }\n");
        $output = $this->sync();

        self::assertStringContainsString('option news@0 (uid 30)', $output);
        self::assertSame('30', array_column($this->filters(), 'options', 'title')['Other']);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function replacedTranslationProvider(): iterable
    {
        yield 'filter' => [FilterRecords::TABLE];
        yield 'option' => [FilterRecords::OPTION_TABLE];
    }

    #[Test]
    #[DataProvider('replacedTranslationProvider')]
    public function translationReplacedByHandIsNotRestored(string $table): void
    {
        $this->createSiteWithFile(self::FILTERS);
        $this->sync();
        $translation = array_column($this->rows($table), null, 'sys_language_uid')[1];
        $connection = $this->getConnectionPool()->getConnectionForTable($table);
        $connection->update($table, ['deleted' => 1], ['uid' => $translation['uid']]);
        $table === FilterRecords::TABLE
            ? $this->addFilter(40, 'By hand', '', language: 1, parent: $translation['l10n_parent'])
            : $this->addOption(40, $translation['tag'], 'By hand', language: 1, parent: $translation['l10n_parent']);

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation['uid'], $output);
        self::assertSame(1, array_column($this->rows($table), 'deleted', 'uid')[$translation['uid']]);
    }

    /**
     * @return iterable<string, array{string, bool, string}>
     */
    public static function returningTranslationProvider(): iterable
    {
        yield 'filter, marked as deleted' => [FilterRecords::TABLE, false, 'topic'];
        yield 'filter, removed from the database' => [FilterRecords::TABLE, true, 'topic'];
        yield 'filter with another key in between, marked as deleted' => [FilterRecords::TABLE, false, 'subject'];
        yield 'filter with another key in between, removed from the database' => [FilterRecords::TABLE, true, 'subject'];
        yield 'option, marked as deleted' => [FilterRecords::OPTION_TABLE, false, 'topic'];
        yield 'option, removed from the database' => [FilterRecords::OPTION_TABLE, true, 'topic'];
    }

    #[Test]
    #[DataProvider('returningTranslationProvider')]
    public function returningTranslationDoesNotOverwriteTheOneCreatedByHand(string $table, bool $isRemovedFromDatabase, string $filterKeyInBetween): void
    {
        [$content, $withoutTranslation] = $table === FilterRecords::TABLE
            ? [str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC), self::TOPIC]
            : [self::TOPIC, str_replace(", translations: { de: { title: 'Neuigkeiten' } }", '', self::TOPIC)];
        $this->createSiteWithFile($content);
        $this->sync();
        $translation = array_column($this->rows($table), null, 'sys_language_uid')[1];
        $this->writeFile(str_replace('  topic:', '  ' . $filterKeyInBetween . ':', $withoutTranslation));
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable($table);
        $isRemovedFromDatabase
            ? $connection->delete($table, ['uid' => $translation['uid']])
            : $connection->update($table, ['deleted' => 1], ['uid' => $translation['uid']]);
        $table === FilterRecords::TABLE
            ? $this->addFilter(40, 'By hand', '', language: 1, parent: $translation['l10n_parent'])
            : $this->addOption(40, $translation['tag'], 'By hand', language: 1, parent: $translation['l10n_parent']);
        $rows = $this->rows($table);

        $this->writeFile($content);
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation['uid'], $output);
        self::assertSame($rows, $this->rows($table));

        $connection->update($table, ['deleted' => 1], ['uid' => 40]);
        $this->sync();

        $active = array_filter($this->rows($table), static fn (array $row): bool => $row['sys_language_uid'] === 1 && $row['l10n_parent'] === $translation['l10n_parent'] && !$row['deleted'] && !$row['hidden']);
        self::assertSame([$translation['title']], array_column($active, 'title'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @return iterable<string, array{string, bool, bool}>
     */
    public static function translationReturningAfterARenamedFilterProvider(): iterable
    {
        yield 'new key, marked as deleted' => ['subject', false, false];
        yield 'new key, one created by hand in between' => ['subject', false, true];
        yield 'new key, removed from the database' => ['subject', true, false];
        yield 'old key, marked as deleted' => ['topic', false, false];
        yield 'old key, removed from the database' => ['topic', true, false];
    }

    #[Test]
    #[DataProvider('translationReturningAfterARenamedFilterProvider')]
    public function translationReturningAfterItsFilterWasRenamedIsRestored(string $key, bool $isRemovedFromDatabase, bool $isReplacedByHand): void
    {
        $translated = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC);
        $this->createSiteWithFile($translated);
        $this->sync();
        [$filter, $translation] = array_column($this->filters(), 'uid');
        $trackingRows = array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'uid');
        $this->writeFile(str_replace('  topic:', '  subject:', self::TOPIC));
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $isRemovedFromDatabase
            ? $connection->delete(FilterRecords::TABLE, ['uid' => $translation])
            : $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => $translation]);
        $this->writeFile(str_replace('  topic:', '  ' . $key . ':', $translated));
        if ($isReplacedByHand) {
            $this->addFilter(40, 'By hand', '', language: 1, parent: $filter);
            $this->sync(expectedExitCode: 1);
            $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => 40]);
        }

        $this->sync();

        $active = array_filter($this->filters(), static fn (array $row): bool => $row['sys_language_uid'] === 1 && !$row['deleted'] && !$row['hidden']);
        self::assertSame(['Thema'], array_column($active, 'title'));
        self::assertSame([$filter], array_column($active, 'l10n_parent'));
        if (!$isRemovedFromDatabase) {
            self::assertSame([$translation], array_column($active, 'uid'));
        }
        $tracking = $this->rows(ManagedRecordRepository::TRACKING_TABLE);
        self::assertSame($trackingRows, array_column($tracking, 'uid'));
        self::assertContains([$key . '@1', array_column($active, 'uid')[0]], array_map(static fn (array $row): array => [$row['identity'], $row['record_uid']], $tracking));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    /**
     * @param array<string, int> $reuse
     */
    #[Test]
    #[TestWith(['subject', ['l10n_parent' => 7, 'deleted' => 1]])]
    #[TestWith(['subject', ['sys_language_uid' => 2, 'deleted' => 1]])]
    #[TestWith(['topic', ['l10n_parent' => 7, 'deleted' => 1]])]
    #[TestWith(['topic', ['sys_language_uid' => 2, 'deleted' => 1]])]
    #[TestWith(['topic', ['sys_language_uid' => 2, 'hidden' => 0]])]
    public function retiredTranslationAnEditorReusedStaysAsItIs(string $key, array $reuse): void
    {
        $translated = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC);
        $this->createSiteWithFile($translated);
        $this->sync();
        $translation = array_column($this->filters(), 'uid', 'title')['Thema'];
        $this->writeFile(str_replace('  topic:', '  ' . $key . ':', self::TOPIC));
        $this->sync();
        $this->addFilter(7, 'Other', '');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['title' => 'By hand', ...$reuse], ['uid' => $translation]);
        // Options of the file must not stay in the translation of another filter.
        $columns = ['title', 'deleted', 'hidden', 'l10n_parent', 'sys_language_uid', ...(isset($reuse['l10n_parent']) ? [] : ['options'])];
        $identify = fn (): array => array_intersect_key(array_column($this->filters(), null, 'uid')[$translation], array_flip($columns));
        $reused = $identify();

        $this->writeFile(str_replace('  topic:', '  ' . $key . ':', $translated));
        $this->sync();

        self::assertSame($reused, $identify());
        self::assertContains('Thema', array_column($this->filters(), 'title'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function retiredTranslationAnEditorReusedIsNotHiddenWithADisabledFilter(): void
    {
        $translated = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC);
        $this->createSiteWithFile($translated);
        $this->sync();
        $translation = array_column($this->filters(), 'uid', 'title')['Thema'];
        $this->writeFile(self::TOPIC);
        $this->sync();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['title' => 'By hand', 'sys_language_uid' => 2, 'hidden' => 0], ['uid' => $translation]);

        foreach (["filters:\n  topic:\n    disabled: true\n", $translated] as $content) {
            $this->writeFile($content);
            $this->sync();

            $reused = array_column($this->filters(), null, 'uid')[$translation];
            self::assertSame(['By hand', 2, 0], [$reused['title'], $reused['sys_language_uid'], $reused['hidden']]);
        }
    }

    #[Test]
    #[TestWith(['subject', false])]
    #[TestWith(['topic', false])]
    #[TestWith(['topic', true])]
    public function retiredTranslationReusedForTheLanguageOfADeletedOneIsReported(string $key, bool $isOldLanguageBack): void
    {
        $translated = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' }, fr: { title: 'Sujet' } }", self::TOPIC);
        $this->createSiteWithFile($translated, [
            ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
            ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/'],
            ['languageId' => 2, 'title' => 'Français', 'locale' => 'fr_FR.UTF-8', 'base' => '/fr/'],
        ]);
        $this->sync();
        $uids = array_column($this->filters(), 'uid', 'title');
        $this->writeFile(self::TOPIC);
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => $uids['Thema']]);
        $connection->update(FilterRecords::TABLE, ['title' => 'By hand', 'sys_language_uid' => 1, 'hidden' => 0], ['uid' => $uids['Sujet']]);
        $filters = $this->filters();

        $returning = $isOldLanguageBack ? $translated : str_replace(", fr: { title: 'Sujet' }", '', $translated);
        $this->writeFile(str_replace('  topic:', '  ' . $key . ':', $returning));
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid ' . $uids['Sujet'] . ' took the place of the deleted uid ' . $uids['Thema'], $output);
        self::assertSame($filters, $this->filters());
    }

    #[Test]
    public function retiredTranslationAnEditorReusedIsTakenOverForItsNewLanguage(): void
    {
        $this->createSiteWithFile($this->translatedTopic("de: { title: 'Thema' }"), [
            ['languageId' => 0, 'title' => 'English', 'locale' => 'en_US.UTF-8', 'base' => '/'],
            ['languageId' => 1, 'title' => 'Deutsch', 'locale' => 'de_DE.UTF-8', 'base' => '/de/'],
            ['languageId' => 2, 'title' => 'Français', 'locale' => 'fr_FR.UTF-8', 'base' => '/fr/'],
        ]);
        $translation = $this->retireTranslationOfTopic();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['title' => 'By hand', 'sys_language_uid' => 2, 'hidden' => 0], ['uid' => $translation]);
        $filters = $this->filters();

        $this->writeFile($this->translatedTopic("fr: { title: 'Sujet' }"));

        self::assertStringContainsString('would be adopted with changes: filter topic@2 (uid ' . $translation . ')', $this->sync(['--dry-run' => true]));
        self::assertSame($filters, $this->filters());
        self::assertStringContainsString('adopted with changes: filter topic@2 (uid ' . $translation . ')', $this->sync());
        self::assertSame('Sujet', array_column($this->filters(), 'title', 'uid')[$translation]);
        self::assertCount(count($filters), $this->filters());
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    #[TestWith([false])]
    #[TestWith([true])]
    public function deletedSuccessorIsRestoredInPlaceOfATranslationRemovedFromTheDatabase(bool $isManagedAgain): void
    {
        $translated = $this->translatedTopic("de: { title: 'Thema' }");
        $this->createSiteWithFile($translated);
        $translation = $this->retireTranslationOfTopic();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $connection->update(FilterRecords::TABLE, ['sys_language_uid' => 2], ['uid' => $translation]);
        $this->writeFile(str_replace('  topic:', '  subject:', $translated));
        $this->sync();
        $successor = array_column($this->filters(), 'uid', 'sys_language_uid')[1];
        if ($isManagedAgain) {
            $this->writeFile(str_replace('  topic:', '  subject:', self::TOPIC));
            $this->sync();
        }
        $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => $successor]);
        if ($isManagedAgain) {
            $connection->update(FilterRecords::TABLE, ['sys_language_uid' => 1], ['uid' => $translation]);
            $this->writeFile($translated);
            $this->sync();
        }
        $connection->delete(FilterRecords::TABLE, ['uid' => $translation]);

        $this->writeFile($translated);
        $output = $this->sync();

        $translations = array_filter($this->filters(), static fn (array $row): bool => $row['sys_language_uid'] > 0);
        self::assertSame([[$successor, 'Thema', 0, 0]], array_values(array_map(static fn (array $row): array => [$row['uid'], $row['title'], $row['hidden'], $row['deleted']], $translations)));
        self::assertStringNotContainsString('(uid ' . $translation . ')', $output);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    #[TestWith(['subject'])]
    #[TestWith(['topic'])]
    public function deletedTranslationAnEditorReusedIsNoPredecessorOfTheOneCreatedByHand(string $key): void
    {
        $translated = $this->translatedTopic("de: { title: 'Thema' }");
        $this->createSiteWithFile($translated);
        $translation = $this->retireTranslationOfTopic();
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['title' => 'Reused', 'sys_language_uid' => 2, 'deleted' => 1], ['uid' => $translation]);
        $this->addFilter(40, 'By hand', '', language: 1, parent: (int)$this->filters()[0]['uid']);

        $this->writeFile(str_replace('  topic:', '  ' . $key . ':', $translated));

        self::assertStringContainsString('adopted with changes: filter ' . $key . '@1 (uid 40)', $this->sync());
        $reused = array_column($this->filters(), null, 'uid')[$translation];
        self::assertSame(['Reused', 2, 1], [$reused['title'], $reused['sys_language_uid'], $reused['deleted']]);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    private function translatedTopic(string $translations): string
    {
        return str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { " . $translations . ' }', self::TOPIC);
    }

    private function retireTranslationOfTopic(): int
    {
        $this->sync();
        $this->writeFile(self::TOPIC);
        $this->sync();

        return (int)array_column($this->filters(), 'uid', 'sys_language_uid')[1];
    }

    #[Test]
    public function translationDeletedByHandIsRestoredWhenOnlyTheKeyOfItsFilterChanges(): void
    {
        $translated = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC);
        $this->createSiteWithFile($translated);
        $this->sync();
        $filters = array_column($this->filters(), 'title', 'uid');
        $trackingRows = array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'uid');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['deleted' => 1], ['title' => 'Thema']);

        $this->writeFile(str_replace('  topic:', '  subject:', $translated));
        $this->sync();

        self::assertSame($filters, array_column(array_filter($this->filters(), static fn (array $row): bool => !$row['deleted'] && !$row['hidden']), 'title', 'uid'));
        self::assertSame($trackingRows, array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'uid'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function returningTranslationRemovedFromTheDatabaseIsCreatedWithoutASecondTrackingRow(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $translation = $this->options()[1]['uid'];
        $identities = array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'identity');
        $this->writeFile(str_replace(", translations: { de: { title: 'Neuigkeiten' } }", '', self::TOPIC));
        self::assertStringContainsString('hidden, definition removed: option news@1', $this->sync());
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->delete(FilterRecords::OPTION_TABLE, ['uid' => $translation]);

        $this->writeFile(self::TOPIC);
        $this->sync();

        self::assertContains('Neuigkeiten', array_column($this->options(), 'title'));
        self::assertSame($identities, array_column($this->rows(ManagedRecordRepository::TRACKING_TABLE), 'identity'));
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function returningTranslationIsComparedWithTheRetiredOneOfTheSameOption(bool $isRemovedFromDatabase): void
    {
        $withoutTranslation = str_replace(", translations: { de: { title: 'Neuigkeiten' } }", '', self::TOPIC);
        $replaces = static fn (string $content): string => str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 7", $content);
        $capitalised = static fn (string $content): string => str_replace('      news:', '      News:', $content);
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $this->writeFile($withoutTranslation);
        $this->sync();
        $this->addOption(20, 'News', 'News');
        $this->addFilter(7, 'Old', '20');
        $this->writeFile($replaces($capitalised(self::TOPIC)));
        $this->sync();
        $translation = array_column($this->options(), 'uid', 'l10n_parent')[20];
        $this->writeFile($replaces($capitalised($withoutTranslation)));
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE);
        $isRemovedFromDatabase
            ? $connection->delete(FilterRecords::OPTION_TABLE, ['uid' => $translation])
            : $connection->update(FilterRecords::OPTION_TABLE, ['deleted' => 1], ['uid' => $translation]);
        $this->addOption(40, 'News', 'By hand', language: 1, parent: 20);
        $options = $this->options();

        $this->writeFile($replaces(self::TOPIC));
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation, $output);
        self::assertSame($options, $this->options());

        $connection->update(FilterRecords::OPTION_TABLE, ['deleted' => 1], ['uid' => 40]);
        $this->sync();
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    #[TestWith([true, false])]
    #[TestWith([false, false])]
    #[TestWith([true, true])]
    #[TestWith([false, true])]
    public function translationCreatedByHandIsReportedWhenTheFileReturnsToItsFilter(bool $isRemovedFromDatabase, bool $isRetiredBefore): void
    {
        $translated = str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC);
        $replaces = static fn (int $uid): string => str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: " . $uid, $translated);
        $this->createSiteWithFile($translated);
        $this->sync();
        $translation = array_column($this->filters(), 'uid', 'l10n_parent')[1];
        if ($isRetiredBefore) {
            $this->writeFile(self::TOPIC);
            $this->sync();
        }
        $this->addFilter(7, 'Other', '');
        $this->writeFile($replaces(7));
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $isRemovedFromDatabase
            ? $connection->delete(FilterRecords::TABLE, ['uid' => $translation])
            : $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => $translation]);
        $this->addFilter(40, 'By hand', '', language: 1, parent: 1);
        $filters = $this->filters();

        $this->writeFile($replaces(1));
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation, $output);
        self::assertSame($filters, $this->filters());

        $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => 40]);
        $this->sync();
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function translationReplacedByHandIsReportedWhenItsOptionWasRemovedToo(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, $translation] = array_column($this->options(), 'uid');
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE);
        $connection->update(FilterRecords::OPTION_TABLE, ['deleted' => 1], ['uid' => $translation]);
        $this->addOption(40, 'news', 'By hand', language: 1, parent: $news);
        $connection->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);
        $options = $this->options();

        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation, $output);
        self::assertSame($options, $this->options());
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function returningTranslationIsReportedWhenItsOptionWasRemovedToo(bool $isRemovedFromDatabase): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, $translation] = array_column($this->options(), 'uid');
        $this->writeFile(str_replace(", translations: { de: { title: 'Neuigkeiten' } }", '', self::TOPIC));
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE);
        $isRemovedFromDatabase
            ? $connection->delete(FilterRecords::OPTION_TABLE, ['uid' => $translation])
            : $connection->update(FilterRecords::OPTION_TABLE, ['deleted' => 1], ['uid' => $translation]);
        $this->addOption(40, 'news', 'By hand', language: 1, parent: $news);
        $connection->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);

        $this->writeFile(self::TOPIC);
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation, $output);
    }

    #[Test]
    #[TestWith([true])]
    #[TestWith([false])]
    public function returningTranslationIsReportedWhenItsRenamedFilterWasRemovedToo(bool $isRemovedFromDatabase): void
    {
        $this->createSiteWithFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", self::TOPIC));
        $this->sync();
        [$filter, $translation] = array_column($this->filters(), 'uid');
        $renamed = str_replace('  topic:', '  subject:', self::TOPIC);
        $this->writeFile($renamed);
        $this->sync();
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE);
        $isRemovedFromDatabase
            ? $connection->delete(FilterRecords::TABLE, ['uid' => $translation])
            : $connection->update(FilterRecords::TABLE, ['deleted' => 1], ['uid' => $translation]);
        $this->addFilter(40, 'By hand', '', language: 1, parent: $filter);
        $connection->delete(FilterRecords::TABLE, ['uid' => $filter]);

        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    translations: { de: { title: 'Thema' } }", $renamed));
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('The translation with uid 40 took the place of the deleted uid ' . $translation, $output);
    }

    #[Test]
    public function optionReplacedByHandIsReportedWhenOnlyTheKeyOfItsFilterChanges(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        [$news, , $products] = array_column($this->options(), 'uid');
        $this->addOption(30, 'news', 'By hand');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->update(FilterRecords::TABLE, ['options' => '30,' . $products], ['title' => 'Topic']);
        $tracking = $this->rows(ManagedRecordRepository::TRACKING_TABLE);

        $this->writeFile(str_replace('  topic:', '  subject:', self::TOPIC));
        $output = $this->sync(expectedExitCode: 1);

        self::assertStringContainsString('filters.subject.options.news: The tag is already used by the option with uid 30', $output);
        self::assertSame($tracking, $this->rows(ManagedRecordRepository::TRACKING_TABLE));
    }

    #[Test]
    public function optionMovedByTheFileKeepsItsUidWhenTheCaseOfItsTagChanges(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $uids = array_column($this->options(), 'uid');

        $this->writeFile("filters:\n  topic:\n    title: 'Topic'\n    options:\n      products: { title: 'Products' }\n  other:\n    title: 'Other'\n    options:\n      News: { title: 'News', translations: { de: { title: 'Neuigkeiten' } } }\n");
        $this->sync();

        self::assertSame($uids, array_column($this->options(), 'uid'));
        self::assertSame(['News', 'News', 'products'], array_column($this->options(), 'tag'));
        self::assertSame((string)$uids[0], array_column($this->filters(), 'options', 'title')['Other']);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function caseChangeKeepsTheManagedOptionRatherThanARetiredOneOfTheSameSpelling(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $news = $this->options()[0]['uid'];
        $this->addOption(20, 'News', 'Retired');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['hidden' => 1], ['uid' => 20]);
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->insert(
            ManagedRecordRepository::TRACKING_TABLE,
            ['site' => 'main', 'tablename' => FilterRecords::OPTION_TABLE, 'record_uid' => 20, 'identity' => 'News@0', 'source_file' => '']
        );

        $this->writeFile(str_replace('      news:', '      News:', self::TOPIC));
        $this->sync();

        $options = array_column($this->options(), null, 'uid');
        self::assertSame(['News', 0], [$options[$news]['tag'], $options[$news]['hidden']]);
        self::assertSame(1, $options[20]['hidden']);
    }

    #[Test]
    public function returningOptionTakesTheRetiredRecordOfItsOwnSpelling(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        $this->sync();
        $news = $this->options()[0]['uid'];
        $this->writeFile(str_replace('      news:', '      events:', self::TOPIC));
        $this->sync();
        $this->addOption(20, 'News', 'Retired');
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['hidden' => 1], ['uid' => 20]);
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->insert(
            ManagedRecordRepository::TRACKING_TABLE,
            ['site' => 'main', 'tablename' => FilterRecords::OPTION_TABLE, 'record_uid' => 20, 'identity' => 'News@0', 'source_file' => '']
        );

        $this->writeFile(self::TOPIC);
        $this->sync();

        $options = array_column($this->options(), null, 'uid');
        self::assertSame(['news', 0], [$options[$news]['tag'], $options[$news]['hidden']]);
        self::assertSame(1, $options[20]['hidden']);
    }

    #[Test]
    #[TestWith(['news'])]
    #[TestWith(['News'])]
    public function translationOfARetiredOptionStaysWithIt(string $tag): void
    {
        $this->createSiteWithFile(str_replace(", translations: { de: { title: 'Neuigkeiten' } }", '', self::TOPIC));
        $this->sync();
        $news = $this->options()[0]['uid'];
        $this->addOption(20, 'News', 'Retired');
        $this->addOption(21, 'News', 'Retired translation', language: 1, parent: 20);
        $this->addOption(30, 'news', 'By hand', language: 1, parent: $news);
        foreach ([20 => 'News@0', 21 => 'News@1'] as $uid => $identity) {
            $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['hidden' => 1], ['uid' => $uid]);
            $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->insert(
                ManagedRecordRepository::TRACKING_TABLE,
                ['site' => 'main', 'tablename' => FilterRecords::OPTION_TABLE, 'record_uid' => $uid, 'identity' => $identity, 'source_file' => '']
            );
        }

        $this->writeFile(str_replace('      news:', '      ' . $tag . ':', self::TOPIC));
        $this->sync();

        $options = array_column($this->options(), null, 'uid');
        self::assertSame([20, 1], [$options[21]['l10n_parent'], $options[21]['hidden']]);
        self::assertSame([$news, 'Neuigkeiten'], [$options[30]['l10n_parent'], $options[30]['title']]);
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function translationOfARetiredOptionStaysWithItWhenTheOptionIsRecreated(): void
    {
        $this->createSiteWithFile(str_replace(", translations: { de: { title: 'Neuigkeiten' } }", '', self::TOPIC));
        $this->sync();
        $news = $this->options()[0]['uid'];
        $this->addOption(21, 'News', 'Retired translation', language: 1, parent: 20);
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE);
        $connection->update(FilterRecords::OPTION_TABLE, ['hidden' => 1], ['uid' => 21]);
        $connection->delete(FilterRecords::OPTION_TABLE, ['uid' => $news]);
        $this->getConnectionPool()->getConnectionForTable(ManagedRecordRepository::TRACKING_TABLE)->insert(
            ManagedRecordRepository::TRACKING_TABLE,
            ['site' => 'main', 'tablename' => FilterRecords::OPTION_TABLE, 'record_uid' => 21, 'identity' => 'News@1', 'source_file' => '']
        );

        $this->writeFile(self::TOPIC);
        $this->sync();

        $options = array_column($this->options(), null, 'uid');
        self::assertSame([20, 1], [$options[21]['l10n_parent'], $options[21]['hidden']]);
        self::assertContains('Neuigkeiten', array_column($options, 'title'));
        self::assertStringContainsString('Nothing to change.', $this->sync());
    }

    #[Test]
    public function optionsAreReadLessOftenThanOncePerDefinedOption(): void
    {
        $count = 10;
        $content = "filters:\n  topic:\n    title: 'Topic'\n    options:\n";
        for ($i = 1; $i <= $count; ++$i) {
            $this->addOption($i, 'tag' . $i, 'Tag ' . $i);
            $this->addOption(100 + $i, 'tag' . $i, 'Tag ' . $i, pid: 30);
            $content .= '      tag' . $i . ": { title: 'Tag " . $i . "' }\n";
        }
        $this->addFilter(7, 'Topic', implode(',', range(1, $count)));
        $this->createSiteWithFile($content);

        self::assertStringContainsString('adopted', $this->sync());
        self::assertLessThan($count, $this->countOptionListReads(), 'Adopting the options.');

        self::assertStringContainsString('Nothing to change.', $this->sync());
        self::assertLessThan($count, $this->countOptionListReads(), 'Checking the options of the file.');

        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->update(FilterRecords::OPTION_TABLE, ['pid' => 20], ['pid' => 30]);
        $this->addFilter(8, 'Other', implode(',', range(101, 100 + $count)));
        $this->writeFile(str_replace("    title: 'Topic'", "    title: 'Topic'\n    replaces: 8", $content));

        self::assertStringContainsString('hidden, replaced: option tag1@0 (uid 1)', $this->sync());
        self::assertLessThan($count, $this->countOptionListReads(), 'Moving to the options of another filter.');
    }

    #[Test]
    public function optionsOfEveryFilterAreReadOnceForTheAdoption(): void
    {
        $count = 10;
        $content = "filters:\n";
        for ($i = 1; $i <= $count; ++$i) {
            $this->addOption($i, 'tag' . $i, 'Tag ' . $i);
            $this->addOption(100 + $i, 'syscat' . $i, 'Category ' . $i);
            $this->addFilter($i, 'Filter ' . $i, $i . ',' . (100 + $i));
            $content .= '  filter' . $i . ":\n    title: 'Filter " . $i . "'\n    options:\n      tag" . $i . ": { title: 'Tag " . $i . "' }\n";
        }
        $this->createSiteWithFile($content);

        self::assertStringContainsString('filter filter10@0 (uid 10)', $this->sync());
        // The folder is read for the default language and for all languages.
        self::assertLessThanOrEqual($count + 2, $this->countOptionListReads());
        self::assertSame('10,110', array_column($this->filters(), 'options', 'uid')[10]);
    }

    #[Test]
    #[TestWith(['utf8mb4_bin'])]
    #[TestWith(['utf8mb4_turkish_ci'])]
    public function tagsAreComparedWithoutCaseInEveryCollation(string $collation): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE);
        $originalCollation = $connection->fetchOne('SELECT collation_name FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?', [FilterRecords::OPTION_TABLE, 'tag']);
        self::assertIsString($originalCollation);
        $setCollation = static fn (string $collation): int|string => $connection->executeStatement('ALTER TABLE ' . FilterRecords::OPTION_TABLE . ' MODIFY tag TINYTEXT COLLATE ' . $collation);
        $setCollation($collation);
        try {
            $this->addOption(1, 'INFO', 'Info');
            $this->addFilter(7, 'Topic', '1');
            $this->createSiteWithFile("filters:\n  topic:\n    title: 'Topic'\n    options:\n      info: { title: 'Info' }\n");

            self::assertStringContainsString('option info@0 (uid 1)', $this->sync());
            self::assertSame(['info'], array_column($this->options(), 'tag'));

            $this->addOption(20, 'INFO', 'Duplicate');
            self::assertStringContainsString('The tag is already used by the option with uid 20', $this->sync(expectedExitCode: 1));
        } finally {
            $setCollation($originalCollation);
        }
    }

    #[Test]
    public function everySynchronisationOfAProcessSeesTheCurrentOptions(): void
    {
        $this->createSiteWithFile(self::TOPIC);
        self::assertStringContainsString('would be created: option news@0', $this->sync(['--dry-run' => true]));

        $this->addOption(20, 'news', 'Added after the dry run');
        self::assertStringContainsString('already used by the option with uid 20', $this->sync(['--dry-run' => true], 1));
        self::assertStringContainsString('already used by the option with uid 20', $this->sync(expectedExitCode: 1));

        $connection = $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE);
        $connection->delete(FilterRecords::OPTION_TABLE, ['uid' => 20]);
        self::assertStringContainsString('created: option news@0', $this->sync());

        $this->addOption(30, 'news', 'Added after the import');
        self::assertStringContainsString('already used by the option with uid 30', $this->sync(expectedExitCode: 1));
    }

    /**
     * @return int how often the last synchronisation read all options of a folder or filter, without the reference index
     */
    private function countOptionListReads(): int
    {
        $reads = preg_grep('/^SELECT \* FROM `' . FilterRecords::OPTION_TABLE . '` WHERE .*(`pid` = |`uid` IN )/', RecordingDriverMiddleware::$statements);
        self::assertNotEmpty($reads);

        return count($reads);
    }

    /**
     * @param list<array<string, mixed>> $languages
     */
    private function createSiteWithFile(string $content, array $languages = []): void
    {
        $this->createSite('main', 1, ['kesearchExtended.storagePid' => 20], [], $languages);
        $this->writeFile($content);
    }

    private function writeFile(string $content, string $site = 'main'): void
    {
        $directory = Environment::getConfigPath() . '/sites/' . $site . '/kesearch';
        GeneralUtility::mkdir_deep($directory);
        file_put_contents($directory . '/search.yaml', $content);
        clearstatcache();
    }

    /**
     * @param array<string, bool> $options
     */
    private function sync(array $options = [], int $expectedExitCode = 0): string
    {
        RecordingDriverMiddleware::$statements = [];
        $tester = new CommandTester($this->get(SynchroniseConfigurationCommand::class));
        $exitCode = $tester->execute($options);
        self::assertSame($expectedExitCode, $exitCode, $tester->getDisplay());

        return $tester->getDisplay();
    }

    private function addFilter(int $uid, string $title, string $options, int $language = 0, int $parent = 0, int $pid = 20, string $renderType = 'select'): void
    {
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::TABLE)->insert(FilterRecords::TABLE, [
            'uid' => $uid,
            'pid' => $pid,
            'title' => $title,
            'options' => $options,
            'sys_language_uid' => $language,
            'l10n_parent' => $parent,
            'rendertype' => $renderType,
        ]);
    }

    private function addOption(int $uid, string $tag, string $title, int $language = 0, int $parent = 0, string $slug = '', int $pid = 20): void
    {
        $this->getConnectionPool()->getConnectionForTable(FilterRecords::OPTION_TABLE)->insert(FilterRecords::OPTION_TABLE, [
            'uid' => $uid,
            'pid' => $pid,
            'title' => $title,
            'tag' => $tag,
            'slug' => $slug,
            'sys_language_uid' => $language,
            'l10n_parent' => $parent,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filters(): array
    {
        return $this->rows(FilterRecords::TABLE);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function options(): array
    {
        return $this->rows(FilterRecords::OPTION_TABLE);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(string $table): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder->select('*')->from($table)->orderBy('uid')->executeQuery()->fetchAllAssociative();
    }
}
