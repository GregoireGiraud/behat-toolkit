<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

use GGiraud\BehatSymfony\Coverage\Report\CallSite;

/**
 * A request issued by a scenario, with what its assertions say about the response.
 *
 * @internal
 */
final readonly class RestCall
{
    /**
     * @param list<string> $tags
     * @param list<string> $query          Normalised query parameter names
     * @param list<int>    $statuses       Statuses asserted explicitly
     * @param list<int>    $inferred       Statuses deduced from the asserted body when none is asserted
     * @param list<string> $violationPaths
     * @param list<string> $codes          Violation codes
     * @param list<string> $problemTypes
     */
    public function __construct(
        public string $method,
        public string $path,
        public string $file,
        public string $scenario,
        public int $line,
        public ?int $example,
        public array $tags,
        public array $query,
        public array $statuses,
        public array $inferred,
        public int $assertions,
        public array $violationPaths,
        public array $codes,
        public array $problemTypes,
    ) {
    }

    /** @return list<int> */
    public function observedStatuses(): array
    {
        return [...$this->statuses, ...$this->inferred];
    }

    public function label(): string
    {
        return $this->method.' '.$this->path;
    }

    public function toSite(): CallSite
    {
        return new CallSite($this->file, $this->line, $this->example, $this->scenario, $this->tags, [
            'method' => $this->method,
            'path' => $this->path,
            'query' => $this->query,
            'statuses' => $this->statuses,
            'inferred' => $this->inferred,
            'assertions' => $this->assertions,
            'violationPaths' => $this->violationPaths,
            'codes' => $this->codes,
            'problemTypes' => $this->problemTypes,
        ]);
    }
}
