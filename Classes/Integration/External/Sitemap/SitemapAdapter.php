<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Integration\External\Sitemap;

use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\CMS\Core\Utility\MathUtility;
use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalDocument;
use Xima\XimaTypo3KesearchExtended\Integration\External\ExternalSourceAdapterInterface;
use Xima\XimaTypo3KesearchExtended\Integration\External\FailedDocument;
use Xima\XimaTypo3KesearchExtended\Integration\External\InvalidSourceConfigurationException;
use Xima\XimaTypo3KesearchExtended\Integration\External\SourceConfiguration;
use Xima\XimaTypo3KesearchExtended\Integration\External\SourceUnavailableException;

/**
 * Indexes the pages listed in the sitemap of `source_url`, or in the sitemaps
 * of a sitemap index, with anonymous requests.
 *
 * Only URLs on the host of the sitemap or in `allowed_hosts` are requested,
 * also when a request redirects. A sitemap that cannot be read completely
 * makes the source unavailable. A page that is gone, forbidden, not HTML,
 * marked noindex or canonical to another URL is skipped; a page that answers
 * with a timeout, 429 or 5xx keeps its row as FailedDocument.
 *
 * @internal
 */
final readonly class SitemapAdapter implements ExternalSourceAdapterInterface
{
    private const DEFAULT_MAX_DOCUMENTS = 1000;

    private const DEFAULT_CONTENT_SELECTOR = 'body';

    private const MAX_REDIRECTS = 5;

    /**
     * The limit of the sitemap protocol for an uncompressed sitemap.
     */
    private const MAX_SITEMAP_BYTES = 52428800;

    private const MAX_PAGE_BYTES = 2097152;

    private const TIMEOUT_SECONDS = 30;

    private const HTML_TYPES = ['text/html', 'application/xhtml+xml'];

    /**
     * The BCP 47 tag of an undetermined language, for a page without one.
     */
    private const UNDETERMINED_LOCALE = 'und';

    public function __construct(
        private RequestFactory $requestFactory,
        private LoggerInterface $logger,
    ) {
    }

    public static function getIdentifier(): string
    {
        return 'sitemap';
    }

    /**
     * @return \Generator<ExternalDocument|FailedDocument>
     */
    public function fetch(SourceConfiguration $configuration): \Generator
    {
        $hosts = $this->allowedHosts($configuration);
        $maxDocuments = $this->maxDocuments($configuration);
        $contentXPath = CssSelector::toXPath((string)($configuration->options['content_selector'] ?? self::DEFAULT_CONTENT_SELECTOR), 'content_selector');
        $excludeSelector = trim((string)($configuration->options['exclude_selector'] ?? ''));
        $excludeXPath = $excludeSelector === '' ? null : CssSelector::toXPath($excludeSelector, 'exclude_selector');

        $pages = $this->pagesOf($configuration->sourceUrl, $hosts, $maxDocuments, $configuration->identifier);
        if (count($pages) > $maxDocuments) {
            throw new SourceUnavailableException(sprintf('The sitemap lists %d pages, more than max_documents (%d).', count($pages), $maxDocuments), 1798300401);
        }
        foreach ($pages as $id => [$url, $sortdate]) {
            $document = $this->document($id, $url, $sortdate, $hosts, $contentXPath, $excludeXPath, $configuration->identifier);
            if ($document !== null) {
                yield $document;
            }
        }
    }

    /**
     * Reads no further sitemap of an index once more than $maxDocuments pages
     * are found.
     *
     * @param list<string> $hosts
     * @return array<string, array{string, int}> URL and last modification of each page by its id
     */
    private function pagesOf(string $sitemapUrl, array $hosts, int $maxDocuments, string $source): array
    {
        $sitemap = $this->readSitemap($sitemapUrl, $hosts);
        if ($sitemap->documentElement?->localName === 'sitemapindex') {
            $pages = [];
            foreach ($this->entries($sitemap, 'sitemap') as [$childUrl]) {
                if (count($pages) > $maxDocuments) {
                    break;
                }
                if (!$this->isAllowed($childUrl, $hosts)) {
                    $this->logger->notice('Skipped sitemap "{url}" of external source "{source}": its host is not allowed.', ['url' => $childUrl, 'source' => $source]);
                    continue;
                }
                $child = $this->readSitemap($childUrl, $hosts);
                if ($child->documentElement?->localName !== 'urlset') {
                    throw new SourceUnavailableException(sprintf('The sitemap "%s" of the sitemap index is no list of pages.', $childUrl), 1798300402);
                }
                $pages += $this->pagesOfUrlSet($child, $hosts, $source);
            }

            return $pages;
        }
        if ($sitemap->documentElement?->localName !== 'urlset') {
            throw new SourceUnavailableException(sprintf('"%s" is no sitemap.', $sitemapUrl), 1798300403);
        }

        return $this->pagesOfUrlSet($sitemap, $hosts, $source);
    }

    /**
     * @param list<string> $hosts
     * @return array<string, array{string, int}>
     */
    private function pagesOfUrlSet(\DOMDocument $urlSet, array $hosts, string $source): array
    {
        $pages = [];
        foreach ($this->entries($urlSet, 'url') as [$url, $lastModified]) {
            $id = self::normalizeUrl($url);
            if ($id === null || !$this->isAllowed($url, $hosts)) {
                $this->logger->notice('Skipped page "{url}" of external source "{source}": it is no URL on an allowed host.', ['url' => $url, 'source' => $source]);
                continue;
            }
            $pages[$id] ??= [$url, $this->timestamp($lastModified)];
        }

        return $pages;
    }

    /**
     * @return list<array{string, string}> the loc and lastmod of each entry
     */
    private function entries(\DOMDocument $sitemap, string $entryName): array
    {
        $entries = [];
        foreach ($sitemap->documentElement->childNodes ?? [] as $entry) {
            if (!$entry instanceof \DOMElement || $entry->localName !== $entryName) {
                continue;
            }
            $fields = ['loc' => '', 'lastmod' => ''];
            foreach ($entry->childNodes as $field) {
                if ($field instanceof \DOMElement && isset($fields[$field->localName])) {
                    $fields[$field->localName] = trim($field->textContent);
                }
            }
            if ($fields['loc'] !== '') {
                $entries[] = [$fields['loc'], $fields['lastmod']];
            }
        }

        return $entries;
    }

    /**
     * @param list<string> $hosts
     */
    private function readSitemap(string $url, array $hosts): \DOMDocument
    {
        try {
            [, , $xml] = $this->get($url, $hosts, self::MAX_SITEMAP_BYTES, 'application/xml, text/xml');
        } catch (UrlFailedException|UrlRejectedException $exception) {
            throw new SourceUnavailableException(sprintf('The sitemap "%s" could not be read: %s', $url, $exception->getMessage()), 1798300404, $exception);
        }
        if (str_starts_with($xml, "\x1f\x8b")) {
            $xml = @gzdecode($xml, self::MAX_SITEMAP_BYTES);
        }
        $sitemap = new \DOMDocument();
        if (!is_string($xml) || trim($xml) === '' || !$sitemap->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING)) {
            throw new SourceUnavailableException(sprintf('The sitemap "%s" is no XML.', $url), 1798300405);
        }

        return $sitemap;
    }

    /**
     * @param list<string> $hosts
     */
    private function document(string $id, string $url, int $sortdate, array $hosts, string $contentXPath, ?string $excludeXPath, string $source): ExternalDocument|FailedDocument|null
    {
        try {
            [$response, $finalUrl, $body] = $this->get($url, $hosts, self::MAX_PAGE_BYTES, 'text/html, application/xhtml+xml');

            return $this->documentOfResponse($id, $response, $finalUrl, $body, $sortdate, $contentXPath, $excludeXPath);
        } catch (UrlFailedException $exception) {
            return new FailedDocument($id, $exception->getMessage());
        } catch (UrlRejectedException $exception) {
            $this->logger->notice('Skipped page "{url}" of external source "{source}": {reason}', ['url' => $url, 'source' => $source, 'reason' => $exception->getMessage()]);

            return null;
        }
    }

    /**
     * @throws UrlRejectedException
     */
    private function documentOfResponse(string $id, ResponseInterface $response, string $url, string $body, int $sortdate, string $contentXPath, ?string $excludeXPath): ExternalDocument
    {
        $contentType = strtolower($response->getHeaderLine('Content-Type'));
        if (!in_array(trim(explode(';', $contentType)[0]), self::HTML_TYPES, true)) {
            throw new UrlRejectedException('It is no HTML.', 1798300406);
        }
        if (HtmlPage::forbidsIndexing($response->getHeaderLine('X-Robots-Tag'))) {
            throw new UrlRejectedException('Its X-Robots-Tag forbids indexing.', 1798300407);
        }
        if (preg_match('/charset\s*=\s*"?([a-z0-9_.:-]+)/', $contentType, $charset) === 1 && $charset[1] !== 'utf-8') {
            try {
                $body = mb_convert_encoding($body, 'UTF-8', $charset[1]);
            } catch (\ValueError) {
                $body = false;
            }
            if (!is_string($body)) {
                throw new UrlRejectedException(sprintf('Its charset "%s" is unknown.', $charset[1]), 1798300408);
            }
        }
        if (trim($body) === '') {
            throw new UrlRejectedException('It is empty.', 1798300409);
        }
        $page = HtmlPage::fromHtml($body);
        if ($page->isNoindex()) {
            throw new UrlRejectedException('Its robots meta tag forbids indexing.', 1798300410);
        }
        $canonicalUrl = $page->canonicalUrl();
        if ($canonicalUrl !== null) {
            $baseUrl = $page->baseUrl();
            $resolvedCanonicalUrl = $this->resolve($baseUrl !== null ? $this->resolve($url, $baseUrl) : $url, $canonicalUrl);
            if (self::normalizeUrl($resolvedCanonicalUrl) !== self::normalizeUrl($url)) {
                throw new UrlRejectedException(sprintf('Its canonical URL is "%s".', $resolvedCanonicalUrl), 1798300411);
            }
        }
        $content = $page->content($contentXPath, $excludeXPath);
        if ($content === null) {
            throw new UrlRejectedException('No element matches content_selector.', 1798300412);
        }

        return new ExternalDocument(
            $id,
            $url,
            $page->title(),
            $content,
            $page->description(),
            $page->language() ?? self::UNDETERMINED_LOCALE,
            $sortdate,
        );
    }

    /**
     * Follows redirects itself to check the host of each one.
     *
     * @param list<string> $hosts
     * @return array{ResponseInterface, string, string} the response, the URL that answered and the body
     * @throws UrlFailedException|UrlRejectedException
     */
    private function get(string $url, array $hosts, int $maxBytes, string $accept): array
    {
        for ($redirects = 0; ; $redirects++) {
            if (!$this->isAllowed($url, $hosts)) {
                throw new UrlRejectedException(sprintf('"%s" is not on an allowed host.', $url), 1798300413);
            }
            try {
                $response = $this->requestFactory->request($url, 'GET', [
                    'headers' => ['Accept' => $accept],
                    'auth' => null,
                    'cookies' => false,
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'timeout' => self::TIMEOUT_SECONDS,
                    'stream' => true,
                ]);
            } catch (GuzzleException $exception) {
                throw new UrlFailedException($exception->getMessage(), 1798300414, $exception);
            }
            $status = $response->getStatusCode();
            if ($status >= 300 && $status < 400 && $response->hasHeader('Location')) {
                if ($redirects === self::MAX_REDIRECTS) {
                    throw new UrlRejectedException(sprintf('It redirects more than %d times.', self::MAX_REDIRECTS), 1798300415);
                }
                $url = $this->resolve($url, $response->getHeaderLine('Location'));
                continue;
            }
            if ($status === 429 || $status >= 500) {
                throw new UrlFailedException(sprintf('HTTP %d', $status), 1798300416);
            }
            if ($status !== 200) {
                throw new UrlRejectedException(sprintf('HTTP %d', $status), 1798300417);
            }

            return [$response, $url, $this->body($response, $maxBytes)];
        }
    }

    /**
     * @throws UrlFailedException|UrlRejectedException
     */
    private function body(ResponseInterface $response, int $maxBytes): string
    {
        $stream = $response->getBody();
        $body = '';
        try {
            while (!$stream->eof() && strlen($body) <= $maxBytes) {
                $body .= $stream->read(65536);
            }
        } catch (\RuntimeException $exception) {
            throw new UrlFailedException($exception->getMessage(), 1798300418, $exception);
        }
        if (strlen($body) > $maxBytes) {
            throw new UrlRejectedException(sprintf('It is larger than %d bytes.', $maxBytes), 1798300419);
        }

        return $body;
    }

    /**
     * @throws UrlRejectedException
     */
    private function resolve(string $baseUrl, string $reference): string
    {
        try {
            return (string)UriResolver::resolve(new Uri($baseUrl), new Uri($reference))->withFragment('');
        } catch (\InvalidArgumentException $exception) {
            throw new UrlRejectedException(sprintf('"%s" is no URL.', $reference), 1798300420, $exception);
        }
    }

    /**
     * Also rejects credentials in the URL, so every request stays anonymous.
     *
     * @param list<string> $hosts
     */
    private function isAllowed(string $url, array $hosts): bool
    {
        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            && in_array(strtolower((string)parse_url($url, PHP_URL_HOST)), $hosts, true)
            && parse_url($url, PHP_URL_USER) === null
            && parse_url($url, PHP_URL_PASS) === null;
    }

    /**
     * The id of a page: scheme and host in lowercase, without fragment and
     * with the same path with and without a trailing slash.
     */
    private static function normalizeUrl(string $url): ?string
    {
        $parts = parse_url($url);
        if ($parts === false || !isset($parts['scheme'], $parts['host'])) {
            return null;
        }

        return strtolower($parts['scheme']) . '://' . strtolower($parts['host'])
            . (isset($parts['port']) ? ':' . $parts['port'] : '')
            . ('/' . trim($parts['path'] ?? '', '/'))
            . (isset($parts['query']) ? '?' . $parts['query'] : '');
    }

    private function timestamp(string $lastModified): int
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $lastModified) !== 1) {
            return 0;
        }

        return max(0, (int)strtotime($lastModified));
    }

    /**
     * @return list<string>
     * @throws InvalidSourceConfigurationException
     */
    private function allowedHosts(SourceConfiguration $configuration): array
    {
        $hosts = [strtolower((string)parse_url($configuration->sourceUrl, PHP_URL_HOST))];
        foreach (explode(',', (string)($configuration->options['allowed_hosts'] ?? '')) as $host) {
            $host = strtolower(trim($host));
            if ($host === '') {
                continue;
            }
            if (preg_match('/^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)*$/', $host) !== 1) {
                throw new InvalidSourceConfigurationException(sprintf('Option "allowed_hosts" has the invalid host "%s".', $host), 1798300421);
            }
            $hosts[] = $host;
        }

        return $hosts;
    }

    /**
     * @throws InvalidSourceConfigurationException
     */
    private function maxDocuments(SourceConfiguration $configuration): int
    {
        $maxDocuments = $configuration->options['max_documents'] ?? self::DEFAULT_MAX_DOCUMENTS;
        if (!MathUtility::canBeInterpretedAsInteger($maxDocuments) || (int)$maxDocuments < 1) {
            throw new InvalidSourceConfigurationException('Option "max_documents" needs a number from 1.', 1798300422);
        }

        return (int)$maxDocuments;
    }
}
