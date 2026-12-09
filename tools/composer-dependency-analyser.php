<?php

declare(strict_types=1);

use ShipMonk\ComposerDependencyAnalyser\Config\Configuration;
use ShipMonk\ComposerDependencyAnalyser\Config\ErrorType;

$config = new Configuration();

if (basename(getcwd()) !== 'behat-symfony-testing') {
    return $config;
}

$optional = [ErrorType::DEV_DEPENDENCY_IN_PROD];

return $config
    ->ignoreUnknownFunctions(['Symfony\Component\DependencyInjection\Loader\Configurator\service'])
    ->ignoreErrorsOnPackage('friends-of-behat/symfony-extension', [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreErrorsOnPackage('symfony/browser-kit', [ErrorType::UNUSED_DEPENDENCY])
    ->ignoreErrorsOnPackageAndPath('ggiraud/behat-mcp-extension', 'src/BehatSymfonyTestingBundle.php', $optional)
    ->ignoreErrorsOnPackageAndPath('mcp/sdk', 'src/Command/ApiPlatformMcpCoverageCommand.php', $optional)
    ->ignoreErrorsOnPackageAndPath('mcp/sdk', 'src/Coverage/Mcp/FeatureCalls.php', $optional)
    ->ignoreErrorsOnPackageAndPath('api-platform/openapi', 'src/Command/ApiPlatformRestCoverageCommand.php', $optional)
    ->ignoreErrorsOnPackageAndPath('symfony/serializer', 'src/Command/ApiPlatformRestCoverageCommand.php', $optional)
    ->ignoreErrorsOnPackageAndPath('api-platform/metadata', 'src/Command', $optional)
    ->ignoreErrorsOnPackageAndPath('symfony/routing', 'src/Command', $optional);
