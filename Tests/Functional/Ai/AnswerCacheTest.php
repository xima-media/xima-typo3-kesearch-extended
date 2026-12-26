<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerCache;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;

final class AnswerCacheTest extends FunctionalTestCase
{
    use SiteTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    #[Test]
    public function storesAnswersInTheRegisteredCache(): void
    {
        $site = $this->createSite('answer-cache', 1, []);
        $request = (new ServerRequest('https://answer-cache.example.com/'))
            ->withAttribute('site', $site)
            ->withAttribute('language', $site->getDefaultLanguage());
        $cache = $this->get(AnswerCache::class);

        $cache->set($request, 'When are you open?', 'Answer briefly.', [], 'Daily.');

        self::assertSame('Daily.', $cache->get($request, 'When are you open?', 'Answer briefly.', []));
        self::assertNull($cache->get($request->withAttribute('language', $site->getLanguageById(1)), 'When are you open?', 'Answer briefly.', []));
    }
}
