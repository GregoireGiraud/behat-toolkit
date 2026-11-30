<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp;

use GuzzleHttp\Psr7\Request;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\ResponseInterface;

final class McpClient
{
    private ?string $version = null;
    private ?string $sessionId = null;
    private int $nextId = 1;

    /** @param array<string, string> $headers */
    public function __construct(
        private readonly ClientInterface $http,
        private readonly string $endpoint,
        private readonly array $headers = [],
        private readonly string $protocolVersion = '2025-11-25',
    ) {
    }

    public function initialize(): McpResponse
    {
        $response = $this->post('initialize', (object) [
            'protocolVersion' => $this->protocolVersion,
            'capabilities' => new \stdClass(),
            'clientInfo' => (object) ['name' => 'Behat MCP', 'version' => '1.0.0'],
        ]);
        $version = $response->message->result->protocolVersion ?? null;
        if (200 !== $response->http->getStatusCode() || !\is_string($version)) {
            return $response;
        }

        if ($version !== $this->protocolVersion) {
            throw new \RuntimeException('Unsupported MCP protocol version: '.$version);
        }

        $this->version = $version;
        $this->sessionId = $response->http->getHeaderLine('Mcp-Session-Id') ?: null;
        $notification = $this->post('notifications/initialized', new \stdClass(), notification: true);
        if (202 !== $notification->http->getStatusCode()) {
            throw new \RuntimeException('MCP server rejected notifications/initialized.');
        }

        return $response;
    }

    public function request(string $method, \stdClass $params = new \stdClass()): McpResponse
    {
        if (null === $this->version) {
            $initialization = $this->initialize();
            if (null === $this->version) {
                return $initialization;
            }
        }

        return $this->post($method, $params);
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

    private function post(string $method, \stdClass $params, bool $notification = false): McpResponse
    {
        $id = $notification ? null : $this->nextId++;
        $message = ['jsonrpc' => '2.0', 'method' => $method, 'params' => $params];
        if (null !== $id) {
            $message['id'] = $id;
        }

        $response = $this->http->sendRequest(new Request(
            'POST',
            $this->endpoint,
            $this->requestHeaders() + ['Content-Type' => 'application/json'],
            json_encode($message, \JSON_THROW_ON_ERROR),
        ));

        return new McpResponse($response, null === $id ? null : $this->readMessage($response, $id));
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
            $body->close();
        }

        throw new \RuntimeException('MCP event stream ended before the JSON-RPC response arrived.');
    }
}
