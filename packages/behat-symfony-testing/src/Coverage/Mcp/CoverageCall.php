<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Mcp;

use Ggiraud\BehatSymfony\Coverage\Report\CallSite;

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
        public string $scenario,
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

    public function toSite(): CallSite
    {
        return new CallSite($this->file, $this->line, $this->example, $this->scenario, $this->tags, [
            'method' => $this->method,
            'tool' => $this->tool,
            'arguments' => $this->arguments,
            'assertions' => $this->assertions,
            'outcomes' => $this->outcomes,
            'codes' => $this->codes,
            'rpcCodes' => $this->rpcCodes,
            'fields' => $this->fields,
        ]);
    }
}
