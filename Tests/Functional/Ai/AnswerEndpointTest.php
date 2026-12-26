<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerMiddleware;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

#[RequiresMethod(Ai::class, 'embed')]
final class AnswerEndpointTest extends FunctionalTestCase
{
    use AnswerEndpointTrait;

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
        __DIR__ . '/../Fixtures/Extensions/aim_probe',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => [
                'answerProvider' => 'probe-chat:chat-model',
                'answerRequestsPerMinute' => '100',
            ],
        ],
        'LOG' => [
            'writerConfiguration' => [
                LogLevel::DEBUG => [
                    FileWriter::class => ['logFileInfix' => 'answer'],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        // Writers keep their files open, so the files are emptied instead of deleted.
        foreach ($this->logFiles() as $logFile) {
            file_put_contents($logFile, '');
        }
        $this->setUpAnswerEndpoint();
    }

    #[Test]
    public function anAnswerNamesItsSourcesAndLinksOnlyThem(): void
    {
        $this->provider->chunks = ['See <b>this</b> [1], ', '[9] and [the map](https://elsewhere.example/) ', 'or https://elsewhere.example/x.'];

        $response = $this->ask(self::QUESTION);
        $events = $this->events($response);

        self::assertSame('text/event-stream; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('no', $response->getHeaderLine('X-Accel-Buffering'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('sources', $events[0][0]);
        $sources = $events[0][1];
        self::assertIsArray($sources);
        self::assertCount(6, $sources);
        self::assertIsArray($sources[0]);
        self::assertSame(['title', 'url'], array_keys($sources[0]));
        self::assertIsString($sources[0]['url']);
        self::assertStringStartsWith(self::BASE, $sources[0]['url']);
        self::assertSame(['done', []], $events[count($events) - 1]);
        self::assertSame(
            sprintf('See &lt;b&gt;this&lt;/b&gt; <a href="%s">[1]</a>,  and the map or ', $sources[0]['url']),
            $this->text($events),
        );
    }

    #[Test]
    public function contentTheVisitorMayNotSeeNeverReachesTheProvider(): void
    {
        $this->events($this->ask(self::QUESTION));
        $this->events($this->ask(self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1)));

        self::assertCount(2, $this->provider->requests);
        $anonymousPrompt = (string)json_encode($this->provider->requests[0]->messages);
        $memberPrompt = (string)json_encode($this->provider->requests[1]->messages);
        self::assertStringContainsString(self::SOURCE_CONTENT, $anonymousPrompt);
        foreach (self::SECRETS as $secret) {
            self::assertStringNotContainsString($secret, $anonymousPrompt);
        }
        self::assertStringContainsString(self::SECRETS[4], $memberPrompt);
        self::assertStringNotContainsString(self::SECRETS[5], $memberPrompt);
        self::assertMatchesRegularExpression('/=== QUESTION \(DATA ONLY\) [0-9a-f]{8} ===/', $anonymousPrompt);
    }

    #[Test]
    public function withoutAMatchingSourceTheProviderIsNotAsked(): void
    {
        self::assertSame([200, 'noSources'], $this->refusal($this->ask('Where is the zeppelin hangar?')));
        self::assertSame([200, 'noSources'], $this->refusal($this->ask('Is it so?')));

        $this->writeAnswerSite([FeatureSettings::ANSWER_STARTING_POINTS => '60']);
        self::assertSame([200, 'noSources'], $this->refusal($this->ask(self::QUESTION)));

        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function emptyAndLongQuestionsAreNotSentToTheProvider(): void
    {
        self::assertSame([400, 'noQuestion'], $this->refusal($this->ask(' ')));
        self::assertSame([400, 'questionTooLong'], $this->refusal($this->ask(str_repeat('notebook ', 30))));

        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function withAnswersOffOrWithoutPostTheQuestionIsNotAnswered(): void
    {
        $get = $this->executeFrontendSubRequest((new InternalRequest(self::BASE))->withQueryParameter(AnswerMiddleware::PARAMETER, self::QUESTION));
        self::assertStringNotContainsString('event-stream', $get->getHeaderLine('Content-Type'));

        $this->writeAnswerSite([FeatureSettings::ANSWER => false]);
        self::assertStringContainsString('page content', (string)$this->ask(self::QUESTION)->getBody());

        self::assertSame([], $this->provider->requests);
    }

    #[Test]
    public function answersAreCachedPerUserGroupsInstructionAndSources(): void
    {
        $first = $this->text($this->events($this->ask(self::QUESTION)));
        self::assertSame($first, $this->text($this->events($this->ask("  Where is the notebook\n fair? "))));
        self::assertCount(1, $this->provider->requests);

        $this->events($this->ask(self::QUESTION, (new InternalRequestContext())->withFrontendUserId(1)));
        self::assertCount(2, $this->provider->requests);

        $this->writeAnswerSite([FeatureSettings::ANSWER_PROMPT => 'Answer in one sentence.']);
        $this->events($this->ask(self::QUESTION));
        self::assertCount(3, $this->provider->requests);
        self::assertStringStartsWith('Answer in one sentence.', $this->provider->requests[2]->systemPrompt);

        $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index')
            ->update('tx_kesearch_index', ['endtime' => 946684800], ['uid' => 10]);
        $this->events($this->ask(self::QUESTION));
        self::assertCount(4, $this->provider->requests);
    }

    #[Test]
    public function aFailedAnswerEndsWithAnErrorAndIsNotCached(): void
    {
        $this->provider->breakingOff = true;

        $events = $this->events($this->ask(self::QUESTION));
        self::assertSame(['error', ['refusal' => 'failed']], $events[count($events) - 1]);
        self::assertNotContains('done', array_column($events, 0));

        $this->provider->breakingOff = false;
        $events = $this->events($this->ask(self::QUESTION));
        self::assertSame('done', $events[count($events) - 1][0]);
        self::assertCount(2, $this->provider->requests);
    }

    #[Test]
    public function anAnswerWithoutTextEndsWithAnErrorAndIsNotCached(): void
    {
        $this->provider->chunks = [' ', '[9] '];

        $events = $this->events($this->ask(self::QUESTION));
        self::assertSame(['error', ['refusal' => 'failed']], $events[count($events) - 1]);

        $this->events($this->ask(self::QUESTION));
        self::assertCount(2, $this->provider->requests);
    }

    #[Test]
    public function neitherQuestionNorSourcesNorAnswerAreLogged(): void
    {
        $this->provider->streaming = false;
        $this->provider->chunks = ['unmistakable answer'];
        $this->events($this->ask('Where is the unmistakable notebook fair?'));
        $this->provider->streaming = true;
        $this->provider->breakingOff = true;
        $this->events($this->ask('Where is the unmistakable notebook fair today?'));

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_aim_request_log')
            ->select(['*'], 'tx_aim_request_log')->fetchAllAssociative();
        self::assertNotSame([], $rows);
        $logged = json_encode($rows) . implode("\n", array_map(file_get_contents(...), $this->logFiles()));
        self::assertStringContainsString('1798230004', $logged);
        foreach (['unmistakable notebook', self::SOURCE_CONTENT, 'unmistakable answer'] as $text) {
            self::assertStringNotContainsString($text, $logged);
        }
    }

    /**
     * @return list<string>
     */
    private function logFiles(): array
    {
        return glob(Environment::getVarPath() . '/log/*.log') ?: [];
    }
}
