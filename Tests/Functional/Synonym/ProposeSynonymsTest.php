<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Synonym;

use B13\Aim\Ai;
use B13\Aim\Governance\PrivacyLevel;
use B13\Aim\Registry\AiProviderRegistry;
use B13\Aim\Request\ConversationRequest;
use B13\Aim\Request\Message\UserMessage;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Command\ProposeSynonymsCommand;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Query\IndexSearch;
use Xima\XimaTypo3KesearchExtended\Ranking\RankingField;
use Xima\XimaTypo3KesearchExtended\Statistics\ZeroResultPhraseRepository;
use Xima\XimaTypo3KesearchExtended\Suggestion\Vocabulary;
use Xima\XimaTypo3KesearchExtended\Synonym\SynonymRepository;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingConversationProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Query\SearchIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Statistics\SearchStatisticsTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Suggestion\RestrictedContentTrait;
use Xima\XimaTypo3KesearchExtended\WordParts\WordParts;

/**
 * The fixture has three phrases the autocomplete could suggest for language 0:
 * "notebook bag", "notebook fair" and "notebook guide".
 */
#[RequiresMethod(Ai::class, 'embed')]
final class ProposeSynonymsTest extends FunctionalTestCase
{
    use RestrictedContentTrait;
    use SearchIndexTrait;
    use SearchStatisticsTrait;
    use SiteTrait;

    private const FREQUENT_PHRASES = ['notebook bag', 'notebook fair', 'notebook guide'];

    protected array $coreExtensionsToLoad = [
        'typo3/cms-backend',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => ['synonymProvider' => 'fake:demo-model'],
        ],
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    private RecordingConversationProvider $provider;

    protected function setUp(): void
    {
        parent::setUp();
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
        $this->provider = new RecordingConversationProvider();
        $this->provider->streaming = false;
        $this->provider->chunks = ['[]'];
        $this->get(AiProviderRegistry::class)->addProvider($this->provider->manifest('fake'));
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'fake',
            'title' => 'fake',
            'model' => 'demo-model',
            'default' => 1,
        ]);
        $this->removeSites();
        $this->createSite('proposals', 1, [FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20']);
    }

    #[Test]
    public function onlyTheFrequentPublicPhrasesGoToTheProvider(): void
    {
        $this->propose(['--language' => '0']);

        self::assertSame(['notebook bag', 'notebook fair', 'notebook guide'], $this->askedPhrases());
        $request = $this->provider->requests[0];
        self::assertTrue($request->disableAutomaticSystemPrompt);
        self::assertSame(PrivacyLevel::Reduced, $request->privacyLevelOverride);
        self::assertCount(1, $request->messages);
        self::assertStringContainsString('"en"', $request->systemPrompt);
    }

    #[Test]
    public function phrasesFoundOnlyInFoldersWithRestrictedContentStayAway(): void
    {
        $this->includeRestrictedContent();

        $this->propose(['--language' => '0']);

        self::assertSame([], $this->askedPhrases());
    }

    #[Test]
    public function restrictedContentIncludedDuringTheRunCountsFromTheNextPhrase(): void
    {
        $this->provider->whileAnswering = function (): void {
            $this->provider->whileAnswering = null;
            $this->includeRestrictedContent();
        };

        $this->propose(['--language' => '0']);

        self::assertSame(['notebook bag'], $this->askedPhrases());
    }

    #[Test]
    public function blockedPhrasesStayAway(): void
    {
        $this->removeSites();
        $this->createSite('blocked', 1, [
            FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20',
            FeatureSettings::AUTOCOMPLETE_PHRASES_BLOCKLIST => ['bag'],
        ]);

        $this->propose(['--site' => 'blocked', '--language' => '0']);

        self::assertSame(['notebook fair', 'notebook guide'], $this->askedPhrases());
    }

    #[Test]
    public function proposalsAreHiddenGroupsWithTheirOrigin(): void
    {
        $this->provider->chunks = ['["sack"]'];

        $this->propose(['--language' => '0', '--limit' => '1']);

        $groups = $this->storedGroups();
        self::assertCount(1, $groups);
        self::assertEquals(
            ['pid' => 20, 'sys_language_uid' => 0, 'terms' => "notebook bag\nsack", 'mode' => 'equivalent', 'hidden' => 1, 'source_phrase' => 'notebook bag', 'ai_model' => 'demo-model'],
            array_intersect_key($groups[0], array_flip(['pid', 'sys_language_uid', 'terms', 'mode', 'hidden', 'source_phrase', 'ai_model'])),
        );

        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame(
            'notebook bag, sack [AI proposal for "notebook bag", model demo-model]',
            BackendUtility::getRecordTitle(SynonymRepository::TABLE, $groups[0]),
        );
    }

    #[Test]
    public function theRecordFormShowsTheOriginOfProposalsOnly(): void
    {
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        $this->provider->chunks = ['["sack"]'];
        $this->propose(['--language' => '0', '--limit' => '1']);
        $this->getConnectionPool()->getConnectionForTable(SynonymRepository::TABLE)
            ->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => "laptop\nnotebook"]);
        [$proposal, $manual] = array_column($this->storedGroups(), 'uid');

        self::assertSame(['source_phrase', 'ai_model'], $this->originFieldsOfTheForm((int)$proposal));
        self::assertSame([], $this->originFieldsOfTheForm((int)$manual));
    }

    #[Test]
    public function proposalsChangeNoSearchResultUntilAnEditorActivatesThem(): void
    {
        $this->provider->chunks = ['["sack"]'];

        $this->propose(['--language' => '0', '--limit' => '1']);

        self::assertSame([], $this->searchScores('sack'));

        $this->getConnectionPool()->getConnectionForTable(SynonymRepository::TABLE)
            ->update(SynonymRepository::TABLE, ['hidden' => 0], ['pid' => 20]);

        self::assertArrayHasKey('Notebook bag', $this->searchScores('sack'));
    }

    #[Test]
    public function aPhraseIsNeverAskedTwice(): void
    {
        $this->provider->chunks = ['["sack"]'];
        $this->propose(['--language' => '0', '--limit' => '1']);
        $this->provider->chunks = ['[]'];
        $this->propose(['--language' => '0', '--limit' => '1']);
        $this->propose(['--language' => '0']);
        $this->propose(['--language' => '0']);

        self::assertSame(['notebook bag', 'notebook fair', 'notebook guide'], $this->askedPhrases());
        self::assertCount(1, $this->storedGroups());
    }

    #[Test]
    public function aRejectedProposalStaysAwayEvenAfterItsRecordIsPurged(): void
    {
        $this->provider->chunks = ['["sack"]'];
        $this->propose(['--language' => '0', '--limit' => '1']);
        $this->getConnectionPool()->getConnectionForTable(SynonymRepository::TABLE)->truncate(SynonymRepository::TABLE);
        $this->provider->requests = [];

        $this->propose(['--language' => '0']);

        self::assertSame(['notebook fair', 'notebook guide'], $this->askedPhrases());
    }

    #[Test]
    public function phrasesOfExistingGroupsAreSkipped(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable(SynonymRepository::TABLE);
        $connection->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => "Notebook Bag\nsack", 'hidden' => 0]);
        $connection->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => "fair\nnotebook  fair", 'hidden' => 1]);
        $connection->insert(SynonymRepository::TABLE, ['pid' => 20, 'terms' => "notebook guide\nmanual", 'deleted' => 1]);

        $this->propose(['--language' => '0']);

        self::assertSame(['notebook guide'], $this->askedPhrases());
    }

    #[Test]
    public function aTermProposedInTheSameRunIsNotAskedAgain(): void
    {
        $this->provider->chunks = ['["notebook fair"]'];

        $this->propose(['--language' => '0']);

        self::assertSame(['notebook bag', 'notebook guide'], $this->askedPhrases());
    }

    #[Test]
    public function dryRunPrintsAndStoresNothing(): void
    {
        $this->provider->chunks = ['["sack"]'];

        $output = $this->propose(['--language' => '0', '--limit' => '1', '--dry-run' => true]);

        self::assertStringContainsString('notebook bag → sack', $output);
        self::assertSame([], $this->storedGroups());
        $this->provider->requests = [];
        $this->propose(['--language' => '0', '--limit' => '1']);
        self::assertSame(['notebook bag'], $this->askedPhrases());
    }

    #[Test]
    public function aDryRunKeepsToTheBudgetsOfAiM(): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')->insert('be_users', [
            'pid' => 0,
            'username' => '_cli_',
            'admin' => 1,
            'TSconfig' => 'aim.budget.maxRequests = 1',
        ]);

        $this->propose(['--language' => '0', '--dry-run' => true], Command::FAILURE);

        self::assertSame(['notebook bag'], $this->askedPhrases());
    }

    #[Test]
    public function aFailedPhraseIsAskedAgainAndTheRunStopsAfterThreeFailures(): void
    {
        $this->provider->failing = true;

        $output = $this->propose(['--language' => '0'], Command::FAILURE);

        self::assertCount(3, $this->provider->requests);
        self::assertStringNotContainsString('notebook', $output);
        $this->provider->failing = false;
        $this->provider->requests = [];
        $this->propose(['--language' => '0']);
        self::assertSame(['notebook bag', 'notebook fair', 'notebook guide'], $this->askedPhrases());
    }

    #[Test]
    public function theChosenProviderIsTheOnlyOneAsked(): void
    {
        $other = new RecordingConversationProvider();
        $this->get(AiProviderRegistry::class)->addProvider($other->manifest('other'));
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->update('tx_aim_configuration', ['default' => 0], ['ai_provider' => 'fake']);
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')
            ->insert('tx_aim_configuration', ['pid' => 0, 'ai_provider' => 'other', 'title' => 'other', 'model' => 'demo-model', 'default' => 1]);
        $this->provider->failing = true;

        $this->propose(['--language' => '0'], Command::FAILURE);

        self::assertCount(3, $this->provider->requests);
        self::assertSame([], $other->requests);
    }

    #[Test]
    public function withoutAChosenProviderNoPhraseLeavesTheSite(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['synonymProvider'] = '';

        $output = $this->propose([], Command::FAILURE);

        self::assertStringContainsString('synonymProvider', $output);
        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function theBlocklistAlsoAppliesToThePhraseAsSent(): void
    {
        $this->removeSites();
        $this->createSite('quoted', 1, [
            FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20',
            FeatureSettings::AUTOCOMPLETE_PHRASES_BLOCKLIST => ['notebook stand'],
        ]);
        foreach ([1767225600, 1767312000, 1767398400] as $tstamp) {
            $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_search')
                ->insert('tx_kesearch_stat_search', ['pid' => 20, 'searchphrase' => 'notebook "stand"', 'tstamp' => $tstamp, 'hits' => 1, 'language' => 0]);
        }

        $this->propose(['--site' => 'quoted', '--language' => '0']);

        self::assertSame(['notebook bag', 'notebook fair', 'notebook guide'], $this->askedPhrases());
    }

    #[Test]
    public function aRunPrintsNoPhraseUnlessAskedTo(): void
    {
        $this->provider->chunks = ['["sack"]'];

        self::assertStringNotContainsString('notebook', $this->propose(['--language' => '0', '--limit' => '1']));
    }

    #[Test]
    public function aLanguageNoSiteHasIsAnError(): void
    {
        $this->propose(['--language' => '7'], Command::FAILURE);
    }

    #[Test]
    public function aSiteWithoutStartingPointsIsAnError(): void
    {
        $this->createSite('unconfigured', 50, []);

        $this->propose(['--site' => 'unconfigured'], Command::FAILURE);

        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function phrasesWithoutResultsStayOnTheServerByDefault(): void
    {
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        $this->propose(['--language' => '0']);

        self::assertSame(self::FREQUENT_PHRASES, $this->askedPhrases());
    }

    #[Test]
    public function phrasesWithoutResultsFollowTheFrequentOnesWithinTheSameLimit(): void
    {
        $this->allowZeroResultProposals();
        $this->searchOnDays('laptop sleeve', [1, 2, 3, 9]);
        $this->searchOnDays('docking station', [1, 2, 9]);

        $this->propose(['--language' => '0', '--limit' => '4']);
        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve'], $this->askedPhrases());

        $this->propose(['--language' => '0', '--limit' => '4']);
        $this->propose(['--language' => '0', '--limit' => '4']);
        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve', 'docking station'], $this->askedPhrases());
    }

    #[Test]
    public function phrasesWithoutResultsNeedTheThresholdOfTheReportAndNoDismissal(): void
    {
        $this->allowZeroResultProposals();
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);
        $this->searchOnDays('docking station', [1, 9]);
        $this->searchOnDays('dismissed phrase', [1, 2, 9]);
        $this->get(ZeroResultPhraseRepository::class)->dismiss(20, 0, 'dismissed phrase');

        $this->propose(['--language' => '0']);

        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve'], $this->askedPhrases());
    }

    #[Test]
    public function onlySearchesOnPagesAnAnonymousVisitorMayOpenCount(): void
    {
        $this->allowZeroResultProposals();
        $pages = $this->getConnectionPool()->getConnectionForTable('pages');
        $pages->update('pages', ['fe_group' => '1'], ['uid' => 5]);
        $pages->update('pages', ['hidden' => 1], ['uid' => 6]);
        $pages->update('pages', ['fe_group' => '1', 'extendToSubpages' => 1], ['uid' => 7]);
        $pages->update('pages', ['pid' => 7], ['uid' => 8]);
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);
        $this->searchOnDays('members area', [1, 2, 9], page: 5);
        $this->searchOnDays('hidden area', [1, 2, 9], page: 6);
        $this->searchOnDays('members subpage', [1, 2, 9], page: 8);
        $this->searchOnDays('other website', [1, 2, 9], page: 52);
        $this->searchOnDays('unknown origin', [1, 2, 9], page: null);
        $this->searchOnDays('mostly members', [1, 2]);
        $this->searchOnDays('mostly members', [3, 9], page: 5);

        $this->propose(['--language' => '0']);

        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve'], $this->askedPhrases());
    }

    #[Test]
    public function theSearchPageHasToBeVisibleInTheLanguageOfTheSearch(): void
    {
        $this->allowZeroResultProposals();
        $this->searchOnDays('laptophülle', [1, 2, 9], language: 1);
        $this->searchOnDays('dockingstation', [1, 2, 9], language: 1, page: 4);

        $this->propose(['--language' => '1']);

        self::assertContains('laptophülle', $this->askedPhrases());
        self::assertNotContains('dockingstation', $this->askedPhrases());
    }

    #[Test]
    public function blockedPhrasesAndPersonalDataAreNeverSent(): void
    {
        $this->allowZeroResultProposals([FeatureSettings::AUTOCOMPLETE_PHRASES_BLOCKLIST => ['salary', 'secret project']]);
        foreach (['salary table', 'secret "project"', 'erika@example.com', 'https://example.com/profile', 'call 0351 123 45 67', 'laptop sleeve'] as $phrase) {
            $this->searchOnDays($phrase, [1, 2, 9]);
        }

        $this->propose(['--language' => '0']);

        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve'], $this->askedPhrases());
    }

    #[Test]
    public function phrasesTheSpellingSuggestionCorrectsAreSkipped(): void
    {
        $this->allowZeroResultProposals();
        $this->getConnectionPool()->getConnectionForTable(Vocabulary::TABLE)
            ->insert(Vocabulary::TABLE, ['pid' => 20, 'language' => 0, 'word' => 'notebook', 'records' => 5]);
        $this->searchOnDays('notebok', [1, 2, 9]);
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        $this->propose(['--language' => '0']);

        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve'], $this->askedPhrases());
    }

    #[Test]
    public function phrasesOnlySearchedWithOperatorsAreSkipped(): void
    {
        $this->allowZeroResultProposals();
        // As ke_search stores "travel -notebook" and "notebook +refurbished"
        $this->searchOnDays('travel notebook', [1, 2, 9]);
        $this->searchOnDays('notebook refurbished', [1, 2, 9]);
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        $this->propose(['--language' => '0']);

        self::assertSame([...self::FREQUENT_PHRASES, 'laptop sleeve'], $this->askedPhrases());
    }

    #[Test]
    public function phrasesThatAlsoFoundSomethingAreNotTakenForOperatorSearches(): void
    {
        $this->searchOnDays('travel notebook', [1, 2, 9]);
        $this->searchOnDays('travel notebook', [3], hits: 1);

        $this->propose(['--language' => '0']);

        self::assertContains('travel notebook', $this->askedPhrases());
    }

    #[Test]
    public function searchesWithAFilterAreNoSignOfOperators(): void
    {
        $this->searchOnDays('travel notebook', [1, 2, 9]);
        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_stat_search')
            ->update('tx_kesearch_stat_search', ['tagsagainst' => '#news#'], ['searchphrase' => 'travel notebook']);

        $this->propose(['--language' => '0', '--dry-run' => true]);
        self::assertContains('travel notebook', $this->askedPhrases());

        $this->provider->requests = [];
        $this->searchOnDays('travel notebook', [1]);
        $this->propose(['--language' => '0', '--dry-run' => true]);
        self::assertNotContains('travel notebook', $this->askedPhrases());
    }

    #[Test]
    public function inAndModeAPhraseWithAnUnknownWordIsNotTakenForAnOperatorSearch(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['ke_search']['enableExplicitAnd'] = '1';
        $this->allowZeroResultProposals();
        $this->searchOnDays('travel notebook', [1, 2, 9]);
        $this->searchOnDays('notebook refurbished', [1, 2, 9]);

        $this->propose(['--language' => '0']);

        self::assertSame([...self::FREQUENT_PHRASES, 'notebook refurbished'], $this->askedPhrases());
    }

    #[Test]
    public function aProposalWithoutAFindableTermIsNotStoredAndNotAskedAgain(): void
    {
        $this->allowZeroResultProposals();
        $this->propose(['--language' => '0']);
        $this->provider->requests = [];
        // The words of "bag notebook" are found, but the search looks for the term as a phrase.
        $this->provider->chunks = ['["ultrabook", "bag notebook", "members"]'];
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        $this->propose(['--language' => '0']);
        $this->propose(['--language' => '0']);

        self::assertSame(['laptop sleeve'], $this->askedPhrases());
        self::assertSame([], $this->storedGroups());
    }

    #[Test]
    public function aTermFoundByKeywordsOrWordPartsIsFindableIfTheSiteSearchesThem(): void
    {
        $index = $this->getConnectionPool()->getConnectionForTable(IndexSearch::TABLE);
        $index->update(IndexSearch::TABLE, [RankingField::KEYWORDS => 'ultrabook', WordParts::COLUMN => 'netbook'], ['uid' => 1]);
        $this->allowZeroResultProposals();
        $this->propose(['--language' => '0']);
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        $this->provider->chunks = ['["ultrabook", "netbook"]'];
        self::assertStringContainsString(' 0 proposals', $this->propose(['--language' => '0', '--dry-run' => true]));

        $this->allowZeroResultProposals([FeatureSettings::BOOST_KEYWORDS => true]);
        self::assertStringContainsString(' 1 proposals', $this->propose(['--language' => '0', '--dry-run' => true]));

        $this->allowZeroResultProposals();
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['wordParts'] = '1';
        self::assertStringContainsString(' 1 proposals', $this->propose(['--language' => '0', '--dry-run' => true]));
    }

    #[Test]
    public function dryRunNamesTheSearchWithoutResults(): void
    {
        $this->allowZeroResultProposals();
        $this->propose(['--language' => '0']);
        $this->provider->chunks = ['["ultrabook", "notebook bag"]'];
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        self::assertStringContainsString(
            'laptop sleeve → ultrabook, notebook bag (search without results)',
            $this->propose(['--language' => '0', '--dry-run' => true]),
        );
        self::assertSame([], $this->storedGroups());
    }

    #[Test]
    public function theRecordNamesTheSearchWithoutResults(): void
    {
        $this->allowZeroResultProposals();
        $this->propose(['--language' => '0']);
        $this->provider->chunks = ['["ultrabook", "notebook bag"]'];
        $this->searchOnDays('laptop sleeve', [1, 2, 9]);

        $this->propose(['--language' => '0']);

        $groups = $this->storedGroups();
        self::assertCount(1, $groups);
        self::assertEquals(
            ['pid' => 20, 'terms' => "laptop sleeve\nultrabook\nnotebook bag", 'hidden' => 1, 'without_results' => 1],
            array_intersect_key($groups[0], array_flip(['pid', 'terms', 'hidden', 'without_results'])),
        );
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');
        self::assertSame(
            'laptop sleeve, ultrabook, notebook bag [AI proposal for "laptop sleeve", a search without results, model demo-model]',
            BackendUtility::getRecordTitle(SynonymRepository::TABLE, $groups[0]),
        );
        self::assertSame(['source_phrase', 'without_results', 'ai_model'], $this->originFieldsOfTheForm((int)$groups[0]['uid']));
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function allowZeroResultProposals(array $settings = []): void
    {
        $this->removeSites();
        $this->createSite('zero-results-' . md5(serialize($settings)), 1, [
            FeatureSettings::AUTOCOMPLETE_STARTING_POINTS => '20',
            FeatureSettings::SYNONYMS_ZERO_RESULT_PROPOSALS => true,
            ...$settings,
        ]);
        $this->createSite('other', 50, []);
    }

    /**
     * @param array<string, string|bool> $options
     */
    private function propose(array $options, int $expectedStatus = Command::SUCCESS): string
    {
        $tester = new CommandTester($this->get(ProposeSynonymsCommand::class));
        $tester->execute($options);
        self::assertSame($expectedStatus, $tester->getStatusCode(), $tester->getDisplay());

        return $tester->getDisplay();
    }

    /**
     * @return list<string>
     */
    private function originFieldsOfTheForm(int $uid): array
    {
        $formData = GeneralUtility::makeInstance(FormDataCompiler::class)->compile(
            [
                'request' => (new ServerRequest('https://example.com/typo3/'))
                    ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE),
                'tableName' => SynonymRepository::TABLE,
                'vanillaUid' => $uid,
                'command' => 'edit',
            ],
            GeneralUtility::makeInstance(TcaDatabaseRecord::class),
        );

        return array_values(array_intersect(['source_phrase', 'without_results', 'ai_model'], array_keys($formData['processedTca']['columns'])));
    }

    private function removeSites(): void
    {
        GeneralUtility::rmdir(Environment::getConfigPath() . '/sites', true);
    }

    /**
     * @return list<string>
     */
    private function askedPhrases(): array
    {
        return array_map(static function (ConversationRequest $request): string {
            $message = $request->messages[0];
            self::assertInstanceOf(UserMessage::class, $message);
            self::assertIsString($message->content);

            return $message->content;
        }, $this->provider->requests);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function storedGroups(): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable(SynonymRepository::TABLE);
        $queryBuilder->getRestrictions()->removeAll();

        return $queryBuilder
            ->select('*')
            ->from(SynonymRepository::TABLE)
            ->executeQuery()
            ->fetchAllAssociative();
    }
}
