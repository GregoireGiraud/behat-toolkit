<?php

declare(strict_types=1);

namespace Ggiraud\BehatSymfony\Coverage\Mcp;

/**
 * @phpstan-type ToolCoverage array{calls: list<CoverageCall>, assertions: int, assertedCalls: int, outcomes: array{success: int, isError: int, jsonRpcError: int}, codes: list<string>, rpcCodes: list<int>, fields: list<string>, required: array<string, int>, optional: array<string, int>, undeclared: array<string, int>}
 * @phpstan-type Report array{tools: array<string, ToolCoverage>, missing: list<string>, unmatched: list<CoverageCall>, otherOperations: array<string, list<CoverageCall>>}
 */
final class CoverageReport
{
    /**
     * @param list<\stdClass>        $inventory
     * @param iterable<CoverageCall> $calls
     *
     * @return Report
     */
    public function build(array $inventory, iterable $calls): array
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
                'calls' => [], 'assertions' => 0, 'assertedCalls' => 0,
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

        ksort($tools, \SORT_STRING);
        ksort($otherOperations, \SORT_STRING);
        $missing = [];
        foreach ($tools as $name => &$tool) {
            if (!$tool['calls']) {
                $missing[] = $name;
            }
            foreach (['codes', 'rpcCodes', 'fields'] as $key) {
                $tool[$key] = array_values(array_unique($tool[$key]));
                sort($tool[$key], 'rpcCodes' === $key ? \SORT_NUMERIC : \SORT_STRING);
            }
            foreach (['required', 'optional', 'undeclared'] as $key) {
                ksort($tool[$key], \SORT_STRING);
            }
        }

        return ['tools' => $tools, 'missing' => array_map(strval(...), $missing), 'unmatched' => $unmatched, 'otherOperations' => $otherOperations];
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
