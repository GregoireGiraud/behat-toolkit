<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/**
 * A call found in a scenario, with the protocol-specific facts the adapter extracted from its assertions.
 *
 * @internal
 */
final readonly class CallSite
{
    /**
     * @param list<string>         $tags
     * @param array<string, mixed> $details Protocol-specific facts, serialised under "details"
     */
    public function __construct(
        public string $file,
        public int $line,
        public ?int $example,
        public string $scenario,
        public array $tags,
        public array $details = [],
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'file' => $this->file,
            'line' => $this->line,
            'example' => $this->example,
            'scenario' => $this->scenario,
            'tags' => $this->tags,
            'details' => (object) $this->details,
        ];
    }

    public function location(): string
    {
        return sprintf('%s:%d%s', $this->file, $this->line, null === $this->example ? '' : ' (exemple '.$this->example.')');
    }

    public static function compare(self $left, self $right): int
    {
        return [$left->file, $left->line, $left->example ?? 0] <=> [$right->file, $right->line, $right->example ?? 0];
    }
}
