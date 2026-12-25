<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use B13\Aim\Governance\PrivacyLevel;
use B13\Aim\Registry\AiProviderRegistry;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use Psr\Log\LogLevel;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGeneratorInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGuard;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerRefusal;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerSource;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingConversationProvider;

#[RequiresMethod(Ai::class, 'embed')]
final class AnswerGeneratorTest extends FunctionalTestCase
{
    use SiteTrait;

    private const QUESTION = 'unmistakable visitor question';
    private const SOURCE_CONTENT = 'unmistakable source content';

    protected array $coreExtensionsToLoad = [
        'typo3/cms-backend',
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'aim' => [
                'defaultSystemPrompt' => 'Always answer in rhymes.',
            ],
            'xima_typo3_kesearch_extended' => [
                'answerProvider' => 'recording:chat-model',
                'answerRequestsPerMinute' => '1',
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

    private RecordingConversationProvider $provider;

    private RecordingConversationProvider $other;

    protected function setUp(): void
    {
        parent::setUp();

        // Writers keep their files open, so the files are emptied instead of deleted.
        foreach ($this->logFiles() as $logFile) {
            file_put_contents($logFile, '');
        }

        $this->provider = new RecordingConversationProvider();
        $this->other = new RecordingConversationProvider();
        $registry = $this->get(AiProviderRegistry::class);
        $registry->addProvider($this->provider->manifest('recording'));
        $registry->addProvider($this->other->manifest('other'));
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration');
        $connection->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'recording',
            'title' => 'recording',
            'model' => 'chat-model',
            'privacy_level' => 'standard',
            'rerouting_allowed' => 1,
            'system_prompt_addition' => 'Mention our newsletter.',
        ]);
        $connection->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'other',
            'title' => 'other',
            'model' => 'chat-model',
            'default' => 1,
            'accepts_rerouted_requests' => 1,
        ]);
    }

    #[Test]
    public function sendsOnlyOurPromptToTheChosenProvider(): void
    {
        self::assertSame(['Open ', 'daily ', '[1].'], $this->answer());

        self::assertCount(1, $this->provider->requests);
        self::assertSame([], $this->other->requests);
        $request = $this->provider->requests[0];
        self::assertTrue($request->stream);
        self::assertSame(PrivacyLevel::Reduced, $request->privacyLevelOverride);
        self::assertFalse($request->configuration->reroutingAllowed);
        self::assertStringNotContainsString('rhymes', $request->systemPrompt);
        self::assertStringNotContainsString('newsletter', $request->systemPrompt);
        self::assertStringContainsString(self::SOURCE_CONTENT, (string)json_encode($request->messages));
    }

    #[Test]
    public function aimLogsNeitherQuestionNorSourcesNorAnswer(): void
    {
        $this->provider->streaming = false;
        $this->provider->chunks = ['unmistakable answer'];

        self::assertSame(['unmistakable answer'], $this->answer());

        $rows = $this->getConnectionPool()->getConnectionForTable('tx_aim_request_log')
            ->select(['*'], 'tx_aim_request_log')->fetchAllAssociative();
        self::assertCount(1, $rows);
        $this->assertInNoLog(self::QUESTION, self::SOURCE_CONTENT, 'unmistakable answer');
    }

    #[Test]
    public function withoutAChosenProviderNoProviderIsAsked(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['answerProvider'] = '';
        $generator = $this->get(AnswerGeneratorInterface::class);

        self::assertFalse($generator->isAvailable());
        try {
            $this->answer();
            self::fail('An answer was generated without a chosen provider.');
        } catch (AnswerFailedException $exception) {
            self::assertSame(1798230005, $exception->getCode());
        }
        self::assertSame([], $this->provider->requests);
        self::assertSame([], $this->other->requests);
    }

    #[Test]
    public function aFailingProviderIsNotReplacedAndQuotedNowhere(): void
    {
        $this->provider->failing = true;

        $exception = $this->failure();

        self::assertSame(1798230003, $exception->getCode());
        self::assertCount(1, $this->provider->requests);
        self::assertSame([], $this->other->requests);
        $this->assertInNoLog(self::QUESTION, self::SOURCE_CONTENT);
        self::assertNull($exception->getPrevious());
    }

    #[Test]
    public function aThrowingProviderQuotesNothing(): void
    {
        $this->provider->throwing = true;

        $exception = $this->failure();

        self::assertSame(1798230003, $exception->getCode());
        self::assertStringNotContainsString(self::QUESTION, $exception->getMessage());
        self::assertNull($exception->getPrevious());
        self::assertSame([], $this->other->requests);
        $this->assertInNoLog(self::QUESTION, self::SOURCE_CONTENT);
    }

    #[Test]
    public function theGuardCountsAnswersWithTheirOwnLimit(): void
    {
        $this->get(CacheManager::class)->getCache('ratelimiter')->flush();
        $site = $this->createSite('answers', 1, [FeatureSettings::ANSWER => true]);
        $request = (new ServerRequest('https://answers.example.com/', 'POST', null, [], ['REMOTE_ADDR' => '203.0.113.7']))
            ->withAttribute('site', $site);
        $guard = $this->get(AnswerGuard::class);

        self::assertNull($guard->refusal($request, 'When are you open?'));
        self::assertSame(AnswerRefusal::LimitReached, $guard->refusal($request, 'When are you open?'));
    }

    #[Test]
    public function aBrokenStreamQuotesNothing(): void
    {
        $this->provider->breakingOff = true;

        $exception = $this->failure();

        self::assertSame(1798230004, $exception->getCode());
        self::assertStringNotContainsString(self::QUESTION, $exception->getMessage());
        self::assertNull($exception->getPrevious());
    }

    /**
     * @return list<string>
     */
    private function answer(): array
    {
        $chunks = $this->get(AnswerGeneratorInterface::class)->generate(
            'Answer briefly.',
            self::QUESTION,
            [new AnswerSource('Opening hours', 'https://example.com/hours', self::SOURCE_CONTENT)],
        );

        return array_values([...$chunks]);
    }

    private function failure(): AnswerFailedException
    {
        try {
            $this->answer();
        } catch (AnswerFailedException $exception) {
            return $exception;
        }
        self::fail('The answer did not fail.');
    }

    private function assertInNoLog(string ...$texts): void
    {
        $rows = $this->getConnectionPool()->getConnectionForTable('tx_aim_request_log')
            ->select(['*'], 'tx_aim_request_log')->fetchAllAssociative();
        $logContent = implode("\n", array_map(file_get_contents(...), $this->logFiles()));
        foreach ($texts as $text) {
            self::assertStringNotContainsString($text, (string)json_encode($rows));
            self::assertStringNotContainsString($text, $logContent);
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
