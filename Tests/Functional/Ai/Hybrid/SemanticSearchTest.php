<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Hybrid;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Embedding;
use Xima\XimaTypo3KesearchExtended\Ai\Hybrid\SemanticSearch;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index\EmbeddingIndexTrait;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Configuration\SiteTrait;

final class SemanticSearchTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;
    use SiteTrait;

    private const DIMENSIONS = 768;
    private const RECORDS = 1000;
    private const MODEL = 'demo-model';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    /**
     * @var array<int, list<float>>
     */
    private array $vectors = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
        $this->get(EmbeddingSchema::class)->ensureVectorColumn(self::DIMENSIONS);
        mt_srand(1);
        for ($i = 0; $i < self::RECORDS; $i++) {
            $uid = $this->createIndexRecord('Record', '');
            $this->vectors[$uid] = $this->randomVector();
            $this->get(EmbeddingRepository::class)->replaceChunks($uid, '', [new Embedding($this->vectors[$uid], self::MODEL)]);
        }
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_REQUEST']);
        parent::tearDown();
    }

    #[Test]
    public function theNearestRecordsComeFirst(): void
    {
        $search = $this->randomVector();
        $distances = array_map(fn (array $vector): float => $this->cosineDistance($search, $vector), $this->vectors);
        asort($distances);

        self::assertSame(
            array_slice(array_keys($distances), 0, 10),
            $this->get(SemanticSearch::class)->nearest(new Embedding($search, self::MODEL), '1=1', 10, 0.0),
        );
    }

    /**
     * Comparing a thousand chunks takes a few milliseconds when the search vector is
     * read once, and hundreds when the database reads it for every chunk again.
     */
    #[Test]
    public function aThousandChunksAreComparedQuickly(): void
    {
        $search = new Embedding($this->randomVector(), self::MODEL);
        $fastest = INF;
        for ($i = 0; $i < 3; $i++) {
            $start = hrtime(true);
            $this->get(SemanticSearch::class)->nearest($search, '1=1', 20, 0.0);
            $fastest = min($fastest, (hrtime(true) - $start) / 1e6);
        }

        self::assertLessThan(100, $fastest, sprintf('%.0f ms', $fastest));
    }

    #[Test]
    public function recordsBeyondTheMaximumDistanceAreLeftOut(): void
    {
        $uid = (int)array_key_first($this->vectors);
        $nearest = $this->get(SemanticSearch::class)->nearest(new Embedding($this->vectors[$uid], self::MODEL), '1=1', 10, 0.001);

        self::assertSame([$uid], $nearest);
    }

    #[Test]
    public function anOlderRecordWithNegativeSimilarityDoesNotMoveUp(): void
    {
        $search = $this->randomVector();
        $distances = array_map(fn (array $vector): float => $this->cosineDistance($search, $vector), $this->vectors);
        asort($distances);
        [$recent, $old] = array_slice(array_keys($distances), -2);
        self::assertGreaterThan(1, $distances[$recent]);

        $now = (int)$this->get(Context::class)->getPropertyFromAspect('date', 'timestamp');
        $connection = $this->getConnectionPool()->getConnectionForTable(EmbeddingRepository::INDEX_TABLE);
        $connection->update(EmbeddingRepository::INDEX_TABLE, ['type' => 'page', 'sortdate' => $now], ['uid' => $recent]);
        $connection->update(EmbeddingRepository::INDEX_TABLE, ['type' => 'page', 'sortdate' => $now - 100 * 86400], ['uid' => $old]);
        $this->setRequestSite($this->createSite('semantic-freshness', 1, [FeatureSettings::FRESHNESS_TYPES => ['page half-life=30']]));

        self::assertSame(
            [$recent, $old],
            $this->get(SemanticSearch::class)->nearest(
                new Embedding($search, self::MODEL),
                sprintf('%s.uid IN (%d, %d)', EmbeddingRepository::INDEX_TABLE, $recent, $old),
                2,
                0.0,
            ),
        );
    }

    /**
     * @return list<float>
     */
    private function randomVector(): array
    {
        $vector = [];
        for ($i = 0; $i < self::DIMENSIONS; $i++) {
            $vector[] = mt_rand() / mt_getrandmax() * 2 - 1;
        }

        return $vector;
    }

    /**
     * @param list<float> $a
     * @param list<float> $b
     */
    private function cosineDistance(array $a, array $b): float
    {
        $dot = 0.0;
        $lengthA = 0.0;
        $lengthB = 0.0;
        foreach ($a as $i => $value) {
            $dot += $value * $b[$i];
            $lengthA += $value * $value;
            $lengthB += $b[$i] * $b[$i];
        }

        return 1 - $dot / sqrt($lengthA * $lengthB);
    }
}
