<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Mcp;

final readonly class CoverageCall
{
    /**
     * @param list<string>                             $arguments
     * @param list<string>                             $tags
     * @param list<'success'|'isError'|'jsonRpcError'> $outcomes
     * @param list<string>                             $codes
     * @param list<int>                                $rpcCodes
     * @param list<string>                             $fields
     */
    public function __construct(
        public string $method,
        public ?string $tool,
        public array $arguments,
        public string $file,
        public int $line,
        public ?int $example,
        public array $tags,
        public int $assertions,
        public array $outcomes,
        public array $codes,
        public array $rpcCodes,
        public array $fields,
    ) {
    }
}
