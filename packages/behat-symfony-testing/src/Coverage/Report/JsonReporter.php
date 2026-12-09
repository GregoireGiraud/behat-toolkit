<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Report;

/** @internal */
final readonly class JsonReporter
{
    /** Without a timestamp, two runs over the same inventory and features produce identical output. */
    public function render(CoverageDocument $document, ?\DateTimeImmutable $generatedAt = null): string
    {
        $meta = ['kind' => $document->kind, 'inventoryHash' => $document->inventoryHash];
        if (null !== $generatedAt) {
            $meta['generatedAt'] = $generatedAt->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }

        return json_encode([
            'meta' => $meta,
            'summary' => $document->summary(),
            'items' => array_map(static fn (CoverageItem $item): array => $item->toArray(), $document->items),
            'unmatched' => array_map(static fn (UnmatchedCall $call): array => $call->toArray(), $document->unmatched),
            'other' => (object) array_map(
                static fn (array $calls): array => array_map(static fn (CallSite $call): array => $call->toArray(), $calls),
                $document->other,
            ),
        ], \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRESERVE_ZERO_FRACTION).\PHP_EOL;
    }
}
