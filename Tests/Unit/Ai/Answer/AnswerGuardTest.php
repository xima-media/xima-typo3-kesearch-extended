<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Answer;

use PHPUnit\Framework\Attributes\Test;
use Psr\Log\NullLogger;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGeneratorInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGuard;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerRefusal;
use Xima\XimaTypo3KesearchExtended\Ai\VisitorRequestLimiter;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;

final class AnswerGuardTest extends UnitTestCase
{
    private InMemoryStorage $storage;

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'test-encryption-key';
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['reverseProxyIP'] = '';
        $this->storage = new InMemoryStorage();
    }

    #[Test]
    public function answersAreOffByDefault(): void
    {
        self::assertSame(AnswerRefusal::Disabled, $this->guard()->refusal($this->request(new Site('plain', 1, [])), 'When are you open?'));
        self::assertSame(AnswerRefusal::Disabled, $this->guard()->refusal(new ServerRequest('https://example.com/'), 'When are you open?'));
    }

    #[Test]
    public function answersAnEnabledSite(): void
    {
        self::assertNull($this->guard()->refusal($this->request(), 'When are you open?'));
    }

    #[Test]
    public function refusesWithoutAChosenProvider(): void
    {
        self::assertSame(AnswerRefusal::NoProvider, $this->guard(available: false)->refusal($this->request(), 'When are you open?'));
    }

    #[Test]
    public function refusesEmptyAndOverlongQuestions(): void
    {
        $guard = $this->guard();
        $request = $this->request(maxQuestionLength: 5);

        self::assertSame(AnswerRefusal::NoQuestion, $guard->refusal($request, " \n "));
        self::assertNull($guard->refusal($request, ' Öffne '));
        self::assertSame(AnswerRefusal::QuestionTooLong, $guard->refusal($request, 'Öffnet'));
    }

    #[Test]
    public function refusesAboveTheLimitsForAnswers(): void
    {
        $guard = $this->guard(['answerRequestsPerMinute' => '1', 'visitorRequestsPerMinute' => '100']);

        self::assertNull($guard->refusal($this->request(), 'When are you open?'));
        self::assertSame(AnswerRefusal::LimitReached, $guard->refusal($this->request(), 'Where are you?'));
    }

    #[Test]
    public function refusedQuestionsDoNotCountAgainstTheLimits(): void
    {
        $guard = $this->guard(['answerRequestsPerMinute' => '1']);

        self::assertSame(AnswerRefusal::QuestionTooLong, $guard->refusal($this->request(maxQuestionLength: 5), 'Too long for this site'));
        self::assertNull($guard->refusal($this->request(), 'When are you open?'));
    }

    /**
     * @param array<string, string> $configuration
     */
    private function guard(array $configuration = [], bool $available = true): AnswerGuard
    {
        $extensionConfiguration = self::createStub(ExtensionConfiguration::class);
        $extensionConfiguration->method('get')->willReturnCallback(
            static fn (string $extension, string $path): mixed => $configuration[$path] ?? '',
        );
        $generator = new class($available) implements AnswerGeneratorInterface {
            public function __construct(
                private readonly bool $available,
            ) {
            }

            public function isAvailable(): bool
            {
                return $this->available;
            }

            public function generate(string $instruction, string $question, array $sources): iterable
            {
                return [];
            }
        };
        $limiter = new VisitorRequestLimiter($extensionConfiguration, $this->storage, new HashService(), new NullLogger(), 'answer', 5, 200);

        return new AnswerGuard(new FeatureSettings(), $generator, $limiter);
    }

    private function request(?Site $site = null, int $maxQuestionLength = 200): ServerRequest
    {
        $site ??= new Site('answers', 1, ['settings' => ['kesearchExtended' => ['answer' => ['enabled' => true, 'maxQuestionLength' => $maxQuestionLength]]]]);

        return (new ServerRequest('https://example.com/', 'POST', null, [], ['REMOTE_ADDR' => '203.0.113.7']))
            ->withAttribute('site', $site);
    }
}
