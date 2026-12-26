<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use Psr\Http\Message\ResponseInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Http\SelfEmittableStreamInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerMiddleware;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Autocomplete\AutocompleteSiteTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\ProbeConversationProvider;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingConversationProvider;

/**
 * Asks the answer endpoint through real frontend requests. Every question below
 * matches the titles of all index records of Tests/Functional/Fixtures/autocomplete.csv,
 * and each record the visitor may not see carries a secret in its content.
 *
 * Frontend sub-requests load the extension configuration again, so tests with
 * other limits or providers need a test class of their own.
 */
trait AnswerEndpointTrait
{
    use AutocompleteSiteTrait;

    private const BASE = 'https://autocomplete.example.com/';

    private const QUESTION = 'Where is the notebook fair?';

    private const SOURCE_CONTENT = 'unmistakable source content';

    private const SECRETS = [
        4 => 'secret of the members',
        5 => 'secret before the start time',
        6 => 'secret after the end time',
        7 => 'secret of the other site',
    ];

    private RecordingConversationProvider $provider;

    private function setUpAnswerEndpoint(): void
    {
        $cacheManager = $this->get(CacheManager::class);
        $cacheManager->getCache('ratelimiter')->flush();
        $cacheManager->getCache('xima_typo3_kesearch_extended_answer')->flush();

        $this->importCSVDataSet(__DIR__ . '/../Fixtures/autocomplete.csv');
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_kesearch_index');
        $connection->update('tx_kesearch_index', ['content' => self::SOURCE_CONTENT], ['type' => 'page']);
        foreach (self::SECRETS as $uid => $secret) {
            $connection->update('tx_kesearch_index', ['content' => $secret], ['uid' => $uid]);
        }
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => 'probe-chat',
            'title' => 'probe-chat',
            'model' => 'chat-model',
        ]);

        $this->provider = new RecordingConversationProvider();
        ProbeConversationProvider::$recorder = $this->provider;
        $this->writeAnswerSite();
    }

    protected function tearDown(): void
    {
        ProbeConversationProvider::$recorder = null;
        parent::tearDown();
    }

    private function ask(string $question, ?InternalRequestContext $context = null): ResponseInterface
    {
        return $this->executeFrontendSubRequest(
            (new InternalRequest(self::BASE))->withMethod('POST')->withParsedBody([AnswerMiddleware::PARAMETER => $question]),
            $context,
        );
    }

    /**
     * Emits the answer like the core does after sending the headers.
     *
     * @return list<array{string, mixed}> name and decoded data of each event
     */
    private function events(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode());
        $body = $response->getBody();
        self::assertInstanceOf(SelfEmittableStreamInterface::class, $body);
        ob_start();
        try {
            $body->emit();
        } finally {
            $output = (string)ob_get_clean();
        }

        $events = [];
        foreach (explode("\n\n", rtrim($output, "\n")) as $event) {
            self::assertMatchesRegularExpression('/^event: [a-z]+\ndata: [^\n]+$/', $event);
            [$name, $data] = explode("\n", $event);
            $events[] = [substr($name, 7), json_decode(substr($data, 6), true, 512, JSON_THROW_ON_ERROR)];
        }

        return $events;
    }

    /**
     * @param list<array{string, mixed}> $events
     */
    private function text(array $events): string
    {
        $texts = array_filter($events, static fn (array $event): bool => $event[0] === 'text');

        return implode('', array_column($texts, 1));
    }

    /**
     * @return array{int, mixed} status and refusal
     */
    private function refusal(ResponseInterface $response): array
    {
        self::assertStringStartsWith('application/json', $response->getHeaderLine('Content-Type'));
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($body);

        return [$response->getStatusCode(), $body['refusal'] ?? null];
    }

    /**
     * @param array<string, mixed> $settings
     */
    private function writeAnswerSite(array $settings = []): void
    {
        $this->writeSite('autocomplete', 1, self::BASE, $settings + [
            FeatureSettings::ANSWER => true,
            FeatureSettings::ANSWER_STARTING_POINTS => '20,60',
            FeatureSettings::ANSWER_MAX_SOURCES => 20,
        ]);
    }
}
