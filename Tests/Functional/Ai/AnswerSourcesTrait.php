<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequestContext;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\AnswerSourcesProbeMiddleware;

/**
 * Asks the answer_sources_probe fixture extension for the sources of a question.
 */
trait AnswerSourcesTrait
{
    /**
     * @return list<array{title: string, url: string, content: string}>
     */
    private function sources(string $url, string $question, ?InternalRequestContext $context = null): array
    {
        $response = $this->executeFrontendSubRequest(
            (new InternalRequest($url))->withQueryParameter(AnswerSourcesProbeMiddleware::PARAMETER, $question),
            $context,
        );

        self::assertSame(200, $response->getStatusCode());
        $sources = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsList($sources);

        return array_map(static function (mixed $source): array {
            self::assertIsArray($source);
            $title = $source['title'] ?? null;
            $url = $source['url'] ?? null;
            $content = $source['content'] ?? null;
            self::assertIsString($title);
            self::assertIsString($url);
            self::assertIsString($content);

            return ['title' => $title, 'url' => $url, 'content' => $content];
        }, $sources);
    }

    /**
     * @return list<string>
     */
    private function sortedTitles(string $url, string $question, ?InternalRequestContext $context = null): array
    {
        $titles = array_column($this->sources($url, $question, $context), 'title');
        sort($titles);

        return $titles;
    }
}
