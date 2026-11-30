<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

final class ScenarioLifecycleTest extends TestCase
{
    public function testBehatRollsBackRestAndMcpWritesAndIsolatesVariables(): void
    {
        $directory = sys_get_temp_dir().'/behat-lifecycle-'.bin2hex(random_bytes(6));
        $filesystem = new Filesystem();
        $filesystem->mkdir($directory);
        try {
            $database = new PDO('sqlite:'.$directory.'/markers.sqlite');
            $database->exec('CREATE TABLE markers (id INTEGER PRIMARY KEY, label TEXT NOT NULL)');
            $behat = new Process([
                PHP_BINARY, dirname(__DIR__).'/vendor/bin/behat', '--config', __DIR__.'/scenarios/behat.php', '--strict', '--no-interaction',
            ], env: ['BEHAT_LIFECYCLE_DIRECTORY' => $directory]);

            $behat->run();

            self::assertSame(0, $behat->getExitCode(), $behat->getOutput().$behat->getErrorOutput());
            self::assertSame(0, $database->query('SELECT COUNT(*) FROM markers')->fetchColumn());
        } finally {
            $filesystem->remove($directory);
        }
    }
}
