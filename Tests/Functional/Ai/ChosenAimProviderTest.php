<?php

declare(strict_types=1);

namespace Xima\XimaTypo3KesearchExtended\Tests\Functional\Ai;

use B13\Aim\Ai;
use B13\Aim\Registry\AiProviderRegistry;
use PHPUnit\Framework\Attributes\RequiresMethod;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingFailedException;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Tests\Functional\Fixtures\RecordingEmbeddingProvider;

#[RequiresMethod(Ai::class, 'embed')]
final class ChosenAimProviderTest extends FunctionalTestCase
{
    protected array $coreExtensionsToLoad = [
        'typo3/cms-backend',
    ];

    protected array $testExtensionsToLoad = [
        'b13/aim',
        'tpwd/ke_search',
        'xima/xima-typo3-kesearch-extended',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'xima_typo3_kesearch_extended' => [
                'aimProvider' => 'chosen',
                'embeddingModel' => 'demo-model',
                'embeddingDimensions' => '3',
            ],
        ],
    ];

    private RecordingEmbeddingProvider $chosen;

    private RecordingEmbeddingProvider $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->chosen = new RecordingEmbeddingProvider();
        $this->other = new RecordingEmbeddingProvider();
        $registry = $this->get(AiProviderRegistry::class);
        $registry->addProvider($this->chosen->manifest('chosen'));
        $registry->addProvider($this->other->manifest('other'));
        $this->createConfiguration('other', isDefault: true);
    }

    #[Test]
    public function embeddingsUseTheChosenProvider(): void
    {
        $this->createConfiguration('chosen', isDefault: false);

        $this->get(EmbeddingProviderInterface::class)->embed('text');

        self::assertCount(1, $this->chosen->requests);
        self::assertSame([], $this->other->requests);
    }

    #[Test]
    public function withoutAConfigurationOfTheChosenProviderNoOtherProviderIsAsked(): void
    {
        try {
            $this->get(EmbeddingProviderInterface::class)->embed('text');
            self::fail('Embedding without a configuration of the chosen provider succeeded.');
        } catch (EmbeddingFailedException) {
        }

        self::assertSame([], $this->other->requests);
    }

    #[Test]
    public function aFailingChosenProviderIsNotReplacedByAnother(): void
    {
        $this->createConfiguration('chosen', isDefault: false);
        $this->chosen->failing = true;

        try {
            $this->get(EmbeddingProviderInterface::class)->embed('text');
            self::fail('Embedding with a failing provider succeeded.');
        } catch (EmbeddingFailedException) {
        }

        self::assertCount(1, $this->chosen->requests);
        self::assertSame([], $this->other->requests);
    }

    #[Test]
    public function withoutAChosenProviderAimChooses(): void
    {
        $this->createConfiguration('chosen', isDefault: false);
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['xima_typo3_kesearch_extended']['aimProvider'] = '';

        $this->get(EmbeddingProviderInterface::class)->embed('text');

        self::assertCount(1, $this->other->requests);
        self::assertSame([], $this->chosen->requests);
    }

    private function createConfiguration(string $provider, bool $isDefault): void
    {
        $this->getConnectionPool()->getConnectionForTable('tx_aim_configuration')->insert('tx_aim_configuration', [
            'pid' => 0,
            'ai_provider' => $provider,
            'title' => $provider,
            'model' => 'demo-model',
            'default' => $isDefault ? 1 : 0,
            'rerouting_allowed' => 1,
            'accepts_rerouted_requests' => 1,
        ]);
    }
}
