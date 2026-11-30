<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony;

use Ggiraud\BehatMcp\McpClient;
use Ggiraud\BehatMcp\McpContext;
use Ggiraud\BehatMcp\McpDiscoveryContext;
use Ggiraud\BehatScenario\ScenarioVariables;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class BehatSymfonyTestingBundle extends AbstractBundle
{
    #[\Override]
    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->booleanNode('require_authentication_selection')->defaultTrue()->end()
                ->stringNode('authentication_header')->defaultValue('X-Email')->cannotBeEmpty()->end()
                ->stringNode('json_content_type')->defaultValue('application/ld+json')->cannotBeEmpty()->end()
                ->stringNode('patch_content_type')->defaultValue('application/merge-patch+json')->cannotBeEmpty()->end()
                ->stringNode('mcp_endpoint')->defaultNull()->end()
            ->end();
    }

    /**
     * @param array{
     *     require_authentication_selection: bool,
     *     authentication_header: string,
     *     json_content_type: string,
     *     patch_content_type: string,
     *     mcp_endpoint: string|null,
     * } $config
     */
    #[\Override]
    public function loadExtension(array $config, ContainerConfigurator $configurator, ContainerBuilder $container): void
    {
        $services = $configurator->services();
        $services->defaults()->autowire()->autoconfigure();
        $services->set(KernelHttpClient::class)
            ->arg('$kernel', service('kernel'))
            ->arg('$requireAuthenticationSelection', $config['require_authentication_selection'])
            ->arg('$authenticationHeader', $config['authentication_header']);
        $services->set(ScenarioVariables::class);
        $services->set(AuthenticationContext::class);
        $services->set(ClockContext::class);
        $services->set(RestContext::class)
            ->arg('$jsonContentType', $config['json_content_type'])
            ->arg('$patchContentType', $config['patch_content_type']);
        $services->set(TestHeaderAuthenticator::class)
            ->arg('$emailHeader', $config['authentication_header']);

        if (null !== $config['mcp_endpoint']) {
            if (!class_exists(McpClient::class)) {
                throw new \LogicException('The MCP endpoint requires ggiraud/behat-mcp-extension.');
            }

            $services->set(McpClient::class)
                ->arg('$http', service(KernelHttpClient::class))
                ->arg('$endpoint', $config['mcp_endpoint']);
            $services->set(McpContext::class);
            $services->set(McpDiscoveryContext::class);
        }
    }
}
