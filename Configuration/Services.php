<?php

declare(strict_types=1);

use B13\Aim\Ai;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimClient;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimClientInterface;
use Xima\XimaTypo3KesearchExtended\Ai\Aim\AimEmbeddingProvider;
use Xima\XimaTypo3KesearchExtended\Ai\EmbeddingProviderInterface;
use Xima\XimaTypo3KesearchExtended\Ai\UnavailableEmbeddingProvider;

/**
 * b13/aim is optional. Classes in Classes/Ai/Aim are only registered when AiM's own
 * services are in the container: an installed but inactive package (for example in a
 * functional test that does not load it) has autoloadable classes but no services.
 * AiM is a suggestion of this extension, so its services are loaded before these.
 */
return static function (ContainerConfigurator $configurator, ContainerBuilder $container): void {
    $services = $configurator->services();
    $services->defaults()->autowire()->autoconfigure();

    if (!$container->hasDefinition(Ai::class)) {
        $services->alias(EmbeddingProviderInterface::class, UnavailableEmbeddingProvider::class)->public();
        return;
    }

    $services->set(AimClient::class);
    $services->alias(AimClientInterface::class, AimClient::class);
    $services->set(AimEmbeddingProvider::class);
    $services->alias(EmbeddingProviderInterface::class, AimEmbeddingProvider::class)->public();
};
