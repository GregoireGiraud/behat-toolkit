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
    ) {
    }

    public function result(): \stdClass
    {
        if (!($this->message->result ?? null) instanceof \stdClass) {
            throw new \RuntimeException('MCP response has no JSON-RPC result: '.(string) $this->http->getBody());
        }

        return $this->message->result;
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
