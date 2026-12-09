<?php

declare(strict_types=1);

use GGiraud\BehatMcp\McpClient;
use GGiraud\BehatSymfony\BehatSymfonyTestingBundle;
use GGiraud\BehatSymfony\KernelHttpClient;
use GGiraud\BehatSymfony\RestContext;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;

require $argv[1];

if (class_exists(McpClient::class) || interface_exists(ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface::class)) {
    throw new RuntimeException('Run this smoke test without the optional MCP and API Platform dependencies.');
}

$kernel = new class('test', true) extends Kernel {
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new BehatSymfonyTestingBundle();
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', ['test' => true]);
        $container->services()
            ->alias('toolkit.rest', RestContext::class)->public()
            ->alias('toolkit.http', KernelHttpClient::class)->public();
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir().'/behat-toolkit-smoke-'.getmypid();
    }
};

$kernel->boot();
$container = $kernel->getContainer();
if (!$container->get('toolkit.rest') instanceof RestContext || !$container->get('toolkit.http') instanceof KernelHttpClient) {
    throw new RuntimeException('The standalone Symfony bundle did not provide the REST context and client.');
}
