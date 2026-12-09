<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Report;

/** A call that does not correspond to any inventory item. */
final readonly class UnmatchedCall
{
    public function __construct(
        public ?string $label,
        public CallSite $site,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['label' => $this->label, ...$this->site->toArray()];
    }
}
