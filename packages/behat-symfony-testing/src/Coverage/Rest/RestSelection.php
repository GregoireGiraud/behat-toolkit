<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

/**
 * Which operations a REST report is about, on top of the access filter shared with other protocols.
 *
 * @internal
 */
final readonly class RestSelection
{
    /** @param list<string> $exclude Patterns ("*" wildcard) matched against the path template or "METHOD path" of operations to leave out */
    public function __construct(
        public ?string $method = null,
        public ?string $operation = null,
        public ?OperationType $type = null,
        public RestFocus $focus = RestFocus::All,
        public array $exclude = [],
    ) {
    }

    public function keeps(RestOperation $operation): bool
    {
        return (null === $this->method || $this->method === $operation->method)
            && (null === $this->operation || strtolower($this->operation) === strtolower($operation->name()))
            && (null === $this->type || $this->type === $operation->type)
            && $this->focus->concerns($operation)
            && !$this->excludes($operation);
    }

    private function excludes(RestOperation $operation): bool
    {
        return array_any($this->exclude, fn (string $pattern): bool => fnmatch($pattern, $operation->path) || fnmatch($pattern, $operation->id()));
    }
}
