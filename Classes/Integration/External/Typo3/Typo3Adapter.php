<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External\Typo3;

use GuzzleHttp\Exception\GuzzleException;
use TYPO3\CMS\Core\Http\RequestFactory;
use Xima\XimaTypo3KesearchExtended\Integration\Export\IndexExportMiddleware;
use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalDocument;
use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalSourceAdapterInterface;
use Xima\XimaTypo3KesearchExtended\Integration\External\InvalidSourceConfigurationException;
use Xima\XimaTypo3KesearchExtended\Integration\External\SourceConfiguration;
use Xima\XimaTypo3KesearchExtended\Integration\External\SourceUnavailableException;

/**
 * Reads the index export of another TYPO3 installation with this extension,
 * page by page, with the bearer token from the environment variable named in
 * the option `token_env`.
 *
 * Redirects are not followed, so the token is only sent to the configured
 * host. Every error response, also 401 and 403, a broken page and a total that
 * changes or is not reached make the source unavailable.
 */
final readonly class Typo3Adapter implements ExternalSourceAdapterInterface
{
    private const TIMEOUT_SECONDS = 30;

    public function __construct(
        private RequestFactory $requestFactory,
    ) {
    }

    public static function getIdentifier(): string
    {
        return 'typo3';
    }

    /**
     * @return \Generator<ExternalDocument>
     */
    public function fetch(SourceConfiguration $configuration): \Generator
    {
        if (parse_url($configuration->sourceUrl, PHP_URL_SCHEME) !== 'https') {
            throw new InvalidSourceConfigurationException('Option "source_url" needs an https URL, because the token is sent with it.', 1798300201);
        }
        $token = $this->token($configuration);
        $total = null;
        $received = 0;
        $page = 1;
        do {
            $response = $this->requestPage($configuration->sourceUrl, $page, $token);
            $total ??= $response['total'];
            if ($response['total'] !== $total) {
                throw new SourceUnavailableException('The export changed while it was read.', 1798300202);
            }
            if ($response['documents'] === [] && $page < $response['pages']) {
                throw new SourceUnavailableException(sprintf('Page %d of the export has no documents.', $page), 1798300203);
            }
            foreach ($response['documents'] as $document) {
                $received++;
                yield $document;
            }
        } while ($page++ < $response['pages']);

        if ($received !== $total) {
            throw new SourceUnavailableException(sprintf('The export announced %d documents, but sent %d.', $total, $received), 1798300204);
        }
    }

    private function token(SourceConfiguration $configuration): string
    {
        $variable = $configuration->options['token_env'] ?? null;
        if (!is_string($variable) || preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $variable) !== 1) {
            throw new InvalidSourceConfigurationException('Option "token_env" needs the name of an environment variable.', 1798300205);
        }
        $token = trim((string)getenv($variable));
        if ($token === '') {
            throw new InvalidSourceConfigurationException(sprintf('The environment variable "%s" is empty.', $variable), 1798300206);
        }

        return $token;
    }

    /**
     * @return array{total: int, pages: int, documents: list<ExternalDocument>}
     */
    private function requestPage(string $sourceUrl, int $page, string $token): array
    {
        $url = $sourceUrl . (str_contains($sourceUrl, '?') ? '&' : '?') . http_build_query([IndexExportMiddleware::PARAMETER => ['page' => $page]]);
        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
        } catch (GuzzleException $exception) {
            throw new SourceUnavailableException(sprintf('Page %d of the export failed: %s', $page, $exception->getMessage()), 1798300207, $exception);
        }
        if ($response->getStatusCode() !== 200) {
            throw new SourceUnavailableException(sprintf('Page %d of the export answered with HTTP %d.', $page, $response->getStatusCode()), 1798300208);
        }
        try {
            $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $body = null;
        }
        if (!is_array($body) || !is_int($body['total'] ?? null) || !is_int($body['pages'] ?? null) || !is_array($body['documents'] ?? null) || !array_is_list($body['documents'])) {
            throw new SourceUnavailableException(sprintf('Page %d of the export is no export page.', $page), 1798300209);
        }

        return [
            'total' => $body['total'],
            'pages' => $body['pages'],
            'documents' => array_map($this->document(...), $body['documents']),
        ];
    }

    private function document(mixed $document): ExternalDocument
    {
        if (!is_array($document)) {
            throw new SourceUnavailableException('The export contains an invalid document.', 1798300210);
        }
        $string = static fn (string $field): string => is_string($document[$field] ?? null) ? $document[$field] : '';
        $integer = static fn (string $field): int => is_int($document[$field] ?? null) ? $document[$field] : 0;

        return new ExternalDocument(
            $string('id'),
            $string('url'),
            $string('title'),
            $string('content'),
            $string('abstract'),
            is_string($document['locale'] ?? null) && $document['locale'] !== '' ? $document['locale'] : null,
            $integer('sortdate'),
            $integer('starttime'),
            $integer('endtime'),
        );
    }
}
