<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use Ggiraud\BehatMcp\McpClient;
use Ggiraud\BehatMcp\McpContext;
use Ggiraud\BehatMcp\McpDiscoveryContext;
use GuzzleHttp\Client;
use Imbo\BehatApiExtension\ServiceContainer\BehatApiExtension;

$endpoint = getenv('MCP_FIXTURE_ENDPOINT') ?: throw new RuntimeException('MCP_FIXTURE_ENDPOINT is required.');

$http = new Client(['timeout' => 10, 'stream' => true]);
$authorized = new McpClient($http, $endpoint, ['Authorization' => 'Bearer fixture']);

return new Config()->withProfile(
    new Profile('default')
        ->withExtension(new Extension(BehatApiExtension::class, ['apiClient' => ['base_uri' => $endpoint]]))
        ->withSuite(new Suite('authorized')
            ->withPaths(__DIR__.'/../features/authorized.feature')
            ->addContext(McpContext::class, ['client' => $authorized])
            ->addContext(McpDiscoveryContext::class, ['client' => $authorized]))
        ->withSuite(new Suite('anonymous')
            ->withPaths(__DIR__.'/../features/anonymous.feature')
            ->addContext(McpContext::class, ['client' => new McpClient($http, $endpoint)])),
);
