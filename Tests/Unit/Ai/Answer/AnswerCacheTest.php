<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Unit\Ai\Answer;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerCache;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerSource;

final class AnswerCacheTest extends UnitTestCase
{
    private const QUESTION = 'When are you open?';
    private const INSTRUCTION = 'Answer briefly.';

    /** @var array<string, mixed> */
    private array $entries = [];

    protected function setUp(): void
    {
        parent::setUp();
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = 'test-encryption-key';
    }

    #[Test]
    public function returnsTheAnswerForTheSameVisitorsAndAnEquivalentQuestion(): void
    {
        $this->cache([0, -2, 3, 1])->set($this->request('main', 0), self::QUESTION, self::INSTRUCTION, $this->sources(), 'Daily.');

        self::assertSame('Daily.', $this->cache([1, 3, -2, 0])->get($this->request('main', 0), "  When are you open? \n", self::INSTRUCTION, $this->sources()));
        self::assertNull($this->cache([1, 3, -2, 0])->get($this->request('main', 0), 'When are YOU open?', self::INSTRUCTION, $this->sources()));
        self::assertNull($this->cache([1, 3, -2, 0])->get($this->request('main', 0), 'When are  you open?', self::INSTRUCTION, $this->sources()));
    }

    #[Test]
    public function separatesSitesLanguagesAndUserGroups(): void
    {
        $this->cache([0, -2, 1])->set($this->request('main', 0), self::QUESTION, self::INSTRUCTION, $this->sources(), 'Members: daily.');

        self::assertNull($this->cache([0, -2, 1])->get($this->request('other', 0), self::QUESTION, self::INSTRUCTION, $this->sources()));
        self::assertNull($this->cache([0, -2, 1])->get($this->request('main', 1), self::QUESTION, self::INSTRUCTION, $this->sources()));
        self::assertNull($this->cache([0, -1])->get($this->request('main', 0), self::QUESTION, self::INSTRUCTION, $this->sources()));
        self::assertNull($this->cache([0, -2, 2])->get($this->request('main', 0), self::QUESTION, self::INSTRUCTION, $this->sources()));
        self::assertNull($this->cache([0, -2, 1])->get($this->request('main', 0), 'When are you closed?', self::INSTRUCTION, $this->sources()));
    }

    #[Test]
    public function separatesInstructionsAndSources(): void
    {
        $this->cache([0, -1])->set($this->request('main', 0), self::QUESTION, self::INSTRUCTION, $this->sources(), 'Daily.');

        self::assertNull($this->cache([0, -1])->get($this->request('main', 0), self::QUESTION, 'Answer in rhymes.', $this->sources()));
        self::assertNull($this->cache([0, -1])->get($this->request('main', 0), self::QUESTION, self::INSTRUCTION, []));
        self::assertNull($this->cache([0, -1])->get($this->request('main', 0), self::QUESTION, self::INSTRUCTION, $this->sources('Open on weekdays.')));
        self::assertNull($this->cache([0, -1])->get($this->request('main', 0), self::QUESTION, self::INSTRUCTION, [
            new AnswerSource('Opening hours', 'https://example.com/hours', 'Open daily.'),
            new AnswerSource('Contact', 'https://example.com/contact', ''),
        ]));
    }

    #[Test]
    public function storesNoQuestionInTheIdentifier(): void
    {
        $this->cache([0, -1])->set($this->request('main', 0), 'open', self::INSTRUCTION, $this->sources(), 'Daily.');

        self::assertCount(1, $this->entries);
        self::assertStringNotContainsStringIgnoringCase('open', (string)array_key_first($this->entries));
    }

    /**
     * @return list<AnswerSource>
     */
    private function sources(string $content = 'Open daily.'): array
    {
        return [new AnswerSource('Opening hours', 'https://example.com/hours', $content)];
    }

    /**
     * @param list<int> $groupIds
     */
    private function cache(array $groupIds): AnswerCache
    {
        $entries = &$this->entries;
        $frontend = self::createStub(FrontendInterface::class);
        $frontend->method('get')->willReturnCallback(static fn (string $identifier): mixed => $entries[$identifier] ?? false);
        $frontend->method('set')->willReturnCallback(static function (string $identifier, mixed $data) use (&$entries): void {
            $entries[$identifier] = $data;
        });
        $context = new Context();
        $context->setAspect('frontend.user', new UserAspect(null, $groupIds));

        return new AnswerCache($frontend, $context, new HashService());
    }

    private function request(string $siteIdentifier, int $languageId): ServerRequest
    {
        $site = new Site($siteIdentifier, 1, [
            'base' => 'https://example.com/',
            'languages' => [
                ['languageId' => 0, 'locale' => 'en_US.UTF-8', 'base' => '/'],
                ['languageId' => 1, 'locale' => 'de_DE.UTF-8', 'base' => '/de/'],
            ],
        ]);

        return (new ServerRequest('https://example.com/'))
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getLanguageById($languageId));
    }
}
