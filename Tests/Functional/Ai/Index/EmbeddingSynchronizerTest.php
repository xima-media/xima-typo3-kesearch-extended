<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai\Index;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingRepository;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchema;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingSchemaException;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\HashEmbeddingProvider;

final class EmbeddingSynchronizerTest extends FunctionalTestCase
{
    use EmbeddingIndexTrait;

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->skipWithoutVectorSupport();
    }

    #[Test]
    public function embedsEveryRecordWithItsModel(): void
    {
        $library = $this->createIndexRecord('Library', 'The library lends books and games.');
        $pool = $this->createIndexRecord('Swimming pool', 'The pool opens at seven.');

        $result = $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        self::assertSame(2, $result->embedded);
        self::assertSame([], $result->failures);
        self::assertSame(8, $this->get(EmbeddingSchema::class)->vectorColumnDimensions());
        foreach ([$library, $pool] as $uid) {
            $chunks = $this->storedChunks($uid);
            self::assertCount(1, $chunks);
            self::assertSame('demo-model', $chunks[0]['model']);
            self::assertCount(8, $chunks[0]['vector']);
        }
    }

    #[Test]
    public function aSecondRunCalculatesNothing(): void
    {
        $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        $provider = new HashEmbeddingProvider();
        $result = $this->synchronizer($provider)->synchronise();

        self::assertSame([], $provider->embeddedTexts);
        self::assertSame(0, $result->embedded);
        self::assertSame(1, $result->unchanged);
    }

    #[Test]
    public function onlyChangedRecordsAreCalculatedAgain(): void
    {
        $library = $this->createIndexRecord('Library', 'The library lends books and games.');
        $pool = $this->createIndexRecord('Swimming pool', 'The pool opens at seven.');
        $town = $this->createIndexRecord('Town hall', 'The town hall is closed on Mondays.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();
        $before = $this->storedChunks($pool);

        $this->updateIndexRecord($library, 'Library', 'The library lends books, games and films.');
        $this->updateIndexRecord($pool, 'Outdoor pool', 'The pool opens at seven.');
        $provider = new HashEmbeddingProvider();
        $result = $this->synchronizer($provider)->synchronise();

        self::assertSame(
            ["Library\n\nThe library lends books, games and films.", "Outdoor pool\n\nThe pool opens at seven."],
            $provider->embeddedTexts,
        );
        self::assertSame(1, $result->unchanged);
        self::assertNotSame($before, $this->storedChunks($pool));
        self::assertCount(1, $this->storedChunks($town));
    }

    #[Test]
    public function allCalculatesUnchangedRecordsToo(): void
    {
        $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        $result = $this->synchronizer(new HashEmbeddingProvider())->synchronise(true);

        self::assertSame(1, $result->embedded);
    }

    #[Test]
    public function aShorterTextRemovesTheChunksItNoLongerHas(): void
    {
        $uid = $this->createIndexRecord('Annual report', str_repeat('The town planted new trees in every district. ', 200));
        $result = $this->synchronizer(new HashEmbeddingProvider())->synchronise();
        self::assertGreaterThan(3, $result->chunks);
        self::assertSame(range(0, $result->chunks - 1), array_column($this->storedChunks($uid), 'chunk'));

        $this->updateIndexRecord($uid, 'Annual report', 'The report is online now.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        self::assertCount(1, $this->storedChunks($uid));
    }

    #[Test]
    public function embeddingsOfDeletedRecordsAndOtherModelsAreRemoved(): void
    {
        $library = $this->createIndexRecord('Library', 'The library lends books and games.');
        $pool = $this->createIndexRecord('Swimming pool', 'The pool opens at seven.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();
        $this->get(ConnectionPool::class)
            ->getConnectionForTable(EmbeddingRepository::INDEX_TABLE)
            ->delete(EmbeddingRepository::INDEX_TABLE, ['uid' => $library]);

        $provider = new HashEmbeddingProvider(model: 'other-model');
        $result = $this->synchronizer($provider)->synchronise();

        self::assertSame(2, $result->removed);
        self::assertSame([], $this->storedChunks($library));
        self::assertSame('other-model', $this->storedChunks($pool)[0]['model']);
    }

    #[Test]
    public function aRefusedRecordIsReportedAndTriedAgainNextTime(): void
    {
        $refused = $this->createIndexRecord('Secret', 'A text the provider refuses.');
        $library = $this->createIndexRecord('Library', 'The library lends books and games.');

        $result = $this->synchronizer(new HashEmbeddingProvider(failingText: 'refuses'))->synchronise();

        self::assertSame([$refused => 'The provider refused the text.'], $result->failures);
        self::assertFalse($result->aborted);
        self::assertCount(1, $this->storedChunks($library));
        self::assertSame(1, $this->synchronizer(new HashEmbeddingProvider())->synchronise()->embedded);
    }

    #[Test]
    public function stopsWhenTheProviderFailsRepeatedly(): void
    {
        for ($i = 1; $i <= 6; $i++) {
            $this->createIndexRecord('Page ' . $i, 'Unreachable provider');
        }
        $this->createIndexRecord('Library', 'The library lends books and games.');

        $result = $this->synchronizer(new HashEmbeddingProvider(failingText: 'Unreachable'))->synchronise();

        self::assertTrue($result->aborted);
        self::assertCount(5, $result->failures);
        self::assertSame(0, $result->embedded);
    }

    #[Test]
    public function aRecordWithoutTextLosesItsEmbedding(): void
    {
        $uid = $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        $this->updateIndexRecord($uid, '', " \n ");
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        self::assertSame([], $this->storedChunks($uid));
    }

    #[Test]
    public function otherDimensionsAreRefusedBeforeAnythingChanges(): void
    {
        $uid = $this->createIndexRecord('Library', 'The library lends books and games.');
        $this->synchronizer(new HashEmbeddingProvider())->synchronise();

        try {
            $this->synchronizer(new HashEmbeddingProvider(12, 'other-model'))->synchronise();
            self::fail('Embeddings with other dimensions were accepted.');
        } catch (EmbeddingSchemaException $exception) {
            self::assertSame(1798200003, $exception->getCode());
        }

        self::assertSame(8, $this->get(EmbeddingSchema::class)->vectorColumnDimensions());
        self::assertSame('demo-model', $this->storedChunks($uid)[0]['model']);
    }
}
