<?php

declare(strict_types=1);

namespace GGiraud\BehatSymfony\Coverage\Mcp;

use GGiraud\BehatSymfony\Coverage\Report\AccessKind;
use GGiraud\BehatSymfony\Coverage\Report\CallSite;
use GGiraud\BehatSymfony\Coverage\Report\CoverageDocument;
use GGiraud\BehatSymfony\Coverage\Report\CoverageItem;
use GGiraud\BehatSymfony\Coverage\Report\UnmatchedCall;

/**
 * @phpstan-type ToolCoverage array{calls: list<CoverageCall>, access: AccessKind, assertions: int, assertedCalls: int, outcomes: array{success: int, isError: int, jsonRpcError: int}, codes: list<string>, rpcCodes: list<int>, fields: list<string>, required: array<string, int>, optional: array<string, int>, undeclared: array<string, int>}
 * @internal
 */
final class CoverageReport
{
    public const string KIND = 'mcp';

    /**
     * @param list<\stdClass>        $inventory
     * @param iterable<CoverageCall> $calls
     */
    public function build(array $inventory, iterable $calls): CoverageDocument
    {
        $tools = [];
        foreach ($inventory as $entry) {
            $name = $entry->name ?? null;
            $schema = $entry->inputSchema ?? null;
            if (!\is_string($name) || !preg_match('/^[A-Za-z0-9_.-]{1,128}$/D', $name) || isset($tools[$name]) || !$schema instanceof \stdClass) {
                throw new \RuntimeException('Expected unique MCP tool names and an inputSchema object for each tool.');
            }

            $properties = $schema->properties ?? new \stdClass();
            $required = $schema->required ?? [];
            if (!$properties instanceof \stdClass || !\is_array($required) || !array_is_list($required) || array_filter($required, is_string(...)) !== $required) {
                throw new \RuntimeException('Invalid inputSchema properties or required fields for '.$name.'.');
            }
            $optional = array_diff(array_keys(get_object_vars($properties)), $required);
            $tools[$name] = [
                'calls' => [], 'access' => $this->access($entry->annotations ?? null), 'assertions' => 0, 'assertedCalls' => 0,
                'outcomes' => ['success' => 0, 'isError' => 0, 'jsonRpcError' => 0],
                'codes' => [], 'rpcCodes' => [], 'fields' => [],
                'required' => array_fill_keys($required, 0), 'optional' => array_fill_keys($optional, 0), 'undeclared' => [],
            ];
        }

        $unmatched = [];
        $otherOperations = [];
        foreach ($calls as $call) {
            $name = $call->tool;
            if ('tools/call' !== $call->method) {
                $otherOperations[$call->method][] = $call;
            } elseif (null === $name || !isset($tools[$name])) {
                $unmatched[] = $call;
            } else {
                $this->record($tools[$name], $call);
            }
        }

        $items = [];
        foreach ($tools as $name => $tool) {
            foreach (['codes', 'rpcCodes', 'fields'] as $key) {
                $tool[$key] = array_values(array_unique($tool[$key]));
                sort($tool[$key], 'rpcCodes' === $key ? \SORT_NUMERIC : \SORT_STRING);
            }
            ksort($tool['required'], \SORT_STRING);
            ksort($tool['optional'], \SORT_STRING);
            ksort($tool['undeclared'], \SORT_STRING);
            $items[] = new CoverageItem((string) $name, $tool['access'], array_map(static fn (CoverageCall $call): CallSite => $call->toSite(), $tool['calls']), [
                'assertions' => $tool['assertions'],
                'assertedCalls' => $tool['assertedCalls'],
                'outcomes' => $tool['outcomes'],
                'codes' => $tool['codes'],
                'rpcCodes' => $tool['rpcCodes'],
                'fields' => $tool['fields'],
                'required' => (object) $tool['required'],
                'optional' => (object) $tool['optional'],
                'undeclared' => (object) $tool['undeclared'],
            ]);
        }

        return new CoverageDocument(
            self::KIND,
            $this->hash($inventory),
            $items,
            array_map(static fn (CoverageCall $call): UnmatchedCall => new UnmatchedCall($call->tool, $call->toSite()), $unmatched),
            array_map(static fn (array $calls): array => array_map(static fn (CoverageCall $call): CallSite => $call->toSite(), $calls), $otherOperations),
        );
    }

    /** MCP defaults: a tool is destructive unless it declares otherwise, and read-only only when it says so. */
    private function access(mixed $annotations): AccessKind
    {
        $readOnly = $annotations instanceof \stdClass ? ($annotations->readOnlyHint ?? false) : false;
        $destructive = $annotations instanceof \stdClass ? ($annotations->destructiveHint ?? true) : true;

        return match (true) {
            true === $readOnly => AccessKind::Read,
            false === $destructive => AccessKind::Write,
            default => AccessKind::Destructive,
        };
    }

    /** @param list<\stdClass> $inventory */
    private function hash(array $inventory): string
    {
        usort($inventory, static fn (\stdClass $left, \stdClass $right): int => strcmp((string) $left->name, (string) $right->name));

        return hash('sha256', json_encode($inventory, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param ToolCoverage $tool
     */
    private function record(array &$tool, CoverageCall $call): void
    {
        $tool['calls'][] = $call;
        $tool['assertions'] += $call->assertions;
        $tool['assertedCalls'] += (int) ($call->assertions > 0);
        foreach (array_unique($call->outcomes) as $outcome) {
            ++$tool['outcomes'][$outcome];
        }
        array_push($tool['codes'], ...$call->codes);
        array_push($tool['rpcCodes'], ...$call->rpcCodes);
        array_push($tool['fields'], ...$call->fields);
        foreach ($call->arguments as $property) {
            $key = match (true) {
                isset($tool['required'][$property]) => 'required',
                isset($tool['optional'][$property]) => 'optional',
                default => 'undeclared',
            };
            $tool[$key][$property] = ($tool[$key][$property] ?? 0) + 1;
        }
    }
}
