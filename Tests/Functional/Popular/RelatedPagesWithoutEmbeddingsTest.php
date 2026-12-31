<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Popular;

use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Log\LogLevel;
use TYPO3\CMS\Core\Log\Writer\FileWriter;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Configuration\FeatureSettings;
use Xima\XimaTypo3KesearchExtended\Popular\RelatedPagesProcessor;

/**
 * No embeddings were ever calculated, so the vector column does not exist. This
 * runs on every database, also on those without vectors.
 */
final class RelatedPagesWithoutEmbeddingsTest extends FunctionalTestCase
{
    use MostSearchedSiteTrait;

    private const BASE = 'https://related.example.com/';

    protected array $testExtensionsToLoad = [
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
        'LOG' => [
            'Xima' => [
                'writerConfiguration' => [
                    LogLevel::WARNING => [
                        FileWriter::class => ['logFileInfix' => 'related'],
                    ],
                ],
            ],
        ],
    ];

    #[Test]
    public function showsTheEditorialLinksWithoutAWarning(): void
    {
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/most-searched.csv');
        $this->getConnectionPool()->getConnectionForTable('tt_content')->update(
            'tt_content',
            ['CType' => RelatedPagesProcessor::CONTENT_TYPE, 'tx_ximatypo3kesearchextended_pages' => '4,3'],
            ['uid' => 1],
        );
        $this->writeSite('main', 1, self::BASE, [FeatureSettings::RELATED_STARTING_POINTS => '20']);

        self::assertSame(['Castle museum', 'Harbour tour'], $this->links(self::BASE . 'search'));
        $logged = array_map(file_get_contents(...), glob(Environment::getVarPath() . '/log/typo3_related_*.log') ?: []);
        self::assertSame('', implode('', $logged));
    }
}
