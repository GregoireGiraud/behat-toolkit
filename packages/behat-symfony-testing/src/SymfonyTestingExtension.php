<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Behat\Behat\Context\ServiceContainer\ContextExtension;
use Behat\Testwork\ServiceContainer\Extension;
use Behat\Testwork\ServiceContainer\ExtensionManager;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;
use Symfony\Component\Config\Definition\Builder\ArrayNodeDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

final class SymfonyTestingExtension implements Extension
{
    #[\Override]
    public function getConfigKey(): string
    {
        return 'symfony_testing';
    }

    #[\Override]
    public function initialize(ExtensionManager $extensionManager): void
    {
    }

    #[\Override]
    public function configure(ArrayNodeDefinition $builder): void
    {
    }

    /** @param array<string, mixed> $config */
    #[\Override]
    public function load(ContainerBuilder $container, array $config): void
    {
        $container->register(KernelContextInitializer::class)
            ->setArgument(0, new Reference(SymfonyExtension::KERNEL_ID))
            ->addTag(ContextExtension::INITIALIZER_TAG, ['priority' => 100]);
    }

    #[\Override]
    public function process(ContainerBuilder $container): void
    {
    }
}
