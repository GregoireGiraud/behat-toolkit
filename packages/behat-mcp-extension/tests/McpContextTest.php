<?php

declare(strict_types=1);

use Ggiraud\BehatMcp\McpClient;
use Ggiraud\BehatMcp\McpContext;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class McpContextTest extends TestCase
{
    public function testScalarAssertionPreservesTheJsonType(): void
    {
        $context = $this->createContext($this->response(1, ['result' => [
            'resultType' => 'complete',
            'content' => [],
            'structuredContent' => ['count' => '1'],
        ]]));
        $context->callTool('read');
        $context->assertSuccessWithValue('"1"', '/count', 'structured content');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Expected 1, got "1".');
        $context->assertSuccessWithValue('1', '/count', 'structured content');
    }

    public function testScalarAssertionAcceptsNullAndRejectsAnArray(): void
    {
        $context = $this->createContext($this->response(1, ['result' => [
            'resultType' => 'complete',
            'content' => [],
            'structuredContent' => ['count' => null],
        ]]));
        $context->callTool('read');
        $context->assertSuccessWithValue('null', '/count', 'structured content');

        $this->expectException(InvalidArgumentException::class);
        $context->assertSuccessWithValue('[]', '/count', 'structured content');
    }

    /** @param array<string, mixed> $result */
    #[DataProvider('malformedModernResults')]
    public function testModernToolSuccessRequiresTheCompleteResultAndAContentArray(array $result, string $message): void
    {
        $context = $this->createContext($this->response(1, ['result' => $result]));
        $context->callTool('read');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $context->assertSuccess();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function malformedModernResults(): iterable
    {
        yield 'missing result type' => [['content' => []], 'Expected "complete", got null.'];
        yield 'incomplete result' => [['resultType' => 'input_required', 'content' => []], 'Expected "complete"'];
        yield 'missing content' => [['resultType' => 'complete'], 'Expected a JSON array'];
        yield 'content object' => [['resultType' => 'complete', 'content' => new stdClass()], 'Expected a JSON array'];
    }

    public function testLegacyAssertionsUseHttp200AndAllowResultsWithoutResultType(): void
    {
        $handler = new MockHandler([
            $this->response(1, ['result' => ['protocolVersion' => '2025-11-25']]),
            new Response(202),
            $this->response(2, ['result' => ['content' => [], 'structuredContent' => ['count' => 1]]]),
            $this->response(3, ['error' => ['code' => -32602, 'message' => 'Missing argument.']]),
        ]);
        $context = new McpContext(new McpClient(
            new Client(['handler' => HandlerStack::create($handler)]),
            'http://localhost/mcp',
            protocolVersion: '2025-11-25',
        ));
        $context->callTool('read');
        $context->assertSuccessWithValue('1', '/count', 'structured content');
        $context->callTool('requires_argument');
        $context->assertInvalidParameters();
        $this->addToAssertionCount(2);
    }

    /** @param array<string, mixed> $payload */
    #[DataProvider('malformedInvalidParametersResponses')]
    public function testInvalidParametersRequiresAJsonRpcErrorEnvelope(array $payload, string $message): void
    {
        $context = $this->createContext($this->response(1, $payload + [
            'error' => ['code' => -32602, 'message' => 'Missing argument.'],
        ], status: 400));
        $context->callTool('read');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage($message);
        $context->assertInvalidParameters();
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function malformedInvalidParametersResponses(): iterable
    {
        yield 'result as well as error' => [['result' => new stdClass()], 'Unexpected JSON Pointer: /result'];
        yield 'wrong protocol envelope' => [['jsonrpc' => '1.0'], 'Expected "2.0", got "1.0".'];
        yield 'wrong request ID' => [['id' => 2], 'Expected 1, got 2.'];
    }

    private function createContext(Response $response): McpContext
    {
        $client = new Client(['handler' => HandlerStack::create(new MockHandler([$response]))]);

        return new McpContext(new McpClient($client, 'http://localhost/mcp'));
    }

    /** @param array<string, mixed> $payload */
    private function response(int $id, array $payload, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], json_encode($payload + [
            'jsonrpc' => '2.0',
            'id' => $id,
        ], JSON_THROW_ON_ERROR));
    }
}
