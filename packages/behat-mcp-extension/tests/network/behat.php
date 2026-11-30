<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use Ggiraud\BehatMcp\McpContext;
use Imbo\BehatApiExtension\ServiceContainer\BehatApiExtension;

$endpoint = getenv('MCP_FIXTURE_ENDPOINT') ?: throw new RuntimeException('MCP_FIXTURE_ENDPOINT is required.');

return new Config()->withProfile(
    new Profile('default')
        ->withExtension(new Extension(BehatApiExtension::class, ['apiClient' => ['base_uri' => $endpoint]]))
        ->withSuite(new Suite('authorized')->withPaths(__DIR__.'/../features/authorized.feature')->addContext(
            McpContext::class,
            ['endpoint' => $endpoint, 'headers' => ['Authorization' => 'Bearer fixture']],
        ))
        ->withSuite(new Suite('anonymous')->withPaths(__DIR__.'/../features/anonymous.feature')->addContext(
            McpContext::class,
            ['endpoint' => $endpoint],
        )),
);
