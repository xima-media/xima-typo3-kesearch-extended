<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Ai\Answer;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\Frontend\FrontendInterface;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteLanguage;

/**
 * Answers depend on the sources a visitor may see, so they are only shared with
 * visitors of the same site, language and frontend user groups, and only for the
 * same instruction and sources. Sources are searched for every question, so a
 * source that expired or was restricted since changes the key instead of being
 * answered from the cache. The question is part of the key as a keyed hash only.
 */
final readonly class AnswerCache
{
    public function __construct(
        private FrontendInterface $answerCache,
        private Context $context,
        private HashService $hashService,
    ) {
    }

    /**
     * @param list<AnswerSource> $sources
     */
    public function get(ServerRequestInterface $request, string $question, string $instruction, array $sources): ?string
    {
        $answer = $this->answerCache->get($this->identifier($request, $question, $instruction, $sources));

        return is_string($answer) ? $answer : null;
    }

    /**
     * @param list<AnswerSource> $sources
     */
    public function set(ServerRequestInterface $request, string $question, string $instruction, array $sources, string $answer): void
    {
        $this->answerCache->set($this->identifier($request, $question, $instruction, $sources), $answer);
    }

    /**
     * @param list<AnswerSource> $sources
     */
    private function identifier(ServerRequestInterface $request, string $question, string $instruction, array $sources): string
    {
        $site = $request->getAttribute('site');
        $language = $request->getAttribute('language');
        $groupIds = array_map(intval(...), (array)$this->context->getPropertyFromAspect('frontend.user', 'groupIds', [0, -1]));
        sort($groupIds);

        return $this->hashService->hmac(serialize([
            $site instanceof Site ? $site->getIdentifier() : '',
            $language instanceof SiteLanguage ? $language->getLanguageId() : 0,
            array_values(array_unique($groupIds)),
            mb_strtolower(preg_replace('/\s+/u', ' ', trim($question)) ?? $question),
            $instruction,
            array_map(static fn (AnswerSource $source): array => [$source->title, $source->url, $source->content], $sources),
        ]), self::class);
    }
}
