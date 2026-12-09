<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/**
 * Protocol-neutral outcome of a coverage run: what the inventory declares, what the scenarios exercise, and what matches nothing.
 *
 * @internal
 */
final readonly class CoverageDocument
{
    /** @var list<CoverageItem> */
    public array $items;

    /** @var list<UnmatchedCall> */
    public array $unmatched;

    /** @var array<string, list<CallSite>> */
    public array $other;

    /**
     * @param list<CoverageItem>            $items
     * @param list<UnmatchedCall>           $unmatched
     * @param array<string, list<CallSite>> $other     Calls that are valid but not part of the inventory, grouped by label
     */
    public function __construct(
        public string $kind,
        public string $inventoryHash,
        array $items,
        array $unmatched,
        array $other = [],
    ) {
        usort($items, static fn (CoverageItem $left, CoverageItem $right): int => strcmp($left->id, $right->id));
        usort($unmatched, static fn (UnmatchedCall $left, UnmatchedCall $right): int => CallSite::compare($left->site, $right->site));
        ksort($other, \SORT_STRING);
        foreach ($other as &$calls) {
            usort($calls, CallSite::compare(...));
        }
        unset($calls);

        $this->items = $items;
        $this->unmatched = $unmatched;
        $this->other = $other;
    }

    /** @param \Closure(CoverageItem): bool $keep */
    public function filter(\Closure $keep): self
    {
        return new self($this->kind, $this->inventoryHash, array_values(array_filter($this->items, $keep)), $this->unmatched, $this->other);
    }

    /** @return list<CoverageItem> */
    public function uncovered(): array
    {
        return array_values(array_filter($this->items, static fn (CoverageItem $item): bool => !$item->covered()));
    }

    /** @return array{items: int, covered: int, uncovered: int, coveragePercent: float, calls: int, unmatched: int} */
    public function summary(): array
    {
        $total = count($this->items);
        $uncovered = count($this->uncovered());

        return [
            'items' => $total,
            'covered' => $total - $uncovered,
            'uncovered' => $uncovered,
            'coveragePercent' => 0 === $total ? 100.0 : round(($total - $uncovered) / $total * 100, 2),
            'calls' => array_sum(array_map(static fn (CoverageItem $item): int => count($item->calls), $this->items)),
            'unmatched' => count($this->unmatched),
        ];
    }
}
