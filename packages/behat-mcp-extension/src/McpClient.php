<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp;

use GuzzleHttp\Psr7\Request;
use Mcp\Client\Stateless\HeaderFactory;
use Mcp\Client\Stateless\RequestEnvelope;
use Mcp\Client\Stateless\ToolCatalog;
use Mcp\Schema\ClientCapabilities;
use Mcp\Schema\Enum\ProtocolVersion;
use Mcp\Schema\Implementation;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

final class McpClient
{
    private readonly ProtocolVersion $protocolVersion;
    private readonly ?RequestEnvelope $envelope;
    private ToolCatalog $tools;
    private ?string $version = null;
    private ?string $sessionId = null;
    private int $nextId = 1;

    /** @param array<string, string> $headers */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $endpoint,
        private readonly array $headers = [],
        string $protocolVersion = '2026-07-28',
    ) {
        $this->protocolVersion = ProtocolVersion::from($protocolVersion);
        $this->envelope = $this->protocolVersion->isModern()
            ? new RequestEnvelope($this->protocolVersion, new ClientCapabilities(), new Implementation('Behat MCP', '1.0.0'))
            : null;
        $this->tools = new ToolCatalog();
    }

    public function initialize(): McpResponse
    {
        if ($this->envelope) {
            throw new \LogicException('Use server/discover with MCP '.$this->protocolVersion->value.'.');
        }

        if ($this->version) {
            $this->close();
        }
        $response = $this->post('initialize', (object) [
            'protocolVersion' => $this->protocolVersion->value,
            'capabilities' => new \stdClass(),
            'clientInfo' => (object) ['name' => 'Behat MCP', 'version' => '1.0.0'],
        ]);
        $version = $response->message->result->protocolVersion ?? null;
        if (200 !== $response->http->getStatusCode() || !\is_string($version)) {
            return $response;
        }

        if ($version !== $this->protocolVersion->value) {
            throw new McpInitializationException('Unsupported MCP protocol version: '.$version, $response);
        }

        $sessionId = $response->http->getHeaderLine('Mcp-Session-Id') ?: null;
        $headers = ['MCP-Protocol-Version' => $version];
        if (null !== $sessionId) {
            $headers['Mcp-Session-Id'] = $sessionId;
        }
        $notification = $this->post('notifications/initialized', notification: true, headers: $headers);
        if (202 !== $notification->http->getStatusCode()) {
            throw new McpInitializationException('MCP server rejected notifications/initialized.', $notification);
        }

        $this->version = $version;
        $this->sessionId = $sessionId;

        return $response;
    }

    public function usesModernProtocol(): bool
    {
        return null !== $this->envelope;
    }

    public function request(string $method, \stdClass $params = new \stdClass()): McpResponse
    {
        if (!$this->envelope && null === $this->version) {
            try {
                $initialization = $this->initialize();
            } catch (ClientExceptionInterface $exception) {
                throw new McpInitializationException('MCP initialization failed before '.$method.'.', previous: $exception);
            }

            if (null === $this->version) {
                throw new McpInitializationException('MCP initialization failed before '.$method.'.', $initialization);
            }
        }

        return $this->post($method, $params);
    }

    /** @return list<\stdClass> */
    public function listTools(): array
    {
        $tools = [];
        $cursors = [];
        $params = new \stdClass();
        while (true) {
            $response = $this->request('tools/list', $params);
            if (200 !== $response->http->getStatusCode()) {
                throw new \RuntimeException($response->diagnostic());
            }

            $result = $response->result();
            if (!\is_array($result->tools ?? null)) {
                throw new \RuntimeException('Expected a list of MCP tools.');
            }

            foreach ($result->tools as $tool) {
                if (!$tool instanceof \stdClass || !\is_string($tool->name ?? null) || !preg_match('/^[A-Za-z0-9_.-]{1,128}$/D', $tool->name)) {
                    throw new \RuntimeException('Invalid MCP tool name: '.json_encode($tool));
                }
                if (isset($tools[':'.$tool->name])) {
                    throw new \RuntimeException('Duplicate MCP tool: '.$tool->name);
                }

                $this->assertUsableTool($tool->name);
                $tools[':'.$tool->name] = $tool;
            }

            $cursor = $result->nextCursor ?? null;
            if (null === $cursor) {
                return array_values($tools);
            }

            if (!\is_string($cursor) || isset($cursors[$cursor])) {
                throw new \RuntimeException('Invalid or repeated MCP tools cursor.');
            }

            $cursors[$cursor] = true;
            $params->cursor = $cursor;
        }
    }

    public function close(): void
    {
        try {
            if (null !== $this->sessionId) {
                $response = $this->http->sendRequest(new Request('DELETE', $this->endpoint, $this->requestHeaders()));
                if (!\in_array($response->getStatusCode(), [200, 202, 204, 404, 405], true)) {
                    throw new \RuntimeException('MCP session termination returned HTTP '.$response->getStatusCode());
                }
            }
        } finally {
            $this->sessionId = null;
            $this->version = null;
            $this->nextId = 1;
            $this->tools = new ToolCatalog();
        }
    }

    /** @return array<string, string> */
    private function requestHeaders(): array
    {
        $headers = $this->headers + ['Accept' => 'application/json, text/event-stream'];
        if (null !== $this->version) {
            $headers['MCP-Protocol-Version'] = $this->version;
        }

        if (null !== $this->sessionId) {
            $headers['Mcp-Session-Id'] = $this->sessionId;
        }

        return $headers;
    }

    /** @param array<string, string> $headers */
    private function post(string $method, ?\stdClass $params = null, bool $notification = false, array $headers = []): McpResponse
    {
        $id = $notification ? null : $this->nextId++;
        $tool = 'tools/call' === $method ? $params->name ?? null : null;
        $operation = \is_string($tool) ? $method.' '.$tool : $method;
        $message = ['jsonrpc' => '2.0', 'method' => $method];
        if (null !== $params) {
            $message['params'] = $params;
        }
        if (null !== $id) {
            $message['id'] = $id;
        }

        if ($this->envelope) {
            $message['params'] = (array) ($params ?? new \stdClass());
            if (isset($message['params']['_meta'])) {
                $message['params']['_meta'] = (array) $message['params']['_meta'];
            }

            if (\is_string($tool)) {
                $this->assertUsableTool($tool);
            }
            $message = $this->envelope->stamp($message);
        }

        $body = json_encode($message, \JSON_THROW_ON_ERROR);
        if ($this->envelope) {
            $headers = new HeaderFactory($this->tools)->forMessage(json_decode($body, true, flags: \JSON_THROW_ON_ERROR), $this->protocolVersion);
        }
        $response = $this->http->sendRequest(new Request(
            'POST',
            $this->endpoint,
            $headers + $this->requestHeaders() + ['Content-Type' => 'application/json'],
            $body,
        ));

        try {
            $message = null === $id ? null : $this->readMessage($response, $id);
        } catch (\RuntimeException|\JsonException $exception) {
            if ('initialize' === $method) {
                throw new McpInitializationException('Invalid MCP initialization response.', new McpResponse($response, null, operation: $operation), $exception);
            }

            if (200 === $response->getStatusCode()) {
                throw $exception;
            }

            $message = null;
        }

        if ($this->envelope && 'tools/list' === $method && \is_array($message->result->tools ?? null)) {
            $this->tools->record(json_decode(json_encode($message->result->tools, \JSON_THROW_ON_ERROR), true, flags: \JSON_THROW_ON_ERROR));
        }

        return new McpResponse($response, $message, $id, $operation);
    }

    public function assertUsableTool(string $name): void
    {
        if ($this->tools->isRejected($name)) {
            throw new \RuntimeException('Invalid MCP tool definition for '.$name.': '.$this->tools->reasonFor($name));
        }
    }

    private function readMessage(ResponseInterface $response, int $id): ?\stdClass
    {
        $type = strtolower(trim(explode(';', $response->getHeaderLine('Content-Type'), 2)[0]));
        if ('text/event-stream' === $type) {
            return $this->readEvent($response, $id);
        }

        if ('application/json' !== $type) {
            return null;
        }

        $body = (string) $response->getBody();
        if ('' === $body && 200 !== $response->getStatusCode()) {
            return null;
        }

        $message = json_decode($body, false, flags: \JSON_THROW_ON_ERROR);
        if (!$message instanceof \stdClass) {
            throw new \RuntimeException('Expected a JSON object in the MCP HTTP response.');
        }

        if (200 === $response->getStatusCode() && ('2.0' !== ($message->jsonrpc ?? null) || $id !== ($message->id ?? null))) {
            throw new \RuntimeException('Unexpected JSON-RPC version or response ID.');
        }

        return $message;
    }

    private function readEvent(ResponseInterface $response, int $id): \stdClass
    {
        $body = $response->getBody();
        $line = '';
        $data = [];
        try {
            while (!$body->eof()) {
                $chunk = $body->read(1);
                if ('' === $chunk) {
                    throw new \RuntimeException('MCP event stream stopped delivering bytes.');
                }

                if ("\n" !== $chunk) {
                    $line .= $chunk;
                    continue;
                }

                $line = rtrim($line, "\r");
                if ('' === $line && $data) {
                    $event = json_decode(implode("\n", $data), false, flags: \JSON_THROW_ON_ERROR);
                    if ($event instanceof \stdClass && $id === ($event->id ?? null) && '2.0' === ($event->jsonrpc ?? null)) {
                        return $event;
                    }

                    $data = [];
                } elseif (str_starts_with($line, 'data:')) {
                    $value = substr($line, 5);
                    $data[] = str_starts_with($value, ' ') ? substr($value, 1) : $value;
                }

                $line = '';
            }
        } finally {
            if (200 === $response->getStatusCode() || !$body->isSeekable()) {
                $body->close();
            }
        }

        throw new \RuntimeException('MCP event stream ended before the JSON-RPC response arrived.');
    }
}
