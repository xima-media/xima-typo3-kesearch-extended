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
 * host. Every error response, also 401 and 403, a page that is broken or does
 * not continue after the previous one, a document with fields of the wrong
 * type, a revision or total that changes and a total that is not reached make
 * the source unavailable. The revision changes while the other site indexes.
 *
 * @internal
 */
final readonly class Typo3Adapter implements ExternalSourceAdapterInterface
{
    private const TIMEOUT_SECONDS = 30;

    private const STRING_FIELDS = ['id', 'title', 'content', 'abstract'];

    private const INTEGER_FIELDS = ['sortdate', 'starttime', 'endtime'];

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
        $revision = null;
        $received = 0;
        $ids = [];
        $after = 0;
        do {
            $response = $this->requestPage($configuration->sourceUrl, $after, $token);
            $total ??= $response['total'];
            $revision ??= $response['revision'];
            if ($response['total'] !== $total || $response['revision'] !== $revision) {
                throw new SourceUnavailableException('The export changed while it was read.', 1798300202);
            }
            if ($response['next'] !== null && ($response['documents'] === [] || $response['next'] <= $after)) {
                throw new SourceUnavailableException(sprintf('The page of the export after %d does not continue it.', $after), 1798300203);
            }
            if ($received + count($response['documents']) > $total) {
                throw new SourceUnavailableException(sprintf('The export sent more than the announced %d documents.', $total), 1798300211);
            }
            foreach ($response['documents'] as $document) {
                if (isset($ids[$document->id])) {
                    throw new SourceUnavailableException(sprintf('The export sent document "%s" twice.', $document->id), 1798300212);
                }
                $ids[$document->id] = true;
                $received++;
                yield $document;
            }
            $after = $response['next'];
        } while ($after !== null);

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
     * @return array{total: int, revision: string, documents: list<ExternalDocument>, next: ?int}
     */
    private function requestPage(string $sourceUrl, int $after, string $token): array
    {
        $url = $sourceUrl . (str_contains($sourceUrl, '?') ? '&' : '?') . http_build_query([IndexExportMiddleware::PARAMETER => ['after' => $after]]);
        try {
            $response = $this->requestFactory->request($url, 'GET', [
                'headers' => ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'],
                'allow_redirects' => false,
                'http_errors' => false,
                'timeout' => self::TIMEOUT_SECONDS,
            ]);
        } catch (GuzzleException $exception) {
            throw new SourceUnavailableException(sprintf('The page of the export after %d failed: %s', $after, $exception->getMessage()), 1798300207, $exception);
        }
        if ($response->getStatusCode() !== 200) {
            throw new SourceUnavailableException(sprintf('The page of the export after %d answered with HTTP %d.', $after, $response->getStatusCode()), 1798300208);
        }
        try {
            $body = json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $body = null;
        }
        if (!is_array($body) || !is_int($body['total'] ?? null) || !is_string($body['revision'] ?? null) || !is_array($body['documents'] ?? null) || !array_is_list($body['documents'])
            || !array_key_exists('next', $body) || !is_int($body['next']) && $body['next'] !== null) {
            throw new SourceUnavailableException(sprintf('The page of the export after %d is no export page.', $after), 1798300209);
        }

        return [
            'total' => $body['total'],
            'revision' => $body['revision'],
            'documents' => array_map($this->document(...), $body['documents']),
            'next' => $body['next'],
        ];
    }

    /**
     * Start and end time and the locale decide who finds a document, so a
     * missing or mistyped field fails the source instead of a default.
     */
    private function document(mixed $document): ExternalDocument
    {
        $isValid = is_array($document)
            && array_key_exists('url', $document) && (is_string($document['url']) || $document['url'] === null)
            && array_key_exists('locale', $document) && (is_string($document['locale']) || $document['locale'] === null);
        foreach (self::STRING_FIELDS as $field) {
            $isValid = $isValid && is_string($document[$field] ?? null);
        }
        foreach (self::INTEGER_FIELDS as $field) {
            $isValid = $isValid && is_int($document[$field] ?? null);
        }
        if (!$isValid) {
            throw new SourceUnavailableException('The export contains a document with missing or invalid fields.', 1798300210);
        }

        return new ExternalDocument(
            $document['id'],
            (string)$document['url'],
            $document['title'],
            $document['content'],
            $document['abstract'],
            $document['locale'],
            $document['sortdate'],
            $document['starttime'],
            $document['endtime'],
        );
    }
}
