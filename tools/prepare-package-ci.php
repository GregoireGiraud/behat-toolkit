<?php

declare(strict_types=1);

$package = $argv[1] ?? '';
if (!in_array($package, ['behat-scenario-variables', 'behat-mcp-extension', 'behat-symfony-testing'], true)) {
    throw new InvalidArgumentException('Expected a toolkit package name.');
}

$path = __DIR__.'/../packages/'.$package;
$manifest = json_decode(file_get_contents($path.'/composer.json'), true, flags: JSON_THROW_ON_ERROR);
$manifest['repositories'][] = [
    'type' => 'path',
    'url' => '../behat-*',
    'options' => ['versions' => [
        'ggiraud/behat-scenario-variables' => '0.1.0',
        'ggiraud/behat-mcp-extension' => '0.1.0',
        'ggiraud/behat-symfony-testing' => '0.1.0',
    ]],
];

file_put_contents($path.'/composer.ci.json', json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL);
