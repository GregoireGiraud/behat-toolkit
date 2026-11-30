<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class NetworkTest extends TestCase
{
    public function testStandaloneBehatScenariosOverHttp(): void
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($listener);
        $address = stream_socket_get_name($listener, false);
        fclose($listener);
        self::assertIsString($address);

        $server = new Process([\PHP_BINARY, '-S', $address, __DIR__.'/network/router.php']);
        $server->start();
        try {
            self::assertTrue($server->waitUntil(static fn (string $type, string $output): bool => str_contains($output, 'started')));
            $behat = new Process(
                [\PHP_BINARY, dirname(__DIR__).'/vendor/bin/behat', '--config', __DIR__.'/network/behat.php', '--strict', '--no-interaction'],
                env: ['MCP_FIXTURE_ENDPOINT' => 'http://'.$address.'/mcp'],
            );
            $behat->run();
            self::assertSame(0, $behat->getExitCode(), $behat->getOutput().$behat->getErrorOutput().$server->getErrorOutput());
        } finally {
            $server->stop();
        }
    }
}
