<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp;

use Psr\Http\Message\ResponseInterface;

final readonly class McpResponse
{
    public function __construct(
        public ResponseInterface $http,
        public ?\stdClass $message,
        public ?int $requestId = null,
        private string $operation = 'request',
    ) {
    }

    public function result(): \stdClass
    {
        if (!($this->message->result ?? null) instanceof \stdClass) {
            throw new \RuntimeException(sprintf('MCP response has no JSON-RPC result (HTTP %d). %s', $this->http->getStatusCode(), $this->diagnostic()));
        }

        return $this->message->result;
    }

    public function diagnostic(): string
    {
        $error = $this->message->error ?? null;
        $stream = $this->http->getBody();
        $body = match (true) {
            null !== $error => json_encode($error, \JSON_PARTIAL_OUTPUT_ON_ERROR | \JSON_UNESCAPED_UNICODE | \JSON_UNESCAPED_SLASHES),
            $stream->isReadable() => (string) $stream,
            default => '',
        };
        $excerpt = \strlen($body) > 2048 ? substr($body, 0, 2048).'…' : $body;

        return sprintf('MCP operation: %s. Response: %s', $this->operation, '' === $excerpt ? '(empty)' : $excerpt);
    }

    public function textJson(int $index = 0): mixed
    {
        $block = $this->result()->content[$index] ?? null;
        if ('text' !== ($block->type ?? null) || !\is_string($block->text ?? null)) {
            throw new \RuntimeException(\sprintf('MCP result has no text block at index %d.', $index));
        }

        return json_decode($block->text, false, flags: \JSON_THROW_ON_ERROR);
    }
}
