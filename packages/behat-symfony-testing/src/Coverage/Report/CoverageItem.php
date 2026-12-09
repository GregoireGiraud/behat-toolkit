<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/**
 * An element of the inventory (an MCP tool, an HTTP operation) and the calls that exercise it.
 *
 * @internal
 */
final readonly class CoverageItem
{
    /** @var list<CallSite> */
    public array $calls;

    /**
     * @param list<CallSite>       $calls
     * @param array<string, mixed> $details Protocol-specific fields, serialised under "details" so that they cannot collide with the common ones
     */
    public function __construct(
        public string $id,
        public AccessKind $access,
        array $calls,
        public array $details = [],
    ) {
        usort($calls, CallSite::compare(...));
        $this->calls = $calls;
    }

    public function covered(): bool
    {
        return [] !== $this->calls;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'access' => $this->access->value,
            'covered' => $this->covered(),
            'details' => (object) $this->details,
            'calls' => array_map(static fn (CallSite $call): array => $call->toArray(), $this->calls),
        ];
    }
}
