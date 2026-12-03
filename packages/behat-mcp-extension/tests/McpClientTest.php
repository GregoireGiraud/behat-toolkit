<?php

declare(strict_types=1);

use Ggiraud\BehatMcp\McpClient;
use Ggiraud\BehatMcp\McpInitializationException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;

final class McpClientTest extends TestCase
{
    public function testALegacyRequestRetriesInitializationAfterTheNotificationIsRefused(): void
    {
        $handler = HandlerStack::create(new MockHandler([
            $this->initializeResponse(1, 'refused'),
            new Response(403),
            $this->initializeResponse(2, 'accepted'),
            new Response(202),
            new Response(200, ['Content-Type' => 'application/json'], '{"jsonrpc":"2.0","id":3,"result":{"tools":[]}}'),
        ]));
        $requests = [];
        $handler->push(Middleware::history($requests));
        $client = new McpClient(new Client(['handler' => $handler]), 'http://localhost/mcp', protocolVersion: '2025-11-25');

        try {
            $client->request('tools/list');
            self::fail('The failed notification should block the operation.');
        } catch (McpInitializationException $exception) {
            self::assertSame(403, $exception->response?->http->getStatusCode());
        }

        self::assertCount(2, $requests);
        self::assertSame('refused', $requests[1]['request']->getHeaderLine('Mcp-Session-Id'));
        self::assertSame([], $client->request('tools/list')->result()->tools);
        self::assertCount(5, $requests);
        self::assertFalse($requests[2]['request']->hasHeader('Mcp-Session-Id'));
        self::assertFalse($requests[2]['request']->hasHeader('MCP-Protocol-Version'));
        self::assertSame('accepted', $requests[4]['request']->getHeaderLine('Mcp-Session-Id'));
    }

    public function testMalformedLegacyInitializeResponseIsNotAnOperationResponse(): void
    {
        $handler = new MockHandler([$this->initializeResponse(99, 'wrong-id')]);
        $client = new McpClient(new Client(['handler' => HandlerStack::create($handler)]), 'http://localhost/mcp', protocolVersion: '2025-11-25');

        $this->expectException(McpInitializationException::class);
        $this->expectExceptionMessage('Invalid MCP initialization response.');

        $client->request('tools/list');
    }

    public function testListsEveryPageAndPassesTheCursorToTheNextRequest(): void
    {
        $handler = HandlerStack::create(new MockHandler([
            $this->toolPage(1, 'first', 'page-two'),
            $this->toolPage(2, 'second'),
        ]));
        $requests = [];
        $handler->push(Middleware::history($requests));
        $client = new McpClient(new Client(['handler' => $handler]), 'http://localhost/mcp');

        self::assertSame(['first', 'second'], array_column($client->listTools(), 'name'));
        self::assertCount(2, $requests);
        self::assertSame('page-two', json_decode((string) $requests[1]['request']->getBody(), flags: JSON_THROW_ON_ERROR)->params->cursor);
    }

    public function testRejectsARepeatedCursor(): void
    {
        $handler = new MockHandler([
            $this->toolPage(1, 'first', 'repeated'),
            $this->toolPage(2, 'second', 'repeated'),
        ]);
        $client = new McpClient(new Client(['handler' => HandlerStack::create($handler)]), 'http://localhost/mcp');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid or repeated MCP tools cursor.');
        $client->listTools();
    }

    private function toolPage(int $id, string $name, ?string $cursor = null): Response
    {
        $result = ['tools' => [['name' => $name, 'inputSchema' => ['type' => 'object']]]];
        if (null !== $cursor) {
            $result['nextCursor'] = $cursor;
        }

        return new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'jsonrpc' => '2.0', 'id' => $id, 'result' => $result,
        ], JSON_THROW_ON_ERROR));
    }

    private function initializeResponse(int $id, string $session): Response
    {
        return new Response(200, ['Content-Type' => 'application/json', 'Mcp-Session-Id' => $session], json_encode([
            'jsonrpc' => '2.0', 'id' => $id, 'result' => ['protocolVersion' => '2025-11-25'],
        ], JSON_THROW_ON_ERROR));
    }
}
