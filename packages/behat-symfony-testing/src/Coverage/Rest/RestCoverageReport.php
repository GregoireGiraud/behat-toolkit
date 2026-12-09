<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Rest;

use GGiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use GGiraud\BehatSymfony\Coverage\Report\CoverageItem;
use GGiraud\BehatSymfony\Coverage\Report\UnmatchedCall;

/**
 * Matches calls to the documented operations and aggregates what the scenarios verify about each.
 *
 * @internal
 */
final class RestCoverageReport
{
    public const string KIND = 'rest';

    /**
     * @param list<RestOperation> $inventory
     * @param iterable<RestCall>  $calls
     */
    public function build(array $inventory, iterable $calls, RestSelection $selection = new RestSelection()): CoverageDocument
    {
        $matcher = new OperationMatcher($inventory);
        $matched = [];
        $unmatched = [];
        foreach ($calls as $call) {
            $operation = $matcher->match($call->method, $call->path);
            if (null === $operation) {
                $unmatched[] = new UnmatchedCall($call->label(), $call->toSite());

                continue;
            }
            $matched[$operation->id()][] = $call;
        }

        $items = [];
        foreach ($inventory as $operation) {
            if ($selection->keeps($operation)) {
                $items[] = $this->item($operation, array_values(array_filter($matched[$operation->id()] ?? [], static fn (RestCall $call): bool => $selection->focus->counts($call, $operation))));
            }
        }

        return new CoverageDocument(self::KIND, hash('sha256', json_encode(array_map(static fn (RestOperation $operation): array => $operation->toArray(), $inventory), \JSON_THROW_ON_ERROR)), $items, $unmatched);
    }

    /** @param list<RestCall> $calls */
    private function item(RestOperation $operation, array $calls): CoverageItem
    {
        $counts = [];
        $inferred = [];
        $filters = [];
        foreach ($calls as $call) {
            foreach ($call->observedStatuses() as $status) {
                $counts[$status] = ($counts[$status] ?? 0) + 1;
            }
            $inferred = [...$inferred, ...$call->inferred];
            $filters = [...$filters, ...$call->query];
        }
        ksort($counts);
        $observed = array_keys($counts);
        $used = array_values(array_intersect($operation->filters, $filters));

        return new CoverageItem($operation->id(), $operation->access(), array_map(static fn (RestCall $call) => $call->toSite(), $calls), [
            'operationId' => $operation->operationId,
            'method' => $operation->method,
            'path' => $operation->path,
            'operation' => $operation->name(),
            'operationType' => $operation->type->value,
            'statuses' => array_map(static fn (int $status): array => ['status' => $status, 'count' => $counts[$status]], $observed),
            'inferredStatuses' => $this->unique(array_diff($inferred, ...array_map(static fn (RestCall $call): array => $call->statuses, $calls))),
            'documentedStatuses' => $operation->statuses,
            'untestedStatuses' => array_values(array_diff($operation->statuses, $observed)),
            'undocumentedStatuses' => array_values(array_diff($observed, $operation->statuses)),
            'filters' => ['documented' => $operation->filters, 'used' => $used, 'unused' => array_values(array_diff($operation->filters, $used))],
            'assertions' => array_sum(array_map(static fn (RestCall $call): int => $call->assertions, $calls)),
            'assertedCalls' => \count(array_filter($calls, static fn (RestCall $call): bool => $call->assertions > 0)),
            'codes' => $this->union($calls, static fn (RestCall $call): array => $call->codes),
            'violationPaths' => $this->union($calls, static fn (RestCall $call): array => $call->violationPaths),
            'problemTypes' => $this->union($calls, static fn (RestCall $call): array => $call->problemTypes),
        ]);
    }

    /**
     * @param list<RestCall>                   $calls
     * @param \Closure(RestCall): list<string> $values
     *
     * @return list<string>
     */
    private function union(array $calls, \Closure $values): array
    {
        $union = array_values(array_unique(array_merge([], ...array_map($values, $calls))));
        sort($union, \SORT_STRING);

        return $union;
    }

    /**
     * @param array<array-key, int> $values
     *
     * @return list<int>
     */
    private function unique(array $values): array
    {
        $unique = array_values(array_unique($values));
        sort($unique);

        return $unique;
    }
}
