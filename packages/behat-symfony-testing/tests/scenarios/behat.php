<?php

declare(strict_types=1);

use Behat\Config\Config;
use Behat\Config\Extension;
use Behat\Config\Profile;
use Behat\Config\Suite;
use DAMA\DoctrineTestBundle\Behat\ServiceContainer\DoctrineExtension;
use FriendsOfBehat\SymfonyExtension\ServiceContainer\SymfonyExtension;
use Ggiraud\BehatMcp\McpContext;
use Ggiraud\BehatSymfony\AuthenticationContext;
use Ggiraud\BehatSymfony\RestContext;
use Imbo\BehatApiExtension\ServiceContainer\BehatApiExtension;

require_once __DIR__.'/ScenarioKernel.php';

return new Config()->withProfile(
    new Profile('default')
        ->withExtension(new Extension(SymfonyExtension::class, [
            'kernel' => ['class' => ScenarioKernel::class, 'environment' => 'test'],
        ]))
        ->withExtension(new Extension(DoctrineExtension::class))
        ->withExtension(new Extension(BehatApiExtension::class, ['apiClient' => ['base_uri' => 'http://localhost']]))
        ->withSuite(new Suite('lifecycle')->withPaths(__DIR__.'/lifecycle.feature')->withContexts(
            AuthenticationContext::class,
            RestContext::class,
            McpContext::class,
            ScenarioAssertionsContext::class,
        )),
);
