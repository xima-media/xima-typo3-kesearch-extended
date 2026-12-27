<?php

declare(strict_types=1);

use B13\Aim\Ai;
use B13\Aim\Governance\PrivacyLevel;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use TYPO3\CMS\Reports\StatusProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimAnswerGenerator;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimClient;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimClientInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimSynonymSuggester;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\AnswerGeneratorInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Answer\UnavailableAnswerGenerator;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Index\EmbeddingStatusProvider;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\SynonymSuggesterInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Synonym\UnavailableSynonymSuggester;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;

/**
 * b13/aim is optional. Classes in Classes/Ai/Aim are only registered when AiM's own
 * services are in the container: an installed but inactive package (for example in a
 * functional test that does not load it) has autoloadable classes but no services.
 * AiM is a suggestion of this extension, so its services are loaded before these.
 *
 * Visitor queries get an own embedding provider, autowired by the argument name
 * $visitorEmbeddingProvider, whose requests AiM logs without their text.
 *
 * typo3/cms-reports is optional too, and its interface is needed to load the status.
 */
return static function (ContainerConfigurator $configurator, ContainerBuilder $container): void {
    $services = $configurator->services();
    $services->defaults()->autowire()->autoconfigure();
    $visitorEmbeddingProvider = EmbeddingProviderInterface::class . ' $visitorEmbeddingProvider';

    if (interface_exists(StatusProviderInterface::class)) {
        $services->set(EmbeddingStatusProvider::class);
    }

    if (!$container->hasDefinition(Ai::class)) {
        $services->alias(EmbeddingProviderInterface::class, UnavailableEmbeddingProvider::class)->public();
        $services->alias($visitorEmbeddingProvider, UnavailableEmbeddingProvider::class);
        $services->alias(AnswerGeneratorInterface::class, UnavailableAnswerGenerator::class)->public();
        $services->alias(SynonymSuggesterInterface::class, UnavailableSynonymSuggester::class)->public();
        return;
    }

    $services->set(AimAnswerGenerator::class);
    $services->alias(AnswerGeneratorInterface::class, AimAnswerGenerator::class)->public();

    $services->set(AimSynonymSuggester::class);
    $services->alias(SynonymSuggesterInterface::class, AimSynonymSuggester::class)->public();

    $services->set(AimClient::class)->arg('$privacyLevel', null);
    $services->alias(AimClientInterface::class, AimClient::class);
    $services->set(AimEmbeddingProvider::class);
    $services->alias(EmbeddingProviderInterface::class, AimEmbeddingProvider::class)->public();

    $services->set('xima_typo3_kesearch_extended.visitor_aim_client', AimClient::class)
        ->arg('$privacyLevel', PrivacyLevel::Reduced)
        ->arg('$fallbackAllowed', false);
    $services->set('xima_typo3_kesearch_extended.visitor_embedding_provider', AimEmbeddingProvider::class)
        ->arg('$client', service('xima_typo3_kesearch_extended.visitor_aim_client'));
    $services->alias($visitorEmbeddingProvider, 'xima_typo3_kesearch_extended.visitor_embedding_provider');
};
