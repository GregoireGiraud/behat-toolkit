<?php

declare(strict_types=1);

namespace Ggiraud\BehatMcp;

final class McpInitializationException extends \RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?McpResponse $response = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, previous: $previous);
    }
}
